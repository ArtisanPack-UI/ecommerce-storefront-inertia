<?php

/**
 * The checkout's flow.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use ArtisanPackUI\Ecommerce\Checkout\CheckoutState;
use ArtisanPackUI\Ecommerce\Contracts\PaymentGateway;
use ArtisanPackUI\Ecommerce\Exceptions\CartOperationException;
use ArtisanPackUI\Ecommerce\Exceptions\CheckoutException;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\CartItem;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use ArtisanPackUI\Ecommerce\Services\CheckoutService;
use ArtisanPackUI\Ecommerce\Services\CustomerAddressService;
use ArtisanPackUI\Ecommerce\Support\ClientPaymentConfig;
use ArtisanPackUI\Ecommerce\ValueObjects\CheckoutResult;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentFinalization;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession;
use ArtisanPackUI\Ecommerce\ValueObjects\ShippingRate;
use ArtisanPackUI\EcommerceStorefrontInertia\Contracts\CreatesCustomerAccounts;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AddressFormPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CartPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

/**
 * The checkout (spec §7.4, S17–S21), on the engine's `CheckoutService`: the
 * Inertia port of ecommerce-storefront-livewire's `Checkout\Index`.
 *
 * One instance serves one request. The controller calls one action
 * (`mount()` for the page, `saveContact()`, `saveAddress()`, ... for a
 * submit), then reads where to go ({@see self::redirect()},
 * {@see self::step()}) and what went wrong ({@see self::errors()}); the
 * page presenter reads the rest. What Livewire kept in locked component
 * state lives in the session ({@see CheckoutSession},
 * {@see CheckoutPlacement}, {@see StrandedPayments}).
 *
 * **Entry.** An empty cart goes back to the cart; so does one with lines
 * that can't be bought. `start()` then holds the stock, and any line it had
 * to reduce or remove is listed above the first step. Guests follow
 * `checkout.guest_checkout`: `allowed`, `required_account` (fill in
 * checkout, then sign in or register before paying), or `disabled` (sign
 * in first).
 *
 * **Steps** ({@see CheckoutSteps}): contact, address, shipping, any step a
 * satellite adds, review, and payment. The shopper reaches a step once the
 * engine's checkout state says the steps before it are done; the current
 * step is the `step` query string.
 *
 * **Placing the order** happens when the payment is confirmed: the driver
 * reports it (or the provider's redirect comes back to the return route),
 * the gateway confirms it, and the order is placed under a one-time action
 * token ({@see ActionGuard}) and the `ecommerce.checkout.finalize` limit,
 * after `ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder`. A
 * repeated confirmation places one order. Captured goes to the
 * confirmation; held for fraud review goes to the confirmation, saying so;
 * challenged or failed shows the payment again for the placed order
 * ({@see CheckoutPlacement}); blocked shows a generic message. A payment
 * the gateway confirmed that can't place the order is stranded
 * ({@see StrandedPayments}): the shopper is told to contact the store,
 * never to pay again.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CheckoutFlow
{
    /**
     * The longest order note a shopper can leave, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const NOTE_MAX_LENGTH = 2_000;

    /**
     * The token context of the place-order action.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'checkout';

    /**
     * Flash key: what happened to a placed order's payment.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PROBLEM_FLASH = 'ecommerce-storefront.checkout.payment-problem';

    /**
     * Flash key: the order number, when the order was placed and there is
     * no confirmation page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PLACED_FLASH = 'ecommerce-storefront.checkout.placed';

    /**
     * Flash key: the polite live-region message.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ANNOUNCEMENT_FLASH = 'ecommerce-storefront.checkout.announcement';

    /**
     * Flash key: why the shopper has to choose a shipping rate again.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SHIPPING_NOTICE_FLASH = 'ecommerce-storefront.checkout.shipping-notice';

    /**
     * The step to show.
     *
     * @since 1.0.0
     *
     * @var string
     */
    protected string $step = '';

    /**
     * Problems, keyed by field.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    protected array $errors = [];

    /**
     * Where to send the shopper instead of the checkout.
     *
     * @since 1.0.0
     *
     * @var string|null
     */
    protected ?string $redirect = null;

    /**
     * Why checkout can't be shown (no cart page to go back to).
     *
     * @since 1.0.0
     *
     * @var string|null
     */
    protected ?string $unavailable = null;

    /**
     * Whether a guest must sign in before checking out.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    protected bool $signInRequired = false;

    /**
     * What `start()` had to change: one message per line.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    protected array $adjustments = [];

    /**
     * The quoted rates, or null until quoted.
     *
     * @since 1.0.0
     *
     * @var array<int, array{id: string, label: string, amount: int, currency: string, estimate: string|null}>|null
     */
    protected ?array $rates = null;

    /**
     * Why the shopper has to choose a shipping rate again.
     *
     * @since 1.0.0
     *
     * @var string|null
     */
    protected ?string $shippingNotice = null;

    /**
     * The payment being paid: `gateway`, `label`, `reference`, `driver`,
     * `component`, and `props`.
     *
     * @since 1.0.0
     *
     * @var array{gateway: string, label: string, reference: string, driver: string, component: string, props: array<string, mixed>}|null
     */
    protected ?array $payment = null;

    /**
     * The placed order whose payment isn't finished: `cart`, `order`,
     * `number`.
     *
     * @since 1.0.0
     *
     * @var array{cart: int, order: int, number: string}|null
     */
    protected ?array $placement = null;

    /**
     * What happened to the placed order's payment.
     *
     * @since 1.0.0
     *
     * @var string|null
     */
    protected ?string $paymentProblem = null;

    /**
     * The order number, once placed with no confirmation page to go to.
     *
     * @since 1.0.0
     *
     * @var string|null
     */
    protected ?string $placedOrder = null;

    /**
     * The polite live-region message.
     *
     * @since 1.0.0
     *
     * @var string|null
     */
    protected ?string $announcement = null;

    /**
     * Whether the last rate-limited call was throttled.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    protected bool $throttled = false;

    /**
     * @since 1.0.0
     *
     * @param  StorefrontCart  $carts  The shopper's cart.
     */
    public function __construct( protected StorefrontCart $carts )
    {
    }

    /**
     * Opens the checkout page: checks the cart can check out, starts
     * checkout, and opens the requested step when the shopper can reach it
     * (else the furthest one). With nothing in an open cart, an order
     * placed earlier whose payment isn't finished — or one the provider's
     * webhook placed — is picked up instead. A payment the return route
     * found confirmed places the order straight away.
     *
     * @since 1.0.0
     *
     * @param  mixed  $requested  The `step` query string.
     *
     * @return void
     */
    public function mount( mixed $requested ): void
    {
        $this->step           = is_string( $requested ) ? $requested : '';
        $this->announcement   = $this->flashed( self::ANNOUNCEMENT_FLASH );
        $this->shippingNotice = $this->flashed( self::SHIPPING_NOTICE_FLASH );
        $this->placedOrder    = $this->flashed( self::PLACED_FLASH );

        if ( null !== $this->placedOrder ) {
            return;
        }

        $cart = $this->cart();

        if ( ( null === $cart || [] === $this->paidLines( $cart ) ) && ( $this->resumePlacement() || $this->settleConvertedCart( true ) ) ) {
            return;
        }

        if ( ! $this->guard( $cart ) ) {
            return;
        }

        $this->rememberCheckoutAsIntended( $cart );

        if ( $this->isGuest( $cart ) && CheckoutService::GUESTS_DISABLED === $this->checkout()->guestCheckout() ) {
            $this->signInRequired = true;

            return;
        }

        if ( ! $this->begin( $cart ) ) {
            return;
        }

        $cart = $this->cart();

        CheckoutSession::rememberCart( $cart );

        // A confirmation for another session or total is dropped, as a
        // reload drops Livewire's: setting the payment up again finds a
        // stranded one.
        if ( null !== CheckoutSession::confirmed( $cart ) && ! $this->paymentIsConfirmed( $cart ) ) {
            CheckoutSession::forgetConfirmed();
        }

        $returned = $this->acceptReturnedPayment( $cart );

        $this->step = $this->canVisit( $this->step, $cart ) ? $this->step : $this->furthestStep( $cart );

        if ( $returned && $this->canVisit( 'payment', $cart ) ) {
            $this->step = 'payment';

            $this->placeConfirmedOrder( $cart, ActionGuard::issue( self::TOKEN_CONTEXT, 'place-order', $cart ) );

            if ( null !== $this->redirect || null !== $this->placement || null !== $this->unavailable ) {
                return;
            }
        }

        if ( ! in_array( $this->step, [ 'review', 'payment' ], true ) && $this->lockedAfterPayment( $cart ) ) {
            $this->step = 'payment';
        }

        $this->enterStep( $cart );
    }

    /**
     * Saves the contact step: the email (to the cart) and marketing
     * consent.
     *
     * @since 1.0.0
     *
     * @param  string  $email    The email.
     * @param  bool    $consent  Whether the shopper wants marketing email.
     *
     * @return void
     */
    public function saveContact( string $email, bool $consent ): void
    {
        $this->step = 'contact';
        $cart       = $this->openCart();

        if ( null === $cart || $this->refusedAfterPayment( $cart ) ) {
            return;
        }

        $email     = trim( $email );
        $validator = Validator::make( [ 'email' => $email ], [ 'email' => [ 'required', 'string', 'email', 'max:254' ] ], [
            'email.required' => __( 'Enter your email address.' ),
            'email.email'    => __( 'Enter a valid email address.' ),
            'email.max'      => __( 'Enter a valid email address.' ),
            'email.string'   => __( 'Enter a valid email address.' ),
        ] );

        if ( $validator->fails() ) {
            $this->errors['email'] = (string) $validator->errors()->first( 'email' );

            return;
        }

        // Throttled: each save writes the cart and starts the engine's
        // abandoned-cart capture, and the review step's account check
        // depends on it.
        if ( true !== $this->rateLimited( 'ecommerce.cart.mutate', fn (): bool => $this->attempt( fn () => $this->checkout()->setEmail( $cart, $email ), 'email' ) ) ) {
            return;
        }

        $this->storeMarketingConsent( $cart, $consent );
        $this->completeStep( 'contact' );
    }

    /**
     * Saves the address step: validates the addresses, sends them to the
     * engine (which re-quotes a chosen shipping rate), and saves a new
     * address to the address book when asked.
     *
     * A saved address the shopper picked (`saved_shipping`,
     * `saved_billing`) is read from their address book, never from the
     * browser; one that isn't theirs counts as a new address.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  `shipping`, `billing`, `billing_same_as_shipping`, `saved_shipping`, `saved_billing`, `save_to_address_book`.
     *
     * @return void
     */
    public function saveAddress( array $input ): void
    {
        $this->step = 'address';
        $cart       = $this->openCart();

        if ( null === $cart || $this->refusedAfterPayment( $cart ) ) {
            return;
        }

        $ships        = CartPresenter::requiresShipping( $cart );
        $sameBilling  = $ships && true === ( $input['billing_same_as_shipping'] ?? true );
        $needBilling  = ! $sameBilling;
        $savedShip    = $this->savedChoice( $input['saved_shipping'] ?? null );
        $savedBill    = $this->savedChoice( $input['saved_billing'] ?? null );
        $shippingForm = $this->addressFromBook( $cart, $savedShip ) ?? ( is_array( $input['shipping'] ?? null ) ? $input['shipping'] : [] );
        $billingForm  = $this->addressFromBook( $cart, $savedBill ) ?? ( is_array( $input['billing'] ?? null ) ? $input['billing'] : [] );
        $errors       = [
            ...( $ships ? AddressInput::errors( $shippingForm, 'shipping' ) : [] ),
            ...( $needBilling ? AddressInput::errors( $billingForm, 'billing' ) : [] ),
        ];

        if ( [] !== $errors ) {
            $this->errors = $errors;

            return;
        }

        $shipping = $ships ? AddressInput::toAddress( $shippingForm ) : null;
        $billing  = $needBilling ? AddressInput::toAddress( $billingForm ) : null;
        $hadRate  = null !== CartPresenter::chosenRate( $cart );

        if ( ! $this->attempt( fn () => $this->checkout()->setAddress( $cart, $shipping, $billing ), 'address' ) ) {
            return;
        }

        $cart = $this->cart();

        if ( $hadRate && null === CartPresenter::chosenRate( $cart ) ) {
            $this->flash( self::SHIPPING_NOTICE_FLASH, __( 'Your shipping choice isn\'t available for this address. Choose a shipping option.' ) );
        }

        if ( true === ( $input['save_to_address_book'] ?? false ) ) {
            $this->saveToBook( $cart, $ships ? $shippingForm : $billingForm, $ships ? $savedShip : $savedBill );
        }

        $this->completeStep( 'address' );
    }

    /**
     * Chooses a shipping rate as soon as the shopper picks it, so the
     * totals show it. Only a rate the engine quotes for the cart counts.
     *
     * @since 1.0.0
     *
     * @param  string  $rate  The rate id.
     *
     * @return void
     */
    public function chooseRate( string $rate ): void
    {
        $this->step = 'shipping';
        $cart       = $this->openCart();

        if ( null === $cart || $this->refusedAfterPayment( $cart ) ) {
            return;
        }

        $chosen = $this->rateLimited( 'ecommerce.cart.mutate', function () use ( $cart, $rate ): bool {
            if ( ! $this->rateIsQuoted( $cart, $rate ) ) {
                return false;
            }

            return $this->attempt( fn () => $this->checkout()->setShippingMethod( $cart, $rate ), 'rate' );
        } );

        if ( true !== $chosen ) {
            return;
        }

        $this->announceTotal( __( 'Shipping updated.' ) );
    }

    /**
     * Saves the shipping step.
     *
     * @since 1.0.0
     *
     * @param  string  $rate  The chosen rate id.
     *
     * @return void
     */
    public function saveShipping( string $rate ): void
    {
        $this->step = 'shipping';
        $cart       = $this->openCart();

        if ( null === $cart || $this->refusedAfterPayment( $cart ) ) {
            return;
        }

        if ( '' === $rate || ! $this->rateIsQuoted( $cart, $rate ) ) {
            if ( ! isset( $this->errors['rate'] ) ) {
                $this->errors['rate'] = __( 'Choose a shipping option.' );
            }

            return;
        }

        if ( $rate !== (string) ( CartPresenter::chosenRate( $cart )['id'] ?? '' ) && ! $this->attempt( fn () => $this->checkout()->setShippingMethod( $cart, $rate ), 'rate' ) ) {
            return;
        }

        $this->completeStep( 'shipping' );
    }

    /**
     * Moves on once a satellite's step reports it is done. A step the
     * shopper can't reach yet is ignored, and a step with a `complete`
     * callable is only done when that callable says so.
     *
     * @since 1.0.0
     *
     * @param  string  $step  The step key.
     *
     * @return void
     */
    public function stepCompleted( string $step ): void
    {
        $cart = $this->openCart();

        if ( null === $cart ) {
            return;
        }

        $steps = $this->steps( $cart );

        if ( null === ( $steps[ $step ]['component'] ?? null ) || ! $this->canVisit( $step, $cart ) ) {
            $this->step = $this->furthestStep( $cart );

            return;
        }

        CheckoutSession::completeStep( $cart, $step );

        $this->step = $step;
        $this->completeStep( $step );
    }

    /**
     * Saves the review step: checks the note, the terms, and the account
     * the shopper asked for, keeps them in the session for this cart (the
     * password encrypted), and moves on to payment.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  `note`, `accept_terms`, `create_account`, `password`.
     *
     * @return void
     */
    public function saveReview( array $input ): void
    {
        $this->step = 'review';
        $cart       = $this->openCart();

        if ( null === $cart ) {
            return;
        }

        if ( ! $this->canVisit( 'review', $cart ) ) {
            $this->step             = $this->furthestStep( $cart );
            $this->errors['review'] = __( 'Finish the steps above before placing your order.' );

            return;
        }

        $note          = is_string( $input['note'] ?? null ) ? $input['note'] : '';
        $acceptTerms   = true === ( $input['accept_terms'] ?? false );
        $createAccount = true === ( $input['create_account'] ?? false );
        $account       = $createAccount && $this->offersAccount( $cart );
        $password      = $account && is_string( $input['password'] ?? null ) ? $input['password'] : '';

        if ( $account && '' === $password ) {
            $password = (string) ( CheckoutSession::reviewed( $cart )['password'] ?? '' );
        }

        $errors = $this->reviewErrors( $cart, $note, $acceptTerms, $account, $password );

        if ( null === $errors ) {
            return;
        }

        if ( [] !== $errors ) {
            $this->errors = $errors;

            return;
        }

        CheckoutSession::rememberReview( $cart, trim( sanitizeText( trim( $note ) ) ), null !== CheckoutLayout::termsUrl() && $acceptTerms, $account ? $password : null );

        $this->completeStep( 'review' );
    }

    /**
     * Sets up the payment with the gateway the shopper picked. Refused once
     * the payment is confirmed.
     *
     * @since 1.0.0
     *
     * @param  string  $gateway  The gateway key.
     *
     * @return void
     */
    public function chooseGateway( string $gateway ): void
    {
        $this->step = 'payment';
        $cart       = $this->openCart();

        if ( null === $cart || $this->refusedAfterPayment( $cart ) ) {
            return;
        }

        if ( ! $this->canVisit( 'payment', $cart ) ) {
            $this->step = $this->furthestStep( $cart );

            return;
        }

        $this->startPayment( $cart, $gateway );
    }

    /**
     * Places the order once the payment driver reports the payment
     * confirmed, it matches the cart's session, and the gateway agrees.
     *
     * A payment the gateway confirmed that can't place the order — made
     * for an earlier total, or for a session the checkout showed that the
     * cart has since replaced — is stranded.
     *
     * @since 1.0.0
     *
     * @param  string  $reference  The confirmed session.
     * @param  string  $token      The action token the payment step gave the driver.
     *
     * @return void
     */
    public function paymentConfirmed( string $reference, string $token ): void
    {
        $this->step = 'payment';

        if ( null !== CheckoutPlacement::current() && ( null === $this->cart() || [] === $this->paidLines( $this->cart() ) ) ) {
            $this->placementPaymentConfirmed( $reference );

            return;
        }

        $cart = $this->openCart();

        if ( null === $cart ) {
            return;
        }

        if ( null !== StrandedPayments::for( $cart ) ) {
            $this->refusedAfterPayment( $cart );

            return;
        }

        // The total is compared with the payment: read it as it is now.
        $cart->refresh();

        $current = (string) ( $cart->payment_reference ?? '' );

        if ( '' === $current || '' === $reference || ! hash_equals( $current, $reference ) ) {
            $this->replacedPaymentConfirmed( $cart, $reference );

            return;
        }

        if ( ! $this->paymentIsConfirmed( $cart ) ) {
            // The request comes from the browser: only the gateway can say
            // the payment really is confirmed.
            $gatewayKey = (string) ( $cart->payment_gateway_key ?? '' );
            $checked    = $this->rateLimited( 'ecommerce.cart.mutate', static fn (): array => [ StrandedPayments::retrieve( $gatewayKey, $current ) ] );

            if ( null === $checked ) {
                return;
            }

            $session = $checked[0];

            if ( StrandedPayments::isStranded( $session, $cart ) ) {
                $this->strand( $cart, $gatewayKey, $session );

                return;
            }

            if ( null === $session || ! PaymentSessions::confirmedFor( $session, $cart ) ) {
                // Only the gateway saying "not paid" drops a confirmation;
                // a gateway that can't be reached leaves it as it was.
                if ( null !== $session ) {
                    CheckoutSession::forgetConfirmed();
                }

                $this->errors['gateway'] = __( 'Your payment couldn\'t be confirmed. Try again.' );

                return;
            }

            CheckoutSession::confirm( $cart, $reference );
        }

        $this->placeConfirmedOrder( $cart, $token );
    }

    /**
     * The driver reported a failed payment. The driver shows the message;
     * the confirmation is only dropped when the gateway says the session
     * isn't confirmed, and one it confirmed for another total is stranded.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function paymentFailed(): void
    {
        $this->step = 'payment';
        $cart       = $this->cart();
        $confirmed  = null === $cart ? null : CheckoutSession::confirmed( $cart );

        if ( null === $cart || null === $confirmed ) {
            return;
        }

        $reference  = $confirmed['reference'];
        $gatewayKey = (string) ( $cart->payment_gateway_key ?? '' );
        $checked    = $this->rateLimited( 'ecommerce.cart.mutate', static fn (): array => [ StrandedPayments::retrieve( $gatewayKey, $reference ) ] );
        $session    = null === $checked ? null : $checked[0];

        if ( null === $session ) {
            return;
        }

        if ( ! $session->isConfirmed() ) {
            CheckoutSession::forgetConfirmed();
        } elseif ( ! hash_equals( (string) ( $cart->payment_reference ?? '' ), $reference ) || ! PaymentSessions::confirmedFor( $session, $cart ) ) {
            $this->strand( $cart, $gatewayKey, $session );
        }
    }

    /**
     * Places an order that needs no payment, or whose payment is already
     * confirmed (a confirmation that couldn't place the order, or a reload
     * after paying).
     *
     * @since 1.0.0
     *
     * @param  string  $token  The action token minted when the payment step rendered.
     *
     * @return void
     */
    public function placeOrder( string $token ): void
    {
        $this->step = 'payment';
        $cart       = null === CheckoutPlacement::current() || ( null !== $this->cart() && [] !== $this->paidLines( $this->cart() ) ) ? $this->openCart() : null;

        if ( null === $cart ) {
            return;
        }

        if ( (int) $cart->total_amount > 0 && ! $this->paymentIsConfirmed( $cart ) ) {
            $this->errors['payment'] = __( 'Confirm your payment to place your order.' );

            return;
        }

        $this->placeConfirmedOrder( $cart, $token );
    }

    /**
     * Whether the payment session `$reference` still pays for the order
     * the shopper is placing: the placed order's session, or the cart's
     * session for its current total. Payment drivers ask before confirming
     * a payment (Stripe's Payment Element does), so a total that changed
     * in another tab isn't charged.
     *
     * @since 1.0.0
     *
     * @param  string  $reference  The session the driver shows.
     *
     * @return bool|null Null when throttled.
     */
    public function stillPayable( string $reference ): ?bool
    {
        $placement = CheckoutPlacement::current();
        $placed    = null === $placement ? '' : (string) ( $placement['order']->payment_reference ?? '' );

        if ( '' !== $placed && '' !== $reference && hash_equals( $placed, $reference ) ) {
            return true;
        }

        $cart    = $this->cart();
        $current = null === $cart ? '' : (string) ( $cart->payment_reference ?? '' );

        if ( null === $cart || '' === $current || '' === $reference || ! hash_equals( $current, $reference ) ) {
            return false;
        }

        $gatewayKey = (string) ( $cart->payment_gateway_key ?? '' );
        $checked    = $this->rateLimited( 'ecommerce.cart.mutate', static fn (): array => [ StrandedPayments::retrieve( $gatewayKey, $reference ) ] );

        if ( null === $checked ) {
            return null;
        }

        $session = $checked[0];

        if ( null === $session ) {
            return true;
        }

        return (int) $session->amount->getAmount() === (int) $cart->total_amount
            && strtoupper( $session->amount->getCurrency()->getCode() ) === strtoupper( (string) $cart->currency );
    }

    /**
     * The step to show.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function step(): string
    {
        return $this->step;
    }

    /**
     * Problems, keyed by field.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Where to send the shopper instead of the checkout, if anywhere.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    public function redirect(): ?string
    {
        return $this->redirect;
    }

    /**
     * Whether the last rate-limited call was throttled.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function wasThrottled(): bool
    {
        return $this->throttled;
    }

    /**
     * Keeps the live-region message for the next page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function flashAnnouncement(): void
    {
        if ( null !== $this->announcement ) {
            $this->flash( self::ANNOUNCEMENT_FLASH, $this->announcement );
        }
    }

    /**
     * What the page shows (see {@see \ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CheckoutPagePresenter}).
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $cart  = null === $this->unavailable && null === $this->placement && null === $this->placedOrder ? $this->cart() : null;
        $ready = null !== $cart && ! $this->signInRequired;

        return [
            'cart'           => $cart,
            'ready'          => $ready,
            'step'           => $this->step,
            'steps'          => $ready ? $this->describeSteps( $this->steps( $cart ), $cart ) : [],
            'errors'         => $this->errors,
            'unavailable'    => $this->unavailable,
            'signInRequired' => $this->signInRequired,
            'adjustments'    => $this->adjustments,
            'rates'          => $this->rates,
            'shippingNotice' => $this->shippingNotice,
            'payment'        => $this->payment,
            'placement'      => $this->placement,
            'paymentProblem' => $this->paymentProblem,
            'placedOrder'    => $this->placedOrder,
            'announcement'   => $this->announcement,
            'confirmed'      => $ready && 'payment' === $this->step && $this->paymentIsConfirmed( $cart ),
            'stranded'       => null !== $cart && null !== StrandedPayments::for( $cart ),
            'token'          => $ready && 'payment' === $this->step ? ActionGuard::issue( self::TOKEN_CONTEXT, 'place-order', $cart ) : null,
            'gateways'       => $ready && 'payment' === $this->step ? $this->gatewayOptions( $cart ) : [],
            'gatewayLabel'   => null === $cart ? null : $this->gatewayLabel( $cart ),
            'offersAccount'  => $ready && $this->offersAccount( $cart ),
            'isGuest'        => null !== $cart && $this->isGuest( $cart ),
            'needsAccount'   => null !== $cart && $this->isGuest( $cart ) && CheckoutService::GUESTS_REQUIRE_ACCOUNT === $this->checkout()->guestCheckout(),
            'review'         => null === $cart ? null : CheckoutSession::reviewed( $cart ),
            'savedAddresses' => $ready ? $this->savedAddresses( $cart ) : [],
            'canSaveAddress' => $ready && null !== $this->customer( $cart ),
            'forms'          => $ready ? $this->forms( $cart ) : null,
        ];
    }

    /**
     * The review form's problems, keyed by field; null when the account
     * check was throttled.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart         The cart.
     * @param  string  $note         The note.
     * @param  bool    $acceptTerms  Whether the terms were accepted.
     * @param  bool    $account      Whether a guest asked for an account (and is offered one).
     * @param  string  $password     The password for it.
     *
     * @return array<string, string>|null
     */
    protected function reviewErrors( Cart $cart, string $note, bool $acceptTerms, bool $account, string $password ): ?array
    {
        $errors = [];

        if ( mb_strlen( trim( $note ) ) > self::NOTE_MAX_LENGTH ) {
            $errors['note'] = __( 'Keep your note to :max characters or fewer.', [ 'max' => self::NOTE_MAX_LENGTH ] );
        }

        if ( null !== CheckoutLayout::termsUrl() && ! $acceptTerms ) {
            $errors['accept_terms'] = __( 'Accept the terms and conditions to place your order.' );
        }

        $action = $account ? $this->accountAction() : null;

        if ( null !== $action ) {
            $validator = Validator::make( [ 'password' => $password ], [ 'password' => $action->passwordRules() ], [
                'password.required' => __( 'Choose a password for your account.' ),
            ] );

            if ( $validator->fails() ) {
                $errors['password'] = (string) $validator->errors()->first( 'password' );
            } elseif ( true !== $this->rateLimited( 'ecommerce.cart.mutate', static fn (): bool => $action->emailIsAvailable( (string) $cart->email ) ) ) {
                if ( $this->throttled ) {
                    return null;
                }

                $errors['password'] = __( 'There\'s already an account for :email. Sign in to use it, or place the order without an account.', [ 'email' => (string) $cart->email ] );
            }
        }

        return $errors;
    }

    /**
     * Places the order: checks every step before payment is done, then
     * finalizes the cart through the engine under the action token and the
     * `ecommerce.checkout.finalize` limit, and acts on how it went.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart   The cart.
     * @param  string  $token  The action token.
     *
     * @return void
     */
    protected function placeConfirmedOrder( Cart $cart, string $token ): void
    {
        if ( ! $this->canVisit( 'payment', $cart ) ) {
            $this->step             = $this->furthestStep( $cart );
            $this->errors['review'] = __( 'Finish the steps above before placing your order.' );

            return;
        }

        $note      = (string) ( CheckoutSession::reviewed( $cart )['note'] ?? '' );
        $reference = (int) $cart->total_amount > 0 ? (string) ( $cart->payment_reference ?? '' ) : null;
        $context   = array_filter( [
            'customer_note' => '' === $note ? null : $note,
            'ip_address'    => request()->ip(),
            'user_agent'    => request()->userAgent(),
        ], static fn ( mixed $value ): bool => null !== $value && '' !== $value );

        try {
            $outcome = $this->rateLimited(
                'ecommerce.checkout.finalize',
                fn (): ?array => ActionGuard::run( $token, self::TOKEN_CONTEXT, 'place-order', fn (): array => $this->finalizeCart( $cart, $reference, $context ), $cart ),
            );
        } catch ( CartOperationException $exception ) {
            $this->placementRefused( $cart, $exception );

            return;
        } catch ( Throwable $exception ) {
            report( $exception );

            if ( ! $this->placedButUnpaid( $cart, __( 'Your payment couldn\'t be completed. Try again or use another payment method.' ) ) ) {
                $this->errors['payment'] = __( 'We couldn\'t place your order. Try again in a moment.' );
            }

            return;
        }

        if ( is_array( $outcome ) ) {
            $this->settleOutcome( $outcome );
        }
    }

    /**
     * Places the order through the engine, after
     * `ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder`. Every step
     * a satellite added is checked again first.
     *
     * @since 1.0.0
     *
     * @param  Cart                  $cart       The cart.
     * @param  string|null           $reference  The confirmed payment session (null when nothing is due).
     * @param  array<string, mixed>  $context    Placement context (note, IP, user agent).
     *
     * @throws CheckoutException When a satellite's step isn't done.
     *
     * @return array{cart: int, order: int, status: string, message: string|null, held: bool}
     */
    protected function finalizeCart( Cart $cart, ?string $reference, array $context ): array
    {
        $steps = $this->steps( $cart );

        foreach ( $steps as $key => $step ) {
            if ( null !== $step['component'] && ! $this->stepIsComplete( $key, $steps, $cart ) ) {
                throw new CheckoutException( 'checkout_state', 'step-incomplete', __( 'Finish the steps above before placing your order.' ) );
            }
        }

        doAction( 'ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder', $cart, $context );

        return $this->describeResult( $cart, $this->checkout()->finalize( $cart, $reference, $context ) );
    }

    /**
     * What a finalize call came to, in a form the action token can replay.
     * `held` is a fraud-review hold: challenged with no step-up for the
     * shopper.
     *
     * @since 1.0.0
     *
     * @param  Cart            $cart    The cart.
     * @param  CheckoutResult  $result  The engine's result.
     *
     * @return array{cart: int, order: int, status: string, message: string|null, held: bool}
     */
    protected function describeResult( Cart $cart, CheckoutResult $result ): array
    {
        $message = $result->payment?->payment?->errorMessage;

        return [
            'cart'    => (int) $cart->id,
            'order'   => (int) $result->order->id,
            'status'  => $result->status(),
            'message' => is_string( $message ) && '' !== trim( $message ) ? trim( strip_tags( $message ) ) : null,
            'held'    => true === $result->payment?->fraud?->isChallenge() && null === $result->stepUpToken(),
        ];
    }

    /**
     * Acts on how placing the order went.
     *
     * @since 1.0.0
     *
     * @param  array{cart: int, order: int, status: string, message: string|null, held?: bool}  $outcome  From {@see self::describeResult()}.
     *
     * @return void
     */
    protected function settleOutcome( array $outcome ): void
    {
        $cart  = Cart::query()->find( $outcome['cart'] );
        $order = Order::query()->find( $outcome['order'] );

        if ( null === $cart || null === $order ) {
            $this->errors['payment'] = __( 'We couldn\'t place your order. Try again in a moment.' );

            return;
        }

        if ( PaymentFinalization::STATUS_CAPTURED === $outcome['status'] && ! CheckoutPlacement::isPaid( $order ) ) {
            // The engine reports an order with no payment session pinned as
            // captured: it can't be paid from here, and it isn't paid.
            report( new RuntimeException( 'Checkout placed order ' . $order->id . ' without a payment it can take.' ) );

            $this->awaitPayment( $cart, $order, __( 'Your payment couldn\'t be completed. Try again or use another payment method.' ) );

            return;
        }

        if ( PaymentFinalization::STATUS_CHALLENGED === $outcome['status'] && true === ( $outcome['held'] ?? false ) ) {
            $this->orderPlaced( $order, true );

            return;
        }

        match ( $outcome['status'] ) {
            PaymentFinalization::STATUS_CAPTURED   => $this->orderPlaced( $order ),
            PaymentFinalization::STATUS_BLOCKED    => $this->orderBlocked(),
            PaymentFinalization::STATUS_CHALLENGED => $this->awaitPayment( $cart, $order, __( 'Your bank needs you to confirm this payment. Confirm it below to finish your order.' ) ),
            default                                => $this->awaitPayment( $cart, $order, $outcome['message'] ?? __( 'Your payment couldn\'t be completed. Try again or use another payment method.' ) ),
        };
    }

    /**
     * The order is paid (or held for review with its payment confirmed):
     * creates the account the shopper asked for and goes to the
     * confirmation page (or, without one, says the order is placed).
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     * @param  bool   $held   Whether fraud screening holds it for review.
     *
     * @return void
     */
    protected function orderPlaced( Order $order, bool $held = false ): void
    {
        CheckoutPlacement::forget();

        $this->placement      = null;
        $this->payment        = null;
        $this->paymentProblem = null;

        $this->createAccountFor( $order );

        CheckoutSession::forget();
        $this->carts->refresh();

        if ( $held ) {
            Toasts::success( __( 'Thank you for your order' ), __( 'We\'re reviewing your order and will email you shortly.' ) );
        }

        $url = CheckoutPlacement::confirmationUrl( $order->refresh() );

        if ( null === $url ) {
            $this->placedOrder = (string) $order->order_number;
            $this->flash( self::PLACED_FLASH, $this->placedOrder );
            $this->announcement = __( 'Your order :number is placed.', [ 'number' => $this->placedOrder ] );

            return;
        }

        $this->redirect = $url;
    }

    /**
     * Fraud screening blocked the payment: a generic message, never the
     * reason.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function orderBlocked(): void
    {
        CheckoutPlacement::forget();
        CheckoutSession::forget();

        $this->placement   = null;
        $this->payment     = null;
        $this->unavailable = __( 'We couldn\'t process your order. Please contact the store for help.' );

        $this->carts->refresh();
    }

    /**
     * The order is placed but not paid: shows the payment step again for
     * the order's own payment, and remembers the order across reloads.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart     The converted cart.
     * @param  Order   $order    The order.
     * @param  string  $message  What happened.
     *
     * @return void
     */
    protected function awaitPayment( Cart $cart, Order $order, string $message ): void
    {
        CheckoutPlacement::remember( $cart, $order );
        CheckoutSession::forgetConfirmed();

        $this->placement      = [ 'cart' => (int) $cart->id, 'order' => (int) $order->id, 'number' => (string) $order->order_number ];
        $this->paymentProblem = $message;
        $this->step           = 'payment';
        $this->announcement   = $message;

        $this->flash( self::PROBLEM_FLASH, $message );
        $this->carts->refresh();
    }

    /**
     * Picks up an order placed earlier in this session whose payment isn't
     * finished.
     *
     * @since 1.0.0
     *
     * @return bool True when there was such an order.
     */
    protected function resumePlacement(): bool
    {
        $placement = CheckoutPlacement::current();

        if ( null === $placement ) {
            return false;
        }

        [ 'cart' => $cart, 'order' => $order ] = $placement;

        if ( CheckoutPlacement::isPaid( $order ) || CheckoutPlacement::isHeld( $order ) ) {
            $this->orderPlaced( $order, ! CheckoutPlacement::isPaid( $order ) );

            return true;
        }

        if ( in_array( (string) $order->system_status, [ 'cancelled', 'failed', 'refunded' ], true ) ) {
            CheckoutPlacement::forget();

            return false;
        }

        $this->placement = [ 'cart' => (int) $cart->id, 'order' => (int) $order->id, 'number' => (string) $order->order_number ];
        $this->step      = 'payment';

        $returned  = CheckoutSession::returned();
        $reference = (string) ( $order->payment_reference ?? '' );

        if ( null !== $returned && '' !== $reference && hash_equals( $reference, $returned['reference'] ) ) {
            $this->finishPlacement( $cart, $reference );

            return true;
        }

        $this->paymentProblem = $this->flashed( self::PROBLEM_FLASH )
            ?? __( 'Your order :number is placed, but its payment isn\'t finished. Pay below to complete it.', [ 'number' => (string) $order->order_number ] );

        $this->preparePlacementPayment( $cart, $order );

        return true;
    }

    /**
     * Checks a payment the driver confirmed for the placed order, then
     * finishes the order.
     *
     * @since 1.0.0
     *
     * @param  string  $reference  The confirmed session.
     *
     * @return void
     */
    protected function placementPaymentConfirmed( string $reference ): void
    {
        $placement = CheckoutPlacement::current();

        if ( null === $placement ) {
            $this->leave( __( 'Your cart is empty' ), __( 'Add something to your cart to check out.' ) );

            return;
        }

        if ( CheckoutPlacement::isPaid( $placement['order'] ) ) {
            $this->orderPlaced( $placement['order'] );

            return;
        }

        $current = (string) ( $placement['order']->payment_reference ?? '' );

        if ( '' === $current || '' === $reference || ! hash_equals( $current, $reference ) ) {
            $this->errors['gateway'] = __( 'That payment doesn\'t belong to this checkout. Try again.' );

            return;
        }

        $this->finishPlacement( $placement['cart'], $reference );
    }

    /**
     * Finalizes the placed order again (the engine resumes its payment)
     * and acts on the outcome.
     *
     * @since 1.0.0
     *
     * @param  Cart         $cart       The converted cart.
     * @param  string|null  $reference  The confirmed session.
     *
     * @return void
     */
    protected function finishPlacement( Cart $cart, ?string $reference ): void
    {
        try {
            $outcome = $this->rateLimited( 'ecommerce.checkout.finalize', fn (): array => $this->describeResult( $cart, $this->checkout()->finalize( $cart, $reference ) ) );
        } catch ( CartOperationException $exception ) {
            $this->errors['gateway'] = $exception->getMessage();

            return;
        } catch ( Throwable $exception ) {
            report( $exception );

            $this->errors['gateway'] = __( 'Your payment couldn\'t be checked. Try again in a moment.' );

            return;
        }

        if ( is_array( $outcome ) ) {
            $this->settleOutcome( $outcome );

            return;
        }

        $order = $this->throttled ? $this->checkout()->placedOrder( $cart ) : null;

        if ( null !== $order ) {
            $this->preparePlacementPayment( $cart, $order );
        }
    }

    /**
     * Shows the placed order's own payment session through its gateway's
     * driver.
     *
     * @since 1.0.0
     *
     * @param  Cart   $cart   The converted cart.
     * @param  Order  $order  The order.
     *
     * @return void
     */
    protected function preparePlacementPayment( Cart $cart, Order $order ): void
    {
        $key       = (string) ( $order->payment_gateway_key ?? '' );
        $reference = (string) ( $order->payment_reference ?? '' );
        $gateway   = '' === $key ? null : app( PaymentGatewayRegistry::class )->find( $key );

        $this->payment = null;

        if ( null === $gateway || '' === $reference ) {
            report( new RuntimeException( 'Order ' . $order->id . ' has no payment session the storefront can show.' ) );

            return;
        }

        try {
            $session = $gateway->retrievePaymentSession( $reference );
        } catch ( Throwable $exception ) {
            report( $exception );

            $this->errors['gateway'] = __( 'Your payment couldn\'t be loaded. Try again in a moment.' );

            return;
        }

        $payment = $this->describePayment( $key, $gateway, $cart, $session );

        if ( null === $payment ) {
            $this->errors['gateway'] = __( 'This payment method isn\'t available.' );

            return;
        }

        $this->payment = $payment;
    }

    /**
     * The engine refused to place the order: shows why, on the step that
     * needs fixing.
     *
     * @since 1.0.0
     *
     * @param  Cart                    $cart       The cart.
     * @param  CartOperationException  $exception  The refusal.
     *
     * @return void
     */
    protected function placementRefused( Cart $cart, CartOperationException $exception ): void
    {
        if ( $this->placedButUnpaid( $cart, $exception->getMessage() ) ) {
            return;
        }

        $this->carts->refresh();
        $cart = $this->cart()?->refresh();

        if ( null === $cart ) {
            $this->leave( __( 'Your cart is empty' ), __( 'Add something to your cart to check out.' ) );

            return;
        }

        if ( $exception instanceof CheckoutException && 'account-required' === $exception->errorCode ) {
            $this->signInRequired = CheckoutService::GUESTS_DISABLED === $this->checkout()->guestCheckout();
        }

        $paymentIssue = in_array( $exception->field, [ 'payment', 'payment_reference', 'payment_gateway' ], true )
            || ( $exception instanceof CheckoutException && 'totals-changed' === $exception->errorCode );

        if ( $paymentIssue && null !== CheckoutSession::confirmed( $cart ) && $this->releaseConfirmedPayment( $cart ) ) {
            return;
        }

        $target     = $this->furthestStep( $cart );
        $this->step = $target;

        $this->errors[ $this->errorField( $exception->field, 'payment' === $target ? 'gateway' : 'review' ) ] = $exception->getMessage();
    }

    /**
     * The engine refused to place the order with the payment the shopper
     * confirmed: the confirmation is dropped only when the gateway says it
     * isn't confirmed; one it confirmed is stranded.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool True when the payment was stranded.
     */
    protected function releaseConfirmedPayment( Cart $cart ): bool
    {
        $reference  = (string) ( CheckoutSession::confirmed( $cart )['reference'] ?? '' );
        $gatewayKey = (string) ( $cart->payment_gateway_key ?? '' );
        $session    = StrandedPayments::retrieve( $gatewayKey, $reference );

        if ( null === $session ) {
            return false;
        }

        if ( ! $session->isConfirmed() ) {
            CheckoutSession::forgetConfirmed();

            return false;
        }

        $this->strand( $cart, $gatewayKey, $session );

        return true;
    }

    /**
     * When a finalize call failed after the cart became an order, shows the
     * order's payment again with `$message`.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart     The cart.
     * @param  string  $message  What went wrong.
     *
     * @return bool True when the cart became an order.
     */
    protected function placedButUnpaid( Cart $cart, string $message ): bool
    {
        $order = $this->checkout()->placedOrder( $cart );

        if ( null === $order ) {
            return false;
        }

        $this->placedOrderFound( $cart->refresh(), $order, $message );

        return true;
    }

    /**
     * Carries on from an order the cart already became.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart     The converted cart.
     * @param  Order   $order    The order.
     * @param  string  $message  Why the payment is shown again.
     *
     * @return void
     */
    protected function placedOrderFound( Cart $cart, Order $order, string $message ): void
    {
        if ( CheckoutPlacement::isPaid( $order ) ) {
            $this->orderPlaced( $order );
        } elseif ( CheckoutPlacement::isHeld( $order ) ) {
            $this->orderPlaced( $order, true );
        } elseif ( in_array( (string) $order->system_status, [ 'cancelled', 'failed', 'refunded' ], true ) ) {
            $this->orderBlocked();
        } else {
            $this->awaitPayment( $cart, $order, $message );
            $this->preparePlacementPayment( $cart, $order );
        }
    }

    /**
     * When this checkout's cart has become an order since the page loaded
     * (the provider's webhook placed it, or a repeated confirmation arrives
     * after this checkout placed it), carries on from that order. A page
     * load only looks for the cart the shopper reviewed, as a fresh
     * Livewire checkout did, so coming back to checkout after an order
     * starts over.
     *
     * @since 1.0.0
     *
     * @param  bool  $fromPage  Whether the checkout page is loading (not a submit).
     *
     * @return bool True when the cart had become an order.
     */
    protected function settleConvertedCart( bool $fromPage = false ): bool
    {
        $cartId = $fromPage ? ( CheckoutSession::storedReview()['cart'] ?? null ) : CheckoutSession::cartId();
        $cart   = null === $cartId ? null : Cart::query()->find( $cartId );
        $order  = null === $cart ? null : $this->checkout()->placedOrder( $cart );

        if ( null === $cart || null === $order ) {
            return false;
        }

        $this->keepReviewedNote( $cart, $order );

        $this->placedOrderFound( $cart, $order, __( 'Your order :number is placed, but its payment isn\'t finished. Pay below to complete it.', [ 'number' => (string) $order->order_number ] ) );

        return true;
    }

    /**
     * Copies the note the shopper reviewed onto an order the provider's
     * webhook placed before this checkout could.
     *
     * @since 1.0.0
     *
     * @param  Cart   $cart   The converted cart.
     * @param  Order  $order  The order it became.
     *
     * @return void
     */
    protected function keepReviewedNote( Cart $cart, Order $order ): void
    {
        $note = (string) ( CheckoutSession::reviewed( $cart )['note'] ?? '' );

        if ( '' === $note || '' !== trim( (string) $order->customer_note ) ) {
            return;
        }

        $order->forceFill( [ 'customer_note' => mb_substr( $note, 0, self::NOTE_MAX_LENGTH ) ] )->save();
    }

    /**
     * Creates the account a guest asked for, once their order is paid, with
     * the password the review step validated and kept for the order's cart.
     * A failure doesn't hold up the order; the shopper is told.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return void
     */
    protected function createAccountFor( Order $order ): void
    {
        $cartId   = Cart::query()->where( 'completed_order_id', $order->id )->value( 'id' );
        $review   = CheckoutSession::storedReview();
        $password = null !== $cartId && (int) $cartId === (int) ( $review['cart'] ?? 0 ) && true === ( $review['account'] ?? false ) ? (string) ( $review['password'] ?? '' ) : '';

        if ( '' === $password || auth()->check() || ! $this->checkout()->offersAccountCreation() ) {
            return;
        }

        $action = $this->accountAction();

        if ( null === $action ) {
            return;
        }

        try {
            $action->create( $order, $password );
        } catch ( Throwable $exception ) {
            report( $exception );

            Toasts::warning( __( 'We couldn\'t create your account' ), __( 'Your order is placed. You can create an account later with :email.', [ 'email' => (string) $order->email ] ) );

            return;
        }

        Toasts::success( __( 'Your account is ready' ), __( 'You\'re signed in as :email.', [ 'email' => (string) $order->email ] ) );
    }

    /**
     * Whether a guest is offered an account with their order.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool
     */
    protected function offersAccount( Cart $cart ): bool
    {
        return $this->isGuest( $cart ) && ! auth()->check() && $this->checkout()->offersAccountCreation() && null !== $this->accountAction();
    }

    /**
     * The configured account action (`auth.create_account_action`).
     *
     * @since 1.0.0
     *
     * @return CreatesCustomerAccounts|null
     */
    protected function accountAction(): ?CreatesCustomerAccounts
    {
        $class = config( 'artisanpack.ecommerce-storefront-inertia.auth.create_account_action' );

        if ( ! is_string( $class ) || ! is_a( $class, CreatesCustomerAccounts::class, true ) ) {
            return null;
        }

        return app( $class );
    }

    /**
     * The engine's checkout service.
     *
     * @since 1.0.0
     *
     * @return CheckoutService
     */
    protected function checkout(): CheckoutService
    {
        return app( CheckoutService::class );
    }

    /**
     * The shopper's open cart.
     *
     * @since 1.0.0
     *
     * @return Cart|null
     */
    protected function cart(): ?Cart
    {
        return $this->carts->current();
    }

    /**
     * The shopper's open cart for an action. When it became an order, the
     * checkout carries on from that order; when it has gone otherwise, the
     * shopper is sent back to the cart.
     *
     * @since 1.0.0
     *
     * @return Cart|null
     */
    protected function openCart(): ?Cart
    {
        $cart = $this->cart();

        if ( null === $cart && ! $this->settleConvertedCart() ) {
            $this->leave( __( 'Your cart is empty' ), __( 'Add something to your cart to check out.' ) );
        }

        return $cart;
    }

    /**
     * Sends the shopper back to the cart when it can't check out.
     *
     * @since 1.0.0
     *
     * @param  Cart|null  $cart  The cart.
     *
     * @return bool True when checkout can go ahead.
     */
    protected function guard( ?Cart $cart ): bool
    {
        if ( null === $cart || [] === $this->paidLines( $cart ) ) {
            return $this->leave( __( 'Your cart is empty' ), __( 'Add something to your cart to check out.' ) );
        }

        // A line short of stock isn't a blocker here: starting checkout reduces it.
        $unsellable = array_filter( CartPresenter::lines( $cart ), static fn ( array $line ): bool => null !== $line['unsellable'] && ! $line['short'] );

        if ( [] !== $unsellable ) {
            return $this->leave(
                __( 'Some items can\'t be bought' ),
                trans_choice(
                    'Remove the item marked in your cart to check out.|Remove the :count items marked in your cart to check out.',
                    count( $unsellable ),
                    [ 'count' => count( $unsellable ) ],
                ),
            );
        }

        return true;
    }

    /**
     * Redirects to the cart with a warning, or (without a cart page) shows
     * the warning in place of the checkout.
     *
     * @since 1.0.0
     *
     * @param  string       $title        What happened.
     * @param  string|null  $description  What to do.
     *
     * @return bool Always false.
     */
    protected function leave( string $title, ?string $description = null ): bool
    {
        $this->unavailable = $title;

        if ( StorefrontRoutes::has( 'cart' ) ) {
            Toasts::warning( $title, $description );

            $this->redirect = StorefrontRoutes::url( 'cart' );
        }

        return false;
    }

    /**
     * Starts (or refreshes) checkout, holding the cart's stock, and lists
     * the lines it had to reduce or remove.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool True when checkout can go ahead.
     */
    protected function begin( Cart $cart ): bool
    {
        try {
            $start = $this->checkout()->start( $cart );
        } catch ( CheckoutException $exception ) {
            if ( 'account-required' === $exception->errorCode ) {
                $this->signInRequired = true;

                return false;
            }

            return $this->leave( $exception->getMessage() );
        } catch ( CartOperationException $exception ) {
            return $this->leave( $exception->getMessage() );
        }

        $this->adjustments = $this->describeAdjustments( $start->adjustments );

        if ( [] === $start->adjustments ) {
            return true;
        }

        $this->carts->remember( $start->cart );

        if ( [] === $this->paidLines( $start->cart ) ) {
            return $this->leave( __( 'The items in your cart are out of stock' ), __( 'We\'ve removed them from your cart.' ) );
        }

        return true;
    }

    /**
     * One shopper-facing message per line `start()` reduced or removed.
     *
     * @since 1.0.0
     *
     * @param  array<int, array{item_id: int, product_id: int, requested: int, available: int}>  $adjustments  From `CheckoutStart`.
     *
     * @return array<int, string>
     */
    protected function describeAdjustments( array $adjustments ): array
    {
        if ( [] === $adjustments ) {
            return [];
        }

        $names = Product::query()->whereKey( array_column( $adjustments, 'product_id' ) )->pluck( 'name', 'id' );

        return array_map( static function ( array $adjustment ) use ( $names ): string {
            $name = (string) ( $names[ $adjustment['product_id'] ] ?? __( 'An item' ) );

            return (int) $adjustment['available'] > 0
                ? trans_choice(
                    'Only :available of :name is in stock, so we\'ve changed the quantity in your cart.|Only :available of :name are in stock, so we\'ve changed the quantity in your cart.',
                    (int) $adjustment['available'],
                    [ 'available' => (int) $adjustment['available'], 'name' => $name ],
                )
                : __( ':name is out of stock, so we\'ve removed it from your cart.', [ 'name' => $name ] );
        }, array_values( $adjustments ) );
    }

    /**
     * Picks up a payment the return route found confirmed, when it is still
     * the cart's session and for the cart's total.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool True when it was picked up.
     */
    protected function acceptReturnedPayment( Cart $cart ): bool
    {
        $returned = CheckoutSession::returned();
        $current  = (string) ( $cart->payment_reference ?? '' );

        if ( null === $returned || '' === $current || ! hash_equals( $current, $returned['reference'] ) || $returned['total'] !== (int) $cart->total_amount ) {
            return false;
        }

        CheckoutSession::confirm( $cart, $current );

        return true;
    }

    /**
     * The checkout's steps for the cart.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array<string, array{key: string, label: string, component: string|null, complete?: callable(Cart): bool}>
     */
    protected function steps( Cart $cart ): array
    {
        return CheckoutSteps::for( $cart, CartPresenter::requiresShipping( $cart ) );
    }

    /**
     * Whether a step is done, judged from the cart, the engine's checkout
     * state, and the review the shopper saved. Payment is never "done".
     *
     * @since 1.0.0
     *
     * @param  string                                                                                                    $key    Step key.
     * @param  array<string, array{key: string, label: string, component: string|null, complete?: callable(Cart): bool}>  $steps  The steps.
     * @param  Cart                                                                                                      $cart   The cart.
     *
     * @return bool
     */
    protected function stepIsComplete( string $key, array $steps, Cart $cart ): bool
    {
        $state = (string) $cart->checkout_state;
        $ships = isset( $steps['shipping'] );

        return match ( $key ) {
            'contact'  => '' !== trim( (string) $cart->email ),
            'address'  => ( $ships ? is_array( $cart->shipping_address ) : ( is_array( $cart->billing_address ) || is_array( $cart->shipping_address ) ) )
                && CheckoutState::rank( $state ) >= CheckoutState::rank( $ships ? CheckoutState::SHIPPING_SELECTION : CheckoutState::PAYMENT_SELECTION ),
            'shipping' => null !== CartPresenter::chosenRate( $cart ) && CheckoutState::rank( $state ) >= CheckoutState::rank( CheckoutState::PAYMENT_SELECTION ),
            'review'   => $this->reviewStillHolds( $cart ),
            'payment'  => false,
            default    => isset( $steps[ $key ]['complete'] ) ? (bool) ( $steps[ $key ]['complete'] )( $cart ) : in_array( $key, CheckoutSession::completedSteps( $cart ), true ),
        };
    }

    /**
     * Whether the review the shopper saved still counts: for this cart and,
     * when it asked for an account, for the email the cart has now.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool
     */
    protected function reviewStillHolds( Cart $cart ): bool
    {
        $review = CheckoutSession::reviewed( $cart );

        if ( null === $review ) {
            return false;
        }

        return ! $review['account'] || $review['email'] === mb_strtolower( trim( (string) $cart->email ) );
    }

    /**
     * Whether the driver confirmed the cart's current session for its
     * current total.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool
     */
    protected function paymentIsConfirmed( Cart $cart ): bool
    {
        $confirmed = CheckoutSession::confirmed( $cart );
        $current   = (string) ( $cart->payment_reference ?? '' );

        return null !== $confirmed
            && '' !== $current
            && hash_equals( $current, $confirmed['reference'] )
            && $confirmed['total'] === (int) $cart->total_amount;
    }

    /**
     * A confirmation for a session that isn't the cart's: stranded when it
     * is one this checkout showed for the cart and the gateway confirmed
     * it; refused otherwise.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart       The cart.
     * @param  string  $reference  The session the driver confirmed.
     *
     * @return void
     */
    protected function replacedPaymentConfirmed( Cart $cart, string $reference ): void
    {
        $gatewayKey = (string) StrandedPayments::shownGateway( $cart, $reference );

        if ( '' !== $gatewayKey ) {
            $checked = $this->rateLimited( 'ecommerce.cart.mutate', static fn (): array => [ StrandedPayments::retrieve( $gatewayKey, $reference ) ] );

            if ( null === $checked ) {
                return;
            }

            if ( true === $checked[0]?->isConfirmed() ) {
                $this->strand( $cart, $gatewayKey, $checked[0] );

                return;
            }
        }

        $this->errors['gateway'] = __( 'That payment doesn\'t belong to this checkout. Try again.' );
    }

    /**
     * Strands a payment the gateway confirmed that can't place this order
     * ({@see StrandedPayments::record()}) and tells the shopper to contact
     * the store.
     *
     * @since 1.0.0
     *
     * @param  Cart            $cart        The cart.
     * @param  string          $gatewayKey  The gateway that took the payment.
     * @param  PaymentSession  $session     The confirmed session.
     *
     * @return void
     */
    protected function strand( Cart $cart, string $gatewayKey, PaymentSession $session ): void
    {
        StrandedPayments::record( $cart, $gatewayKey, $session );
        CheckoutSession::forgetConfirmed();

        $this->payment      = null;
        $this->announcement = StrandedPayments::title();

        unset( $this->errors['gateway'] );
        $this->errors['payment'] = StrandedPayments::message();
    }

    /**
     * A payment the cart still holds that the gateway confirmed for another
     * total. Null when there is none, or the gateway can't be reached.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return PaymentSession|null
     */
    protected function strandedSession( Cart $cart ): ?PaymentSession
    {
        $reference = (string) ( $cart->payment_reference ?? '' );

        if ( '' === $reference ) {
            return null;
        }

        $session = StrandedPayments::retrieve( (string) ( $cart->payment_gateway_key ?? '' ), $reference );

        return StrandedPayments::isStranded( $session, $cart ) ? $session : null;
    }

    /**
     * The first step that isn't done.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return string
     */
    protected function furthestStep( Cart $cart ): string
    {
        $steps = $this->steps( $cart );

        foreach ( array_keys( $steps ) as $key ) {
            if ( ! $this->stepIsComplete( $key, $steps, $cart ) ) {
                return $key;
            }
        }

        return 'payment';
    }

    /**
     * Whether the shopper can open a step: it exists and every step before
     * it is done.
     *
     * @since 1.0.0
     *
     * @param  string  $step  Step key.
     * @param  Cart    $cart  The cart.
     *
     * @return bool
     */
    protected function canVisit( string $step, Cart $cart ): bool
    {
        $keys = array_keys( $this->steps( $cart ) );
        $at   = array_search( $step, $keys, true );

        return false !== $at && $at <= (int) array_search( $this->furthestStep( $cart ), $keys, true );
    }

    /**
     * Moves on from a step the shopper just completed: to the next step, or
     * to the first one still to do. The next page load sets that step up.
     *
     * @since 1.0.0
     *
     * @param  string  $step  The completed step.
     *
     * @return void
     */
    protected function completeStep( string $step ): void
    {
        $cart = $this->openCart();

        if ( null === $cart ) {
            return;
        }

        $steps = $this->steps( $cart );
        $keys  = array_keys( $steps );
        $at    = array_search( $step, $keys, true );
        $next  = false === $at ? null : ( $keys[ $at + 1 ] ?? null );

        $this->step = null !== $next && $this->canVisit( $next, $cart ) ? $next : $this->furthestStep( $cart );

        $this->announcement = __( 'Step :number of :total: :step', [
            'number' => (int) array_search( $this->step, $keys, true ) + 1,
            'total'  => count( $keys ),
            'step'   => $steps[ $this->step ]['label'] ?? $this->step,
        ] );
    }

    /**
     * Prepares the step on screen: quotes shipping, or sets up the payment.
     * The single-page layout also quotes shipping once the address is in.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return void
     */
    protected function enterStep( Cart $cart ): void
    {
        $steps = $this->steps( $cart );

        if ( isset( $steps['shipping'] ) && ( 'shipping' === $this->step || ( CheckoutLayout::SINGLE_PAGE === CheckoutLayout::current() && $this->canVisit( 'shipping', $cart ) ) ) ) {
            $this->quoteRates( $cart );
        }

        if ( 'payment' === $this->step ) {
            $this->preparePayment( $cart );
        }
    }

    /**
     * Quotes the shipping rates for the cart's address, and says so when a
     * chosen rate is no longer offered.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return void
     */
    protected function quoteRates( Cart $cart ): void
    {
        $before = (string) ( CartPresenter::chosenRate( $cart )['id'] ?? '' );

        try {
            $this->rates = $this->quote( $cart );
        } catch ( CartOperationException $exception ) {
            $this->rates          = [];
            $this->errors['rate'] = $exception->getMessage();

            return;
        } catch ( Throwable $exception ) {
            report( $exception );

            $this->rates          = [];
            $this->errors['rate'] = __( 'Shipping rates are unavailable right now. Try again in a moment.' );

            return;
        }

        $chosen = (string) ( CartPresenter::chosenRate( $cart->refresh() )['id'] ?? '' );

        if ( null === $this->shippingNotice && '' !== $before && ( $before !== $chosen || ! in_array( $chosen, array_column( $this->rates, 'id' ), true ) ) ) {
            $this->shippingNotice = __( 'Your shipping choice is no longer available. Choose a shipping option.' );
        }
    }

    /**
     * The engine's rates for the cart, as the page lists them.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array<int, array{id: string, label: string, amount: int, currency: string, estimate: string|null}>
     */
    protected function quote( Cart $cart ): array
    {
        return $this->checkout()->shippingRates( $cart )
            ->map( static fn ( ShippingRate $rate ): array => [
                'id'       => $rate->id(),
                'label'    => $rate->label,
                'amount'   => (int) $rate->amount->getAmount(),
                'currency' => $rate->amount->getCurrency()->getCode(),
                'estimate' => is_string( $rate->meta['delivery_estimate'] ?? null ) && '' !== trim( $rate->meta['delivery_estimate'] ) ? trim( $rate->meta['delivery_estimate'] ) : null,
            ] )
            ->values()
            ->all();
    }

    /**
     * Whether the engine quotes `$rate` for the cart now. A refusal is shown
     * under the rate field.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart  The cart.
     * @param  string  $rate  The rate id.
     *
     * @return bool
     */
    protected function rateIsQuoted( Cart $cart, string $rate ): bool
    {
        try {
            return in_array( $rate, array_column( $this->quote( $cart ), 'id' ), true );
        } catch ( CartOperationException $exception ) {
            $this->errors['rate'] = $exception->getMessage();
        } catch ( Throwable $exception ) {
            report( $exception );

            $this->errors['rate'] = __( 'Shipping rates are unavailable right now. Try again in a moment.' );
        }

        return false;
    }

    /**
     * Sets up the payment step: a single gateway is chosen for the shopper,
     * and the chosen gateway's session is created (or reused).
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return void
     */
    protected function preparePayment( Cart $cart ): void
    {
        if ( null !== StrandedPayments::for( $cart ) ) {
            $this->payment           = null;
            $this->errors['payment'] = StrandedPayments::message();

            return;
        }

        if ( (int) $cart->total_amount <= 0 || ( $this->isGuest( $cart ) && CheckoutService::GUESTS_REQUIRE_ACCOUNT === $this->checkout()->guestCheckout() ) ) {
            $this->payment = null;

            return;
        }

        $gateways = $this->gatewayOptions( $cart );
        $key      = (string) ( $cart->payment_gateway_key ?? '' );

        if ( ! isset( $gateways[ $key ] ) ) {
            $key = 1 === count( $gateways ) ? (string) array_key_first( $gateways ) : '';
        }

        if ( '' === $key ) {
            $this->payment = null;

            return;
        }

        $this->startPayment( $cart, $key, true );
    }

    /**
     * Chooses the gateway and creates (or reuses) its payment session, then
     * works out the driver that renders it. A gateway whose payment UI
     * can't be shown is hidden. A reused session the shopper already paid
     * counts as confirmed, so "Place order" finishes it. Refused once a
     * payment is confirmed.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart       The cart.
     * @param  string  $key        The gateway key.
     * @param  bool    $returning  The page is setting up the gateway already chosen (not a new choice).
     *
     * @return void
     */
    protected function startPayment( Cart $cart, string $key, bool $returning = false ): void
    {
        if ( ! $returning && $this->refusedAfterPayment( $cart ) ) {
            return;
        }

        if ( $returning && $this->paymentIsConfirmed( $cart ) ) {
            $this->payment = $this->currentPayment( $cart );

            return;
        }

        $gateways = $this->checkout()->availableGateways( $cart );
        $gateway  = in_array( $key, CheckoutSession::hiddenGateways( $cart ), true ) ? null : ( $gateways[ $key ] ?? null );

        if ( ! $gateway instanceof PaymentGateway ) {
            $this->payment           = null;
            $this->errors['gateway'] = __( 'Choose a payment method.' );

            return;
        }

        $checkout    = $this->checkout();
        $context     = array_filter( [ 'return_url' => StorefrontRoutes::has( 'checkout.return' ) ? StorefrontRoutes::url( 'checkout.return' ) : null ] );
        $heldGateway = (string) ( $cart->payment_gateway_key ?? '' );
        $stranded    = null;

        $session = $this->rateLimited( 'ecommerce.cart.mutate', function () use ( $checkout, $cart, $key, $context, &$stranded ): ?PaymentSession {
            // A new session would replace one the shopper already paid for
            // an earlier total, and nothing would place that order.
            $stranded = $this->strandedSession( $cart );

            if ( null !== $stranded ) {
                return null;
            }

            $session = null;

            $this->attempt( function () use ( $checkout, $cart, $key, $context, &$session ): void {
                $checkout->setPaymentGateway( $cart, $key );
                $session = $checkout->createPaymentSession( $cart, $context );
            }, 'gateway' );

            return $session;
        } );

        if ( null !== $stranded ) {
            $this->strand( $cart, $heldGateway, $stranded );

            return;
        }

        if ( ! $session instanceof PaymentSession ) {
            $this->payment = null;

            return;
        }

        StrandedPayments::remember( $cart, $key, $session->reference );

        $payment = $this->describePayment( $key, $gateway, $cart->refresh(), $session );

        if ( null === $payment ) {
            CheckoutSession::hideGateway( $cart, $key );

            $this->payment           = null;
            $this->errors['gateway'] = __( 'This payment method isn\'t available.' );

            return;
        }

        if ( PaymentSessions::confirmedFor( $session, $cart ) ) {
            CheckoutSession::confirm( $cart, $session->reference );
        }

        $this->payment = $payment;
    }

    /**
     * The payment the cart's confirmed session shows, without asking the
     * engine for a session again.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array{gateway: string, label: string, reference: string, driver: string, component: string, props: array<string, mixed>}|null
     */
    protected function currentPayment( Cart $cart ): ?array
    {
        $key     = (string) ( $cart->payment_gateway_key ?? '' );
        $gateway = '' === $key ? null : app( PaymentGatewayRegistry::class )->find( $key );
        $session = null === $gateway ? null : StrandedPayments::retrieve( $key, (string) ( $cart->payment_reference ?? '' ) );

        return null === $gateway || null === $session ? null : $this->describePayment( $key, $gateway, $cart, $session );
    }

    /**
     * A payment session as the page's payment driver shows it, or null when
     * the gateway's payment UI can't be shown (no client config, or no
     * driver registered for it).
     *
     * @since 1.0.0
     *
     * @param  string          $key      The gateway's registry key.
     * @param  PaymentGateway  $gateway  The gateway.
     * @param  Cart            $cart     The cart.
     * @param  PaymentSession  $session  The session.
     *
     * @return array{gateway: string, label: string, reference: string, driver: string, component: string, props: array<string, mixed>}|null
     */
    protected function describePayment( string $key, PaymentGateway $gateway, Cart $cart, PaymentSession $session ): ?array
    {
        $config    = ClientPaymentConfig::for( $gateway, $cart, $session );
        $driver    = is_array( $config ) && is_string( $config['driver'] ?? null ) ? $config['driver'] : null;
        $drivers   = app( PaymentDriverRegistry::class );
        $component = null === $driver ? null : $drivers->component( $driver );

        if ( null === $driver || null === $component ) {
            return null;
        }

        return [
            'gateway'   => $key,
            'label'     => $gateway->label(),
            'reference' => $session->reference,
            'driver'    => $driver,
            'component' => $component,
            'props'     => $drivers->props( $driver, $config, $cart, $session ),
        ];
    }

    /**
     * Runs an engine call, keeping its refusal under `$field` (or the field
     * it names).
     *
     * @since 1.0.0
     *
     * @param  callable  $call   The engine call.
     * @param  string    $field  Where its errors go by default.
     *
     * @return bool True when it succeeded.
     */
    protected function attempt( callable $call, string $field ): bool
    {
        try {
            $call();
        } catch ( CartOperationException $exception ) {
            if ( $exception instanceof CheckoutException && 'account-required' === $exception->errorCode && CheckoutService::GUESTS_DISABLED === $this->checkout()->guestCheckout() ) {
                $this->signInRequired = true;
            }

            $this->errors[ $this->errorField( $exception->field, $field ) ] = $exception->getMessage();

            return false;
        } catch ( Throwable $exception ) {
            report( $exception );

            $this->errors[ $field ] = __( 'Something went wrong. Try again in a moment.' );

            return false;
        }

        $this->carts->refresh();

        return true;
    }

    /**
     * The form field an engine error belongs to: `shipping_address.city` is
     * `shipping.city`; a whole-address error goes to the street line;
     * anything else to `$fallback`.
     *
     * @since 1.0.0
     *
     * @param  string  $engineField  The engine's field.
     * @param  string  $fallback     Default field.
     *
     * @return string
     */
    protected function errorField( string $engineField, string $fallback ): string
    {
        foreach ( [ 'shipping_address' => 'shipping', 'billing_address' => 'billing' ] as $prefix => $model ) {
            if ( $engineField === $prefix ) {
                return $model . '.address1';
            }

            if ( str_starts_with( $engineField, $prefix . '.' ) ) {
                $sub = substr( $engineField, strlen( $prefix ) + 1 );

                return in_array( $sub, AddressFormPresenter::FIELDS, true ) ? $model . '.' . $sub : $model . '.address1';
            }
        }

        return 'email' === $engineField ? 'email' : $fallback;
    }

    /**
     * Runs `$callback` under a rate-limit policy; null (and a toast) when
     * throttled.
     *
     * @since 1.0.0
     *
     * @param  string    $policy    The policy.
     * @param  callable  $callback  The call.
     *
     * @return mixed
     */
    protected function rateLimited( string $policy, callable $callback ): mixed
    {
        $result          = StorefrontRateLimits::attempt( $policy, $callback, retryAfter: $retryAfter );
        $this->throttled = null !== $retryAfter;

        return $result;
    }

    /**
     * The shopper's customer record, when they are signed in and the cart
     * is theirs.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return Customer|null
     */
    protected function customer( Cart $cart ): ?Customer
    {
        $customer = $this->carts->customer();

        return null !== $customer && (int) $customer->id === (int) $cart->customer_id ? $customer : null;
    }

    /**
     * The shopper's saved addresses (none for guests).
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return Collection<int, CustomerAddress>
     */
    protected function addressBook( Cart $cart ): Collection
    {
        $customer = $this->customer( $cart );

        return null === $customer ? collect() : $customer->addresses()->orderByDesc( 'is_default_shipping' )->orderBy( 'id' )->limit( 50 )->get();
    }

    /**
     * The saved addresses as radio options, each with its fields, with "Use
     * a new address" last.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array<int, array{id: string, name: string, hint: string|null, address: array<string, string>|null}>
     */
    protected function savedAddresses( Cart $cart ): array
    {
        $book = $this->addressBook( $cart );

        if ( $book->isEmpty() ) {
            return [];
        }

        $options = $book->map( static function ( CustomerAddress $address ): array {
            $name     = trim( implode( ' ', array_filter( [ $address->first_name, $address->last_name ] ) ) );
            $locality = implode( ', ', array_filter( [ $address->address1, $address->city, $address->region_code ?: $address->region, $address->postal_code, Countries::name( (string) $address->country_code ) ] ) );
            $label    = trim( (string) $address->label );

            return [
                'id'      => (string) $address->id,
                'name'    => '' !== $label ? $label : ( '' !== $name ? $name : $locality ),
                'hint'    => '' !== $label || '' !== $name ? $locality : null,
                'address' => AddressInput::fromStored( $address->toArray() ),
            ];
        } )->values()->all();

        $options[] = [ 'id' => 'new', 'name' => __( 'Use a new address' ), 'hint' => null, 'address' => null ];

        return $options;
    }

    /**
     * The saved-address choice the browser sent: an id, or `new`.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The value.
     *
     * @return string
     */
    protected function savedChoice( mixed $value ): string
    {
        return is_scalar( $value ) && ctype_digit( (string) $value ) ? (string) $value : 'new';
    }

    /**
     * A saved address's fields, or null for `new` or an address that isn't
     * the shopper's.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart  The cart.
     * @param  string  $id    Address id.
     *
     * @return array<string, string>|null
     */
    protected function addressFromBook( Cart $cart, string $id ): ?array
    {
        if ( ! ctype_digit( $id ) ) {
            return null;
        }

        $address = $this->addressBook( $cart )->firstWhere( 'id', (int) $id );

        return null === $address ? null : AddressInput::fromStored( $address->toArray() );
    }

    /**
     * Saves a new address to the shopper's address book. A failure doesn't
     * hold up checkout.
     *
     * @since 1.0.0
     *
     * @param  Cart                  $cart     The cart.
     * @param  array<string, mixed>  $address  The form's fields.
     * @param  string                $saved    The saved-address choice (`new` for a new address).
     *
     * @return void
     */
    protected function saveToBook( Cart $cart, array $address, string $saved ): void
    {
        $customer = $this->customer( $cart );

        if ( 'new' !== $saved || null === $customer ) {
            return;
        }

        try {
            app( CustomerAddressService::class )->create( $customer, AddressInput::toAddress( $address )->toArray(), (int) auth()->id() );
        } catch ( Throwable $exception ) {
            report( $exception );

            Toasts::warning( __( 'We couldn\'t save the address to your address book.' ), __( 'Your order will still use it.' ) );
        }
    }

    /**
     * Keeps the shopper's marketing choice on the cart until the order is
     * placed.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart     The cart.
     * @param  bool  $consent  The choice.
     *
     * @return void
     */
    protected function storeMarketingConsent( Cart $cart, bool $consent ): void
    {
        $cart = $cart->fresh() ?? $cart;
        $meta = (array) ( $cart->meta ?? [] );

        if ( ( $meta[ CheckoutMarketingConsent::CART_META_KEY ] ?? false ) === $consent ) {
            return;
        }

        $meta[ CheckoutMarketingConsent::CART_META_KEY ] = $consent;

        $cart->meta = $meta;
        $cart->save();

        $this->carts->refresh();
    }

    /**
     * The gateways the shopper can choose, key => name.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array<string, string>
     */
    protected function gatewayOptions( Cart $cart ): array
    {
        try {
            $gateways = $this->checkout()->availableGateways( $cart );
        } catch ( Throwable $exception ) {
            report( $exception );

            return [];
        }

        $hidden  = CheckoutSession::hiddenGateways( $cart );
        $options = [];

        foreach ( $gateways as $key => $gateway ) {
            if ( ! in_array( $key, $hidden, true ) ) {
                $options[ $key ] = $gateway->label();
            }
        }

        return $options;
    }

    /**
     * The chosen gateway's name.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return string|null
     */
    protected function gatewayLabel( Cart $cart ): ?string
    {
        if ( null !== $this->payment ) {
            return $this->payment['label'];
        }

        $key = $cart->payment_gateway_key;

        return null === $key ? null : app( PaymentGatewayRegistry::class )->find( (string) $key )?->label();
    }

    /**
     * The steps as the page shows them: `key`, `label`, `component`,
     * `number`, `complete`, `current`, and `reachable`.
     *
     * @since 1.0.0
     *
     * @param  array<string, array{key: string, label: string, component: string|null, complete?: callable(Cart): bool}>  $steps  The steps.
     * @param  Cart                                                                                                      $cart   The cart.
     *
     * @return array<int, array{key: string, label: string, component: string|null, number: int, complete: bool, current: bool, reachable: bool}>
     */
    protected function describeSteps( array $steps, Cart $cart ): array
    {
        $furthest  = $this->furthestStep( $cart );
        $reachable = true;
        $described = [];

        foreach ( array_values( $steps ) as $index => $step ) {
            $described[] = [
                'key'       => $step['key'],
                'label'     => $step['label'],
                'component' => $step['component'],
                'number'    => $index + 1,
                'complete'  => $this->stepIsComplete( $step['key'], $steps, $cart ),
                'current'   => $step['key'] === $this->step,
                'reachable' => $reachable,
            ];

            if ( $step['key'] === $furthest ) {
                $reachable = false;
            }
        }

        return $described;
    }

    /**
     * The values the step forms start from: what the cart holds, else the
     * shopper's account and saved addresses.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array<string, mixed>
     */
    protected function forms( Cart $cart ): array
    {
        $user     = auth()->user();
        $book     = $this->addressBook( $cart );
        $shipping = $book->firstWhere( 'is_default_shipping', true ) ?? $book->first();
        $billing  = $book->firstWhere( 'is_default_billing', true ) ?? $shipping;
        $review   = CheckoutSession::reviewed( $cart );

        $shippingForm = is_array( $cart->shipping_address ) ? AddressInput::fromStored( $cart->shipping_address ) : ( null === $shipping ? AddressInput::blank() : AddressInput::fromStored( $shipping->toArray() ) );
        $billingForm  = is_array( $cart->billing_address ) ? AddressInput::fromStored( $cart->billing_address ) : ( null === $billing ? AddressInput::blank() : AddressInput::fromStored( $billing->toArray() ) );
        $savedBilling = ! is_array( $cart->billing_address ) && null !== $billing ? (string) $billing->id : 'new';

        if ( ! CartPresenter::requiresShipping( $cart ) && ! is_array( $cart->billing_address ) && is_array( $cart->shipping_address ) ) {
            $billingForm  = AddressInput::fromStored( $cart->shipping_address );
            $savedBilling = 'new';
        }

        return [
            'email'                 => (string) ( $cart->email ?? ( is_string( $user?->email ?? null ) ? $user->email : '' ) ),
            'marketingConsent'      => true === ( ( (array) ( $cart->meta ?? [] ) )[ CheckoutMarketingConsent::CART_META_KEY ] ?? false ),
            'shipping'              => $shippingForm,
            'billing'               => $billingForm,
            'billingSameAsShipping' => ! is_array( $cart->billing_address ),
            'savedShipping'         => ! is_array( $cart->shipping_address ) && null !== $shipping ? (string) $shipping->id : 'new',
            'savedBilling'          => $savedBilling,
            'rate'                  => (string) ( CartPresenter::chosenRate( $cart )['id'] ?? '' ),
            'gateway'               => (string) ( $this->payment['gateway'] ?? $cart->payment_gateway_key ?? '' ),
            'note'                  => (string) ( $review['note'] ?? '' ),
            'acceptTerms'           => true === ( $review['terms'] ?? false ),
            'createAccount'         => true === ( $review['account'] ?? false ),
        ];
    }

    /**
     * Whether the checkout is locked because the shopper has paid.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool
     */
    protected function lockedAfterPayment( Cart $cart ): bool
    {
        return null !== CheckoutSession::confirmed( $cart ) || null !== StrandedPayments::for( $cart );
    }

    /**
     * Once the payment is confirmed (or stranded), refuses anything that
     * would change the order or set up another payment, and says why.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool True when the action must not go ahead.
     */
    protected function refusedAfterPayment( Cart $cart ): bool
    {
        if ( ! $this->lockedAfterPayment( $cart ) ) {
            return false;
        }

        $this->step              = 'payment';
        $this->errors['payment'] = null === StrandedPayments::for( $cart ) ? __( 'Your payment is confirmed. Contact us to change this order.' ) : StrandedPayments::message();

        return true;
    }

    /**
     * Makes checkout where a guest comes back to after signing in or
     * registering on the host's screens.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return void
     */
    protected function rememberCheckoutAsIntended( Cart $cart ): void
    {
        if ( $this->isGuest( $cart ) && app()->bound( 'session' ) && StorefrontRoutes::has( 'checkout' ) ) {
            session()->put( 'url.intended', StorefrontRoutes::url( 'checkout' ) );
        }
    }

    /**
     * Whether the cart belongs to a guest.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool
     */
    protected function isGuest( Cart $cart ): bool
    {
        return null === $cart->customer_id;
    }

    /**
     * The lines the shopper chose (promotion-granted lines aside).
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array<int, CartItem>
     */
    protected function paidLines( Cart $cart ): array
    {
        return $cart->items()->get()->reject( static fn ( CartItem $item ): bool => $item->isFreeItem() )->values()->all();
    }

    /**
     * Sets the live-region message to `$message` and the new total.
     *
     * @since 1.0.0
     *
     * @param  string  $message  What changed.
     *
     * @return void
     */
    protected function announceTotal( string $message ): void
    {
        $this->carts->refresh();
        $cart = $this->cart();

        $this->announcement = null === $cart
            ? $message
            : __( ':message Total: :total.', [ 'message' => $message, 'total' => MoneyPresenter::present( (int) $cart->total_amount, (string) $cart->currency )['formatted'] ] );
    }

    /**
     * Keeps a value for the next request.
     *
     * @since 1.0.0
     *
     * @param  string  $key    The flash key.
     * @param  string  $value  The value.
     *
     * @return void
     */
    protected function flash( string $key, string $value ): void
    {
        if ( app()->bound( 'session' ) ) {
            session()->flash( $key, $value );
        }
    }

    /**
     * A value the last request kept.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The flash key.
     *
     * @return string|null
     */
    protected function flashed( string $key ): ?string
    {
        $value = app()->bound( 'session' ) ? session()->get( $key ) : null;

        return is_string( $value ) && '' !== $value ? $value : null;
    }
}
