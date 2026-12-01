---
title: Guest Checkout
menu_order: 20
meta_description: The guest checkout policy, sign-in and register links, merging carts on sign-in, email capture and how marketing consent is recorded.
---

# Guest Checkout

Whether a shopper without an account can check out is the engine's `checkout.guest_checkout` setting. Change it on the admin's Checkout settings ("Guest checkout"), or set its config default with `ECOMMERCE_GUEST_CHECKOUT`. The storefront reads it through `CheckoutService::guestCheckout()`, and the engine enforces it again when the order is placed.

A guest is a shopper whose cart has no customer. Sign-in and registration belong to your app: the storefront only links to them.

## Policies

| Value | Admin label | What a guest sees |
| --- | --- | --- |
| `allowed` (default) | Allowed | The full checkout. The contact step offers "Have an account? Sign in for faster checkout". |
| `required_account` | Create an account during checkout | The contact step says "You'll need an account to pay", with **Sign in** and **Create an account**. The guest can fill in contact, address and shipping, but no payment session is created until they sign in or register (`status.needsAccount`). |
| `disabled` | Sign in required | No checkout: "Sign in to check out", with **Sign in** and **Create an account** (`status.signInRequired`). |

An unknown value is treated as `allowed`.

If the engine refuses a guest at any step with `account-required` (for example, the policy changed while they were checking out), the checkout shows the engine's message, and under `disabled` switches to the "Sign in to check out" screen.

## Sign-in and register links

The buttons link to your routes, named in this package's config. They reach the page as `urls.login` and `urls.register`:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'auth' => [
	'login_route'    => 'login',
	'register_route' => 'register',
],
```

A route name that doesn't exist hides its button. When a guest opens checkout, the storefront stores the checkout URL as Laravel's `url.intended`, so a sign-in or registration that redirects with `redirect()->intended()` brings them back to checkout.

## Cart merge on sign-in

When the guest signs in, the engine merges their guest cart into their account cart (`cart.merge_on_login`, on by default). Quantities of the same line are added together, capped by stock. See the engine's [documentation](https://docs.artisanpackui.dev/ecommerce/home) for the rules.

When the two carts are in different currencies, the engine doesn't merge them on its own. The storefront's merge prompt (the layout's `cartMerge` prop) asks the shopper to keep the guest cart's currency, switch to the account cart's, or not merge. See [Cart](../usage/cart.md#cart-merge-prompt).

## Email capture

The contact step asks every shopper for an email address, filled in from the cart or, for a signed-in shopper, their account. Saving the step (`checkout.contact`) validates it (required, a valid address, up to 254 characters) and saves it to the cart through `CheckoutService::setEmail()`, before any payment. That lets the engine follow up on carts left in checkout (`cart.abandoned_after_minutes`).

For a guest, the order's email is what order lookup and claiming match against. See [Orders](../usage/orders.md).

## Marketing consent

The contact step has an "Email me news and offers" checkbox, unchecked by default, sent as `marketing_consent`. The choice is kept on the cart (`carts.meta.storefront_marketing_consent`) until the order is placed. `Support\CheckoutMarketingConsent` then records a "yes" on the engine's `ap.ecommerce.checkout.finalized` action, so it also covers orders the provider's webhook placed. Unticked, nothing is written.

**On the order**, as the audit trail, under `orders.meta.marketing_consent`:

| Key | Holds |
| --- | --- |
| `given` | `true` |
| `at` | When, as an ISO 8601 time |
| `source` | `storefront-checkout` |
| `customer_id` | The customer whose preference it concerns, or `null` |
| `customer_created` | `true` when the guest's customer record was created for it |
| `applied` | Whether the customer's `accepts_marketing` was set |

**On the customer**, as `accepts_marketing`, through the engine's `CustomerService::updateProfile()`. That is the order's customer or, for a guest, the customer for the order's email (`findOrCreateForEmail()`).

A guest's tick never overrides someone else's choice:

- It never changes the preferences of a customer linked to a user account. That shopper manages them while signed in. `customer_id` is `null` then.
- It never opts in a customer record that already existed (from earlier guest orders) and hasn't opted in, because the checkout email isn't verified and that customer may have opted out. The consent is kept on the order with `applied` set to `false`, and the `ap.ecommerceStorefrontInertia.checkout.marketingConsentPending` action fires with the order and the customer, so you can ask that address to confirm (double opt-in).

```php
use App\Notifications\ConfirmMarketingConsent;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Order;
use Illuminate\Support\Facades\Notification;

addAction( 'ap.ecommerceStorefrontInertia.checkout.marketingConsentPending', function ( Order $order, Customer $customer ): void {
	Notification::route( 'mail', $customer->email )->notify( new ConfirmMarketingConsent( $customer ) );
} );
```

A failure while recording consent is reported and never holds up the order.
