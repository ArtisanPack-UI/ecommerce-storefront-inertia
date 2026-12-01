---
title: Payment Drivers
menu_order: 40
meta_description: How gateways render their payment UI through payment drivers, the PHP and client registries, the built-in drivers, writing a driver and testing with Stripe.
---

# Payment Drivers

Payment gateways live in the engine. The storefront doesn't know any gateway: it asks the gateway how its payment step should be rendered, and hands that to a **payment driver**, which draws the payment UI in the browser and reports the outcome back to the checkout.

A driver has two halves that share one key:

- **The server half** is an entry in `ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry`. It maps the driver to a client component key and turns the gateway's client config into the component's props.
- **The client half** is a React or Vue component, registered under that component key in the `paymentDrivers` client registry from `@artisanpack-ui/ecommerce-storefront-core`. It implements the `PaymentDriver` contract.

## The gateway cards

The payment step lists the available gateways (`payment.methods`) as radio cards under "Payment method". Choosing one posts `gateway` to `checkout.gateway`, which sets up its payment session, and the chosen card opens to hold its driver. "Your order is placed as soon as your payment is confirmed." follows the cards. With a single gateway it is chosen for the shopper, and its card ("Pay with {gateway}") has no radio.

A card shows the gateway's name. Give it a line under the name and an icon with the `ap.ecommerceStorefrontInertia.checkout.paymentMethod` filter. It gets `[ 'description' => null, 'icon' => null ]`, the gateway's key and its name; either left empty isn't shown:

```php
addFilter( 'ap.ecommerceStorefrontInertia.checkout.paymentMethod', function ( array $details, string $key, string $label ): array {
	return match ( $key ) {
		'paypal' => [ 'description' => __( 'You\'ll continue to PayPal to pay, then come back here.' ), 'icon' => 'external-link' ],
		'stripe' => [ 'description' => null, 'icon' => 'credit-card' ],
		default  => $details,
	};
} );
```

## How a gateway describes its payment step

A gateway whose payment step runs in the browser implements the engine's `Contracts\RendersClientPayment`:

```php
public function clientConfig( Cart $cart, PaymentSession $session ): array;
```

It returns:

```php
[
	'driver'          => 'stripe-payment-element', // which driver renders it
	'flow'            => 'embedded',               // or 'redirect'
	'publishable_key' => 'pk_…',                   // optional
	'client_secret'   => 'pi_…_secret_…',          // optional
	'redirect_url'    => null,                     // for redirect flows
	'options'         => [ 'locale' => 'auto' ],   // driver-specific (locale, appearance, …)
]
```

The checkout builds it with the engine's `Support\ClientPaymentConfig::for( $gateway, $cart, $session )`, which also:

- describes a gateway without the contract as `redirect` when its session has a redirect URL, and as not renderable otherwise;
- runs the result through the engine's `ap.ecommerce.payment.clientConfig` filter (`?array $config, PaymentGateway $gateway, Cart $cart, PaymentSession $session`);
- adds `gateway` (the gateway key).

> **Warning:** The client config, or the props built from it, is sent to the browser. It may only hold values the provider means to be public, such as a publishable key or a client secret scoped to one payment. Never put a secret key in it.

## The server registry

`PaymentDriverRegistry` maps a `driver` to a client component key, and optionally to a callable that builds the component's props. The checkout looks up the gateway's `driver` there. A gateway whose driver isn't registered, or that isn't renderable, is hidden from the payment step with "This payment method isn't available".

```php
public function register( string $driver, string $component, ?callable $props = null ): void
public function has( string $driver ): bool
public function component( string $driver ): ?string
public function props( string $driver, array $config, Cart $cart, PaymentSession $session ): array
public function all(): array
```

| Method | Does |
| --- | --- |
| `register()` | Adds a driver, or replaces the one with the same name. `$component` is the `paymentDrivers` client registry key. `$props` gets the client config, the cart and the payment session, and returns the component's props. Throws an `InvalidArgumentException` when the driver or component is empty. |
| `has()` | Whether a driver is registered. |
| `component()` | The client component key for a driver, or `null`. |
| `props()` | The props for a session: the props callable's result, or the client config as it is when there is no callable. |
| `all()` | Every driver, `driver => component key`. |

The Livewire storefront's registry took a Livewire component. This one takes a client component key, and the props callable keeps what the browser gets down to what the component needs. A gateway satellite registers its driver from its service provider's `boot()`. Guard on the class, so the gateway still works without this storefront:

```php
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry;

if ( class_exists( PaymentDriverRegistry::class ) ) {
	app( PaymentDriverRegistry::class )->register(
		'acme-pay',
		'acme-pay',
		fn ( array $config, Cart $cart, PaymentSession $session ): array => [
			'publicKey'    => (string) ( $config['publishable_key'] ?? '' ),
			'clientSecret' => (string) ( $config['client_secret'] ?? '' ),
			'locale'       => (string) ( $config['options']['locale'] ?? 'auto' ),
		],
	);
}
```

### Registering drivers in config

A host can list drivers in the config instead, `driver => client component key`:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'payments' => [
	'drivers' => [
		'acme-pay' => 'acme-pay',
	],
],
```

A config entry has no props callable, so its component gets the client config as it is. The two core drivers are always registered. A config entry with the same key replaces one, and config entries always win. A core driver a satellite registered before the storefront booted is left in place.

## What the payment step sends

The chosen gateway's session reaches the page as `payment.setup` (`StorefrontPaymentSetup` in `-core`):

| Key | Holds |
| --- | --- |
| `gateway` | The gateway key. |
| `label` | The gateway's name ("Pay with …"). |
| `reference` | The payment session's reference: what the driver reports confirmed. |
| `driver` | The driver the gateway's client config names. |
| `component` | The `paymentDrivers` client registry key to render. |
| `props` | The driver's props. |

Beside it, `payment.token` is the one-time token that places the order. The storefront sends it back with the confirmation; the driver doesn't handle it. When a cart change makes a new payment session, `setup.reference` changes, and the page mounts a fresh driver.

## The core drivers

| Driver | Component key | Used for |
| --- | --- | --- |
| `stripe-payment-element` | `stripe-payment-element` | The engine's Stripe gateway. On-site card and wallet entry with Stripe's Payment Element. |
| `redirect` | `redirect` | Any gateway that sends the shopper away to pay. "Continue to {gateway}" sends the browser to the session's redirect URL. |

Their props are built by `Support\PaymentDriverProps`:

**`redirect`** (`RedirectPaymentDriverProps`):

| Prop | Holds |
| --- | --- |
| `redirectUrl` | The provider's page. `null` when it's missing or isn't an `http(s)` URL: the component then says the method isn't available. |

`createRedirectDriver()` in `-core` is this driver's behavior, for both stacks.

**`stripe-payment-element`** (`StripePaymentElementDriverProps`):

| Prop | Holds |
| --- | --- |
| `available` | `false` without a publishable key or client secret: the method isn't available. |
| `publishableKey` | The Stripe publishable key. |
| `clientSecret` | The PaymentIntent's client secret. |
| `locale` | The gateway's `options.locale`, else `auto`. |
| `appearance` | The gateway's `options.appearance`, else `[]`. |
| `returnUrl` | Where Stripe returns after a payment method that redirects: the `checkout.return` route (or the checkout's payment step when that route isn't registered). |

The React and Vue packages' Stripe component loads Stripe.js through `@stripe/stripe-js` and mounts the Payment Element with these props. Before confirming, it asks the [payable check](#the-payable-check) whether the session still pays for the order, then confirms with `redirect: 'if_required'`, so 3-D Secure runs in the page and methods that must redirect come back through the return route. No card data passes through the server. With a Content Security Policy, allow `script-src https://js.stripe.com`, `frame-src https://js.stripe.com https://hooks.stripe.com` and `connect-src https://api.stripe.com`.

## The client contract

A driver's client half implements `PaymentDriver` from `-core`, in either stack. The component registered under the driver's key wraps it: it calls `mount()` once its element is in the page, `confirm()` when the shopper presses pay, and shows `error()`'s message.

```ts
interface PaymentDriver<TProps extends object = Record<string, unknown>> {
  /** Sets the provider's UI up in `element`. */
  mount(element: HTMLElement | null, context: PaymentDriverContext<TProps>): void | Promise<void>;
  /** Takes the payment; resolves how it went. */
  confirm(context: PaymentDriverContext<TProps>): Promise<PaymentDriverResult>;
  /** Shows a failure the storefront learned of (a refusal from the server). */
  error?(message: string): void;
  /** Tears the provider's UI down. */
  unmount?(): void;
}
```

The context the storefront gives it:

| Key | Holds |
| --- | --- |
| `payment` | The `StorefrontPaymentSetup`, with the driver's typed `props`. |
| `returnUrl` | The return route (`urls.return`), for providers that redirect or run 3-D Secure off the page. |
| `stillPayable()` | Asks the server whether the session still pays for the order. Resolves `false` when it doesn't; the storefront then reloads the payment step. |

`confirm()` resolves one of three results, and the storefront acts on it:

| Result | The storefront |
| --- | --- |
| `{ status: 'confirmed', reference }` | Posts `reference` and the page's `payment.token` to `checkout.payment.confirmed`. The server checks the session with the gateway and places the order. |
| `{ status: 'redirect', url }` | Sends the browser to the provider's page, which comes back to the return route. |
| `{ status: 'failed', message }` | Shows the message as plain text and posts to `checkout.payment.failed`. The shopper stays on the payment step. |

The server never trusts the `confirmed` post on its own. It checks the reference against the cart's session and asks the gateway whether the session is confirmed for the cart's current total and currency, then places the order under the action token, so a repeated confirmation places one order. See [Checkout](../checkout.md#placing-the-order).

`paymentFailureMessage( message )` from `-core` turns a provider's error into text the checkout can show: tags removed, whitespace collapsed, at most `PAYMENT_FAILURE_MAX_LENGTH` (300) characters, and a generic message when nothing is left.

### The payable check

`checkout.payment.payable` (POST, JSON) answers whether a payment session still pays for the order the shopper is placing, so a total that changed in another tab isn't charged. Drivers that take the payment in the page call it before confirming, through `context.stillPayable()`.

| Sends | Answers |
| --- | --- |
| `reference` | `{ "payable": true }` or `{ "payable": false }` |

It's `true` for the placed order's own session, or for the cart's session when the gateway's amount and currency still match the cart's total. A reference that isn't the cart's is `false`. Each check counts against the shopper's `ecommerce.cart.mutate` limit; over it, the answer is a `429` with `{ "payable": false, "toasts": [ … ] }`.

## Writing a payment driver

An embedded "Acme Pay" card form. Acme Pay is made up: swap in your provider's client SDK calls.

**1. The gateway** (in your gateway satellite) names the driver in its client config:

```php
use ArtisanPackUI\Ecommerce\Contracts\PaymentGateway;
use ArtisanPackUI\Ecommerce\Contracts\RendersClientPayment;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession;

class AcmePayGateway implements PaymentGateway, RendersClientPayment
{
	// … key(), label(), createPaymentSession(), retrievePaymentSession(), capturePayment(), …

	public function clientConfig( Cart $cart, PaymentSession $session ): array
	{
		return [
			'driver'          => 'acme-pay',
			'flow'            => 'embedded',
			'publishable_key' => (string) config( 'services.acme_pay.public_key' ),
			'client_secret'   => $session->clientSecret,
			'redirect_url'    => null,
			'options'         => [ 'locale' => app()->getLocale() ],
		];
	}
}
```

**2. The server registry entry** maps `acme-pay` to the client component key and builds its props, as in [The server registry](#the-server-registry).

**3. The client driver** implements the contract:

```ts
import {
  __,
  paymentFailureMessage,
  type PaymentDriver,
} from '@artisanpack-ui/ecommerce-storefront-core';
import { AcmePay, type AcmeCard } from '@acme/pay-js';

interface AcmePayProps {
  publicKey: string;
  clientSecret: string;
  locale: string;
}

export function createAcmePayDriver(): PaymentDriver<AcmePayProps> {
  let card: AcmeCard | null = null;

  return {
    mount(element, { payment }) {
      if (element) {
        card = AcmePay(payment.props.publicKey, { locale: payment.props.locale }).mountCard(element);
      }
    },

    async confirm(context) {
      if (!card || !(await context.stillPayable())) {
        return { status: 'failed', message: __("Your payment couldn't be completed. Try again or use another payment method.") };
      }

      // Card data goes from Acme's iframe straight to Acme, never to the server.
      const result = await card.confirm(context.payment.props.clientSecret, { returnUrl: context.returnUrl });

      return result.error
        ? { status: 'failed', message: paymentFailureMessage(result.error.message) }
        : { status: 'confirmed', reference: context.payment.reference };
    },

    unmount() {
      card?.destroy();
      card = null;
    },
  };
}
```

**4. The client component** wraps the driver, and is registered under the component key when the storefront boots:

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceStorefrontRegistries } from '@artisanpack-ui/ecommerce-storefront-core';
import { AcmePayment } from './AcmePayment';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<ComponentType<any>>) => {
  registries.paymentDrivers.register('acme-pay', AcmePayment);
});
```

How a component wraps a `PaymentDriver` in each stack is covered in the [ecommerce-storefront-react](https://docs.artisanpackui.dev/ecommerce-storefront-react/home) and [ecommerce-storefront-vue](https://docs.artisanpackui.dev/ecommerce-storefront-vue/home) docs.

A redirect-only gateway needs no driver of its own: leave out `RendersClientPayment`, give its session a redirect URL, and the core `redirect` driver handles it.

### PCI

Card data must never reach the server, the page's props or an Inertia request. Your client code sends it straight to the provider (in the provider's iframe or SDK), and the driver only ever reports the provider's own session reference. Keep the provider's form in an element your framework doesn't re-render, and tear it down in `unmount()`.

## Testing with Stripe test mode

The package's own tests never talk to Stripe: they use fake gateways from `tests/Fixtures/Gateways`. To try the real Stripe flow by hand:

1. **Install the SDK.** The engine's Stripe gateway needs `stripe/stripe-php`:

   ```bash
   composer require stripe/stripe-php
   ```

   The React or Vue storefront's Stripe component also needs `@stripe/stripe-js`.

2. **Add your test keys** from the Stripe dashboard (test mode) to `.env`:

   ```env
   ECOMMERCE_STRIPE_ENABLED=true
   ECOMMERCE_STRIPE_SECRET_KEY=sk_test_…
   ECOMMERCE_STRIPE_PUBLISHABLE_KEY=pk_test_…
   ECOMMERCE_STRIPE_WEBHOOK_SECRET=whsec_…
   ```

   These are the engine's `gateways.stripe` config. The gateway registers as `stripe` only when it is enabled and the SDK is installed. Store owners can also switch it on with **Enable Stripe** on the admin's Payments settings; the keys always come from the environment. `ECOMMERCE_STRIPE_CAPTURE_METHOD` is `automatic` (default) or `manual`.

3. **Forward webhooks.** The engine receives provider webhooks at `POST /ecommerce/webhooks/{provider}` (route `ecommerce.webhooks`), so Stripe's is `/ecommerce/webhooks/stripe`. With the Stripe CLI:

   ```bash
   stripe listen --forward-to https://your-store.test/ecommerce/webhooks/stripe
   ```

   Put the `whsec_…` secret it prints in `ECOMMERCE_STRIPE_WEBHOOK_SECRET`. A verified webhook with a payment outcome queues the engine's payment reconciliation, so run a queue worker. The checkout doesn't wait for webhooks, but they matter when the shopper closes the tab after paying: the reconciler places the order from the cart, and the checkout picks that order up (see [Checkout](../checkout.md#when-the-providers-webhook-places-the-order-first)).

4. **Check out** at `/shop/checkout` and pay with a test card. Use any future expiry date and any CVC.

   | Card | Result |
   | --- | --- |
   | `4242 4242 4242 4242` | Succeeds. |
   | `4000 0025 0000 3155` | Asks for 3-D Secure. Completing the challenge confirms the payment and places the order; failing it keeps the shopper on the payment step. |
   | `4000 0000 0000 0002` | Declined ("Your card was declined"). |
   | `4000 0000 0000 9995` | Declined for insufficient funds. |

Payment methods that redirect (and 3-D Secure, when Stripe can't run it in the page) come back to `/shop/checkout/return`. A confirmed payment goes back to the checkout's payment step, which places the order. The storefront passes that URL to the engine as the session's return URL, which must be on your site. Without it, the engine turns off Stripe's redirect-based payment methods.
