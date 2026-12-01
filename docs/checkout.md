---
title: Checkout
menu_order: 45
meta_description: The checkout's steps, routes and props, placing the order exactly once, payments that don't go through, stranded payments and the return route.
---

# Checkout

The checkout runs on the engine's `CheckoutService`. It renders at `/shop/checkout` (route `artisanpack.ecommerce.storefront.checkout`) as the Inertia page `EcommerceStorefront/Checkout/Index`. Each step is a form post to its own route, which saves the step and redirects back to the checkout on the step to show next. The page is never cached or indexed.

`Support\CheckoutFlow` holds the checkout's logic and `Inertia\Presenters\CheckoutPagePresenter` builds the page's props. What the Livewire checkout kept in component state lives in the session.

## In this section

- [Layouts](checkout/layouts.md): multi-step or single page, the terms checkbox, and adding your own steps.
- [Guest checkout](checkout/guest-checkout.md): the guest checkout policy, sign-in links, cart merging and marketing consent.
- [Account creation](checkout/account-creation.md): the optional "create an account" and swapping the action that does it.
- [Payment drivers](checkout/payment-drivers.md): how gateways render their payment UI, writing a driver, and testing with Stripe.

## Steps

| Step | Key | What the shopper does |
| --- | --- | --- |
| Contact | `contact` | Gives an email and, optionally, marketing consent (unchecked by default). The email is saved to the cart straight away, so the engine can follow up on an abandoned cart. |
| Address | `address` | Gives a shipping address and a billing address (or "same as shipping"). A cart that ships nothing asks for a billing address only, and the step is called "Billing address". Signed-in shoppers can pick a saved address and save a new one to their address book. |
| Shipping | `shipping` | Picks a rate from the engine's quote. Left out for carts that ship nothing. |
| Review | `review` | Checks the order, leaves an optional note (up to 2,000 characters), accepts the terms when a terms page is set, and optionally asks for an account. "Continue to payment" checks these and moves on. |
| Payment | `payment` | Picks a gateway and pays through its payment driver. A single gateway is picked for them. Confirming the payment places the order. When nothing is due, a "Place order" button places it instead. |

Satellites can add steps before address, shipping, review or payment. See [Layouts](checkout/layouts.md#adding-a-step).

A shopper can open a step once the steps before it are done, judged from the cart and the engine's checkout state. Completed steps can be reopened until the payment is confirmed. The current step is in the query string (`?step=payment`), so Back works. A requested step the shopper can't reach yet opens the furthest one they can.

Shipping rates are quoted again when the cart's lines or address change. A chosen rate the engine no longer offers is cleared, and the shopper is asked to choose again. A payment made for an old total no longer counts, so a cart change at the payment step creates a new payment session. Changing the cart's email after the review step means reviewing again when the shopper asked for an account.

Engine refusals, including an `ap.ecommerce.checkout.canTransitionTo` listener blocking a step, come back as an error on the field they name.

## Entry guards

When the checkout page loads:

- **Empty cart.** Back to the cart page with "Your cart is empty". Free lines a promotion added don't count.
- **Lines that can't be bought.** Back to the cart page, which marks them, with "Some items can't be bought".
- **Stock reservations.** The engine's `start()` holds the cart's stock for the engine's `checkout.reservation_ttl_minutes`. A line it had to reduce or remove is listed above the first step (`status.adjustments`). If nothing is left, the shopper goes back to the cart.
- **Guests.** The engine's `checkout.guest_checkout` setting decides whether a guest can continue. See [Guest checkout](checkout/guest-checkout.md).

Without the storefront's cart route (routes off), the reason shows in place of the checkout (`status.unavailable`) instead of redirecting.

## Routes

Every route is under `storefront.route_prefix` and `storefront.route_name_prefix`. Each POST redirects to the checkout on the step to show next (`?step=`), with the step's errors in the page's `errors` prop, the input (less the password) flashed back, and the live-region message in `status.announcement`. When the order is placed it redirects to the confirmation instead.

| Path | Method | Route name | Sends | Does |
| --- | --- | --- | --- | --- |
| `/checkout` | GET | `checkout` | `step` query | The checkout page. |
| `/checkout/contact` | POST | `checkout.contact` | `email`, `marketing_consent` | Saves the contact step. |
| `/checkout/address` | POST | `checkout.address` | `shipping`, `billing`, `billing_same_as_shipping`, `saved_shipping`, `saved_billing`, `save_to_address_book` | Saves the address step. Errors are keyed `shipping.city`, `billing.postal_code`, and so on. |
| `/checkout/shipping-rate` | POST | `checkout.shipping-rate` | `rate` | Chooses a rate straight away, so the totals follow it, and stays on the shipping step. |
| `/checkout/shipping` | POST | `checkout.shipping` | `rate` | Saves the shipping step. |
| `/checkout/steps/{step}` | POST | `checkout.step` | Nothing | A satellite's step reports it is done. |
| `/checkout/review` | POST | `checkout.review` | `note`, `accept_terms`, `create_account`, `password` | Saves the review step. |
| `/checkout/gateway` | POST | `checkout.gateway` | `gateway` | Sets the payment up with the chosen gateway. |
| `/checkout/payment/confirmed` | POST | `checkout.payment.confirmed` | `reference`, `token` | The driver reports a confirmed payment: places the order. |
| `/checkout/payment/failed` | POST | `checkout.payment.failed` | Nothing | The driver reports a failed payment. |
| `/checkout/payment/payable` | POST | `checkout.payment.payable` | `reference` | JSON: whether the session still pays for the order. See [Payment drivers](checkout/payment-drivers.md#the-payable-check). |
| `/checkout/place` | POST | `checkout.place` | `token` | Places a free order, or one whose payment is already confirmed. |
| `/checkout/return` | GET | `checkout.return` | `reference` or `payment_intent` query | Where a provider sends the shopper back. See [The return route](#the-return-route). |

## The page's props

`CheckoutIndexProps` in `-core` types every prop. In short:

| Prop | Holds |
| --- | --- |
| `layout` | `multi_step` or `single_page`. See [Layouts](checkout/layouts.md). |
| `step`, `progress`, `steps` | The open step, its number, and every step with its `label`, `number`, `complete`, `current` and `reachable`. A satellite step also has its client `component` key and the `completeUrl` it posts to. |
| `status` | `unavailable`, `signInRequired`, `needsAccount`, `isGuest`, `placedOrder` (the number, when there is no confirmation page to go to), `adjustments` and `announcement`. |
| `forms` | What each step's form starts from: the cart's values, else the shopper's account and saved addresses. `null` when the steps aren't shown. |
| `address` | `ships`, the saved addresses to pick from, whether a new one can be saved, and the address forms for the countries in `forms`. |
| `shipping` | The quoted `rates`, a `notice` when the shopper has to choose again, and the `chosen` rate. |
| `review` | `termsUrl`, `offersAccount`, `noteMaxLength`, and a `summary` of the finished review. |
| `payment` | `required`, the gateway `methods`, the driver `setup`, the one-time `token`, `confirmed`, `stranded`, `problem` and `gatewayLabel`. See [Payment drivers](checkout/payment-drivers.md). |
| `placement` | An order placed whose payment isn't finished: its `number` and details. |
| `summary` | The order summary: the cart's lines and totals. `null` for a placed order. |
| `problems` | What went wrong setting the open step up (rates that couldn't be quoted, a gateway that can't be shown), keyed like the form errors. |
| `errorLabels` | A readable name for every error key ("Shipping address: City"), for the error summary. |
| `urls` | Where each step posts, the return route, the address-format JSON route, the cart, and your sign-in and register pages. A URL is `null` when its route isn't registered. |

`shipping.chosen` is cut down to `{ id, label, amount, currency }`, so the carrier's own data stays on the server. Its `amount` is the rate's own price in minor units, not what is charged: under free shipping the totals show zero while `amount` still holds the rate's price. Show the charge from `summary.totals`.

## Placing the order

Payment is the last step, so the shopper has already reviewed the order, left their note, accepted the terms and asked for an account before they pay. Confirming the payment places the order.

1. **Review.** `checkout.review` checks the note length, the terms and the account password (see [Account creation](checkout/account-creation.md)). What the shopper reviewed is kept in the session for this cart, with the password encrypted. The order is placed with it, even after a provider's redirect.
2. **Payment session.** Choosing a gateway creates (or reuses) a payment session through the engine's `createPaymentSession()`, with its return URL set to `checkout.return`. The gateway's client config names a driver, and the page's `payment.setup` tells the client which component draws it. A gateway with no registered driver is hidden with "This payment method isn't available". See [Payment drivers](checkout/payment-drivers.md).
3. **Action token.** The payment step's props carry a one-time action token, `payment.token`. The client sends it back with `checkout.payment.confirmed` or `checkout.place`.
4. **Driver confirms.** The shopper pays in the driver's UI, and the driver reports the session reference. The server checks the reference is the cart's session, then asks the gateway whether it is confirmed (authorized, succeeded or processing) for the cart's current total and currency. A request from the browser alone never counts.
5. **Finalize.** Every step a satellite added is checked again on the server. Then the `ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder` action fires with the cart and the context, and the engine's `finalize( $cart, $reference, $context )` places the order. The context holds the reviewed note (sanitized), the IP address and the user agent.
6. **Confirmation.** When the payment is captured, the account the shopper asked for is created and they are redirected to the confirmation. Guests get a link signed with an order-view token. Without the storefront's confirmation route, the checkout says the order is placed instead (`status.placedOrder`).

**Free orders.** When nothing is due (`payment.required` is `false`), the payment step shows "Your order is free, so there's nothing to pay." and **Place order**, which posts the token to `checkout.place` and places the order the same way, without a payment session.

**After the payment is confirmed**, the shopper can't go back to the contact, address or shipping step, change the gateway, or set up another payment, so they can't be charged twice. The checkout says "Your payment is confirmed. Contact us to change this order." If placing the order fails after the payment was confirmed, the payment step shows "Your payment is confirmed. Place your order to finish." with **Place order** (`payment.confirmed` is `true`).

### Exactly once

A double click, a driver reporting the same confirmation twice, or a retried request must not place two orders. `Support\ActionGuard` makes sure of it:

- The payment step mints the token with `ActionGuard::issue( 'checkout', 'place-order', $cart )`. The token is a nonce and an issue time, signed with the app key over the shopper (their user id, or the session id for a guest), the context, the action and the cart. It can't be forged, and it can't be used for another cart or by another shopper.
- Placing the order runs inside `ActionGuard::run()`, under the engine's `IdempotentAction` and the `ecommerce.checkout.finalize` rate limit. The first request with a token places the order. A repeat replays the first one's result instead of placing another.
- A token that is invalid or older than 12 hours runs nothing, with a "This page has expired. Reload the page and try again." toast. A repeat that arrives while the first is still running gets "Still working on it." The engine's `finalize()` is idempotent per cart too, and checks the session with the provider again before capturing.

See [Advanced](advanced.md#one-time-action-tokens) to use `ActionGuard` for your own writes.

### When the provider's webhook places the order first

A provider can tell the engine about a successful payment before the checkout hears from the driver. The engine's payment reconciler then places the order from the cart. The checkout still finds that order and carries on from it, rather than saying the cart is empty:

- a paid order goes to its confirmation, and the account the shopper asked for is created;
- the note the shopper reviewed is copied onto the order when the webhook placed it without one;
- an unpaid order shows its payment again, as below.

### When the payment doesn't go through

| Outcome | What happens |
| --- | --- |
| Captured | The confirmation, as above. |
| Held for review by fraud screening | The payment is confirmed, but the store has to approve the order. The shopper goes to the confirmation with "We're reviewing your order and will email you shortly." |
| Challenged (the bank wants 3-D Secure) | The order is placed but not paid. The payment step shows again for the order's own payment session: "Your bank needs you to confirm this payment. Confirm it below to finish your order." |
| Failed (declined) | As challenged, with the provider's message. |
| Blocked by fraud screening | A generic "We couldn't process your order. Please contact the store for help." The reason is never shown. |
| Refused before placing | The shopper goes back to the step that needs fixing, with the engine's message. A payment problem (including `totals-changed`) clears the confirmed payment, so they pay again. |

### Placed but unpaid

Placing the order turns the cart into the order, so after a challenged or failed payment there is no open cart left. `Support\CheckoutPlacement` remembers the order in the session. When the shopper reloads checkout, or comes back from the provider:

- a paid order, or one held for the store's review, goes to its confirmation;
- a payment confirmed on return finishes the order;
- otherwise the payment shows again for the order (`placement`), with "Your order {number} is placed, but its payment isn't finished. Pay below to complete it."

A canceled, failed or refunded order is forgotten.

## Stranded payments

A stranded payment is one the gateway confirmed that can't become the order, because it was made for an earlier cart total, or for a payment session the cart has since replaced (in another tab, or before a reload). The shopper has been charged, so the checkout must never ask them to pay again. `Support\StrandedPayments` spots one when a driver reports it, when a driver reports a failure for a confirmed session, and on the return route. Recording one:

- reports it with `report()`, so it shows in your error tracking;
- fires the `ap.ecommerceStorefrontInertia.checkout.paymentMismatch` action with the cart, the gateway key, the session reference and the `PaymentSession`, so you can alert staff, refund, or place the order by hand;
- keeps it in the session for that cart, so the checkout stays locked across reloads and the return route: no new payment session, and the payment step's `payment.stranded` says "We've received your payment, but haven't placed your order" and "Don't pay again: contact us and we'll sort it out."

```php
use App\Notifications\StrandedPaymentNotification;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession;
use Illuminate\Support\Facades\Notification;

addAction( 'ap.ecommerceStorefrontInertia.checkout.paymentMismatch', function ( Cart $cart, string $gateway, string $reference, PaymentSession $session ): void {
	Notification::route( 'mail', config( 'mail.from.address' ) )
		->notify( new StrandedPaymentNotification( $cart, $gateway, $reference ) );
} );
```

The checkout remembers the last ten payment sessions it showed for each cart. So a confirmation or a return for a session the cart has since replaced is recognized as this shopper's payment, rather than refused as someone else's. With engine 1.4, an order the engine held for a stranded payment (`meta.payment_mismatch`) counts as held for review and never asks for payment again.

## The return route

`/shop/checkout/return` (`checkout.return`) is where a redirect gateway, 3-D Secure, or a payment method that redirects sends the shopper. The storefront gives the engine this URL as the session's return URL, and Stripe's driver gets it as `returnUrl`. It asks the gateway about the cart's session. A `reference` (or Stripe's `payment_intent`) in the query string must match it.

- **Confirmed for the current total:** back to checkout at the payment step (`?step=payment`), which places the order with what the shopper reviewed.
- **Not confirmed:** back to the payment step with a toast ("Your payment wasn't completed."), saying when the bank wants the payment confirmed.
- **Confirmed for another total, or for a session the cart has replaced:** stranded, as above.
- **A reference that isn't this checkout's:** back to the payment step with "That payment doesn't belong to this checkout."
- **No session on the cart:** back to checkout as it is.
- **An order placed but unpaid:** checked the same way against the order's session. A paid order, or one held for review, goes to its confirmation. This order wins over an open cart when the returned reference is its payment, so a shopper who has started a new cart can still finish it.

Each return counts against the shopper's `ecommerce.cart.mutate` limit, because it asks the provider about the session. Over the limit, the shopper goes back to the payment step with "Too many attempts. Try again in a moment."

## Checkout hooks

| Hook | Kind | Arguments | Use |
| --- | --- | --- | --- |
| `ap.ecommerceStorefrontInertia.checkout.steps` | Filter | `array $steps`, `Cart $cart` | Add steps. See [Layouts](checkout/layouts.md#adding-a-step). |
| `ap.ecommerceStorefrontInertia.checkout.paymentMethod` | Filter | `array $details`, `string $key`, `string $label` | A gateway card's description and icon. See [Payment drivers](checkout/payment-drivers.md#the-gateway-cards). |
| `ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder` | Action | `Cart $cart`, `array $context` | Runs just before the engine places the order. Throw the engine's `CheckoutException( $field, $code, $message )` to stop it; the message shows on that field. |
| `ap.ecommerceStorefrontInertia.checkout.paymentMismatch` | Action | `Cart $cart`, `string $gateway`, `string $reference`, `PaymentSession $session` | A stranded payment was recorded. |
| `ap.ecommerceStorefrontInertia.checkout.marketingConsentPending` | Action | `Order $order`, `Customer $customer` | A guest's consent needs confirming. See [Guest checkout](checkout/guest-checkout.md#marketing-consent). |

The engine's own checkout hooks, such as `ap.ecommerce.checkout.canTransitionTo` and `ap.ecommerce.checkout.finalized`, apply too. Every hook is listed in [Hooks](reference/hooks.md).

> **Warning:** The checkout's session keys (`ecommerce-storefront.checkout.*`) are the same as ecommerce-storefront-livewire's. When both storefronts are installed for a migration, don't let one shopper's session check out through both.
