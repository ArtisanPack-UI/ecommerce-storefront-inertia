<?php

/**
 * Checkout page presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutFlow;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutLayout;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StrandedPayments;
use Illuminate\Support\Facades\Route;

/**
 * The props of the `EcommerceStorefront/Checkout/Index` page (the port of
 * Livewire's `Checkout\Index` view data), from a {@see CheckoutFlow} that
 * has run `mount()`:
 *
 * - `layout` (`multi_step` or `single_page`), `step`, `progress` and
 *   `steps` (`key`, `label`, `component`, `number`, `complete`, `current`,
 *   `reachable`, and `completeUrl` for a satellite step);
 * - `status`: `unavailable`, `signInRequired`, `needsAccount`, `isGuest`,
 *   `placedOrder`, `adjustments`, and the live-region `announcement`;
 * - `forms`: what each step's form starts from (the cart, else the
 *   shopper's account and saved addresses);
 * - `address`, `shipping`, `review` and `payment`: each step's choices.
 *   `payment.setup` is the payment driver to render (`gateway`, `label`,
 *   `reference`, `driver`, `component` — the client `paymentDrivers`
 *   key — and `props`), and `payment.token` the one-time token placing the
 *   order carries;
 * - `summary`: the cart's lines and totals ({@see CartPresenter::summary()}),
 *   or `placement.order` for an order placed but not yet paid;
 * - `problems`: what went wrong setting the step up (shipping rates that
 *   couldn't be quoted, a gateway that can't be shown), keyed like the
 *   form errors; `errorLabels` names every field for the error summary;
 * - `urls`: where each step posts.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CheckoutPagePresenter
{
    /**
     * The page's props.
     *
     * @since 1.0.0
     *
     * @param  CheckoutFlow  $flow  The flow, mounted.
     *
     * @return array<string, mixed>
     */
    public static function present( CheckoutFlow $flow ): array
    {
        $state    = $flow->state();
        $cart     = $state['cart'];
        $ready    = $state['ready'];
        $ships    = $ready && $cart instanceof Cart && CartPresenter::requiresShipping( $cart );
        $forms    = $state['forms'];
        $steps    = array_map( static fn ( array $step ): array => $step + [
            'completeUrl' => null === $step['component'] ? null : StorefrontRoutes::url( 'checkout.step', [ 'step' => $step['key'] ] ),
        ], $state['steps'] );
        $current  = array_values( array_filter( $steps, static fn ( array $step ): bool => $step['current'] ) );
        $order    = null === $state['placement'] ? null : Order::query()->with( 'items' )->find( $state['placement']['order'] );
        $payment  = $state['payment'];

        return [
            'layout'      => CheckoutLayout::current(),
            'step'        => $state['step'],
            'progress'    => max( 1, (int) ( $current[0]['number'] ?? 1 ) ),
            'steps'       => $steps,
            'status'      => [
                'unavailable'    => $state['unavailable'],
                'signInRequired' => $state['signInRequired'],
                'needsAccount'   => $state['needsAccount'],
                'isGuest'        => $state['isGuest'],
                'placedOrder'    => $state['placedOrder'],
                'adjustments'    => $state['adjustments'],
                'announcement'   => $state['announcement'],
            ],
            'forms'       => $forms,
            'address'     => [
                'ships'          => $ships,
                'savedAddresses' => $state['savedAddresses'],
                'canSave'        => $state['canSaveAddress'],
                'shippingForm'   => null === $forms ? null : AddressFormPresenter::present( $forms['shipping']['country_code'] ?? null ),
                'billingForm'    => null === $forms ? null : AddressFormPresenter::present( $forms['billing']['country_code'] ?? null ),
            ],
            'shipping'    => [
                'rates'  => null === $state['rates'] ? null : array_map( static fn ( array $rate ): array => [
                    'id'       => $rate['id'],
                    'label'    => $rate['label'],
                    'amount'   => MoneyPresenter::present( $rate['amount'], $rate['currency'] ),
                    'estimate' => $rate['estimate'],
                ], $state['rates'] ),
                'notice' => $state['shippingNotice'],
                'chosen' => $cart instanceof Cart ? self::chosenRate( $cart ) : null,
            ],
            'review'      => [
                'termsUrl'      => CheckoutLayout::termsUrl(),
                'offersAccount' => $state['offersAccount'],
                'noteMaxLength' => CheckoutFlow::NOTE_MAX_LENGTH,
                'summary'       => null === $state['review'] ? null : [
                    'terms'   => true === $state['review']['terms'],
                    'account' => true === $state['review']['account'],
                    'note'    => '' !== trim( $state['review']['note'] ),
                ],
            ],
            'payment'     => [
                'required'     => $cart instanceof Cart && (int) $cart->total_amount > 0,
                'methods'      => self::paymentMethods( $state['gateways'] ),
                'setup'        => $payment,
                'token'        => $state['token'],
                'confirmed'    => $state['confirmed'],
                'stranded'     => $state['stranded'] ? [ 'title' => StrandedPayments::title(), 'message' => StrandedPayments::message() ] : null,
                'problem'      => $state['paymentProblem'],
                'gatewayLabel' => $state['gatewayLabel'],
            ],
            'placement'   => null === $state['placement'] ? null : [
                'number' => $state['placement']['number'],
                'order'  => null === $order ? null : OrderPresenter::details( $order ),
            ],
            'summary'     => $cart instanceof Cart ? CartPresenter::summary( $cart ) : null,
            'problems'    => $state['errors'],
            'errorLabels' => self::errorLabels(),
            'urls'        => self::urls(),
        ];
    }

    /**
     * The gateways as the payment step's cards, key => name, description
     * and icon. The description and icon come from the
     * `ap.ecommerceStorefrontInertia.checkout.paymentMethod` filter, which
     * gets `[ 'description' => null, 'icon' => null ]`, the gateway's key
     * and its name; either left empty isn't shown.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $gateways  The gateways, key => name.
     *
     * @return array<int, array{key: string, label: string, description: string|null, icon: string|null}>
     */
    public static function paymentMethods( array $gateways ): array
    {
        $methods = [];

        foreach ( $gateways as $key => $label ) {
            $details = (array) applyFilters( 'ap.ecommerceStorefrontInertia.checkout.paymentMethod', [ 'description' => null, 'icon' => null ], (string) $key, $label );

            $methods[] = [
                'key'         => (string) $key,
                'label'       => $label,
                'description' => is_string( $details['description'] ?? null ) && '' !== trim( $details['description'] ) ? trim( $details['description'] ) : null,
                'icon'        => is_string( $details['icon'] ?? null ) && '' !== trim( $details['icon'] ) ? trim( $details['icon'] ) : null,
            ];
        }

        return $methods;
    }

    /**
     * Readable names for the error summary's fields, keyed like the form
     * errors.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function errorLabels(): array
    {
        $fields = [
            'first_name'   => __( 'First name' ),
            'last_name'    => __( 'Last name' ),
            'company'      => __( 'Company' ),
            'phone'        => __( 'Phone' ),
            'country_code' => __( 'Country' ),
            'address1'     => __( 'Address' ),
            'address2'     => __( 'Apartment, suite, etc.' ),
            'city'         => __( 'City' ),
            'region'       => __( 'State / region' ),
            'region_code'  => __( 'State / region' ),
            'postal_code'  => __( 'Postal code' ),
        ];

        $labels = [
            'email'        => __( 'Email' ),
            'rate'         => __( 'Shipping option' ),
            'gateway'      => __( 'Payment method' ),
            'payment'      => __( 'Payment' ),
            'note'         => __( 'Order note' ),
            'accept_terms' => __( 'Terms and conditions' ),
            'password'     => __( 'Password' ),
            'review'       => __( 'Review order' ),
        ];

        foreach ( [ 'shipping' => __( 'Shipping address' ), 'billing' => __( 'Billing address' ) ] as $model => $section ) {
            foreach ( $fields as $field => $label ) {
                $labels[ $model . '.' . $field ] = __( ':section: :field', [ 'section' => $section, 'field' => $label ] );
            }
        }

        return $labels;
    }

    /**
     * Where the checkout posts, and the pages it links to.
     *
     * @since 1.0.0
     *
     * @return array<string, string|null>
     */
    public static function urls(): array
    {
        $route = static fn ( string $name ): ?string => StorefrontRoutes::has( $name ) ? StorefrontRoutes::url( $name ) : null;
        $host  = static function ( string $key ): ?string {
            $name = config( 'artisanpack.ecommerce-storefront-inertia.auth.' . $key );

            return is_string( $name ) && '' !== $name && Route::has( $name ) ? route( $name ) : null;
        };

        return [
            'checkout'         => $route( 'checkout' ),
            'contact'          => $route( 'checkout.contact' ),
            'address'          => $route( 'checkout.address' ),
            'shippingRate'     => $route( 'checkout.shipping-rate' ),
            'shipping'         => $route( 'checkout.shipping' ),
            'review'           => $route( 'checkout.review' ),
            'gateway'          => $route( 'checkout.gateway' ),
            'paymentConfirmed' => $route( 'checkout.payment.confirmed' ),
            'paymentFailed'    => $route( 'checkout.payment.failed' ),
            'paymentPayable'   => $route( 'checkout.payment.payable' ),
            'place'            => $route( 'checkout.place' ),
            'return'           => $route( 'checkout.return' ),
            'addressFormat'    => $route( 'address-format' ),
            'cart'             => $route( 'cart' ),
            'login'            => $host( 'login_route' ),
            'register'         => $host( 'register_route' ),
        ];
    }

    /**
     * The rate on the cart, narrowed to what the page shows: the stored
     * rate also carries the engine's method keys, the destination and the
     * carrier's own `meta`, which stay on the server.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array{id: string, label: string, amount: int, currency: string}|null
     */
    private static function chosenRate( Cart $cart ): ?array
    {
        $rate = CartPresenter::chosenRate( $cart );

        if ( null === $rate ) {
            return null;
        }

        return [
            'id'       => (string) ( $rate['id'] ?? '' ),
            'label'    => (string) ( $rate['label'] ?? '' ),
            'amount'   => (int) ( $rate['amount'] ?? 0 ),
            'currency' => (string) ( $rate['currency'] ?? $cart->currency ),
        ];
    }
}
