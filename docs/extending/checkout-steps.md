---
title: Checkout Steps
menu_order: 60
meta_description: Add a step to the storefront checkout, such as an age check, with a server definition, an optional completion check and a React or Vue component.
---

# Checkout Steps

The checkout's core steps are `contact`, `address`, `shipping` (only for carts that ship), `review` and `payment`. Payment comes last, so confirming the payment places the order. A satellite adds its own step, such as an age check or a gift note, in two halves that share a component key:

- **The server half** is an entry in the `ap.ecommerceStorefrontInertia.checkout.steps` filter: the step's label, its component key, where it goes, and optionally how the server checks it's done.
- **The client half** is a React or Vue component, registered under the component key in the `checkoutSteps` client registry.

Steps work the same in both checkout layouts. See [Checkout layouts](../checkout/layouts.md).

## Adding a step

The filter receives the steps keyed by step key and the cart. `ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutSteps` applies it:

```php
use ArtisanPackUI\Ecommerce\Models\Cart;

addFilter( 'ap.ecommerceStorefrontInertia.checkout.steps', function ( array $steps, Cart $cart ): array {
	if ( ! AgeChecks::required( $cart ) ) {
		return $steps;
	}

	$steps['age-check'] = [
		'label'     => __( 'Date of birth' ),
		'component' => 'age-check',
		'before'    => 'payment',
		'complete'  => fn ( Cart $cart ): bool => AgeChecks::passed( $cart ),
	];

	return $steps;
} );
```

| Key | Required | Meaning |
| --- | --- | --- |
| The step key | Yes | 1 to 64 lowercase letters, numbers, `_` and `-`, starting with a letter or number. It can't be a core step's key. |
| `label` | Yes | The step's name in the progress bar and heading |
| `component` | Yes | The client component key in the `checkoutSteps` registry |
| `before` | No | The core step it goes before: `address`, `shipping`, `review` or `payment`. Default `review`. |
| `complete` | No | A callable `( Cart $cart ): bool` the server asks whether the step is done |

- **Core steps can't be removed, relabeled or reordered.** Entries for core keys are ignored.
- **Added steps sit before `before`,** in the order they were added. When `before` is `shipping` and the cart doesn't ship, the step goes before `review`.
- **A malformed entry is ignored:** a bad key, no label or component, or a `complete` that isn't callable.

## Completing a step

The step's component gets the step (`StorefrontCheckoutStep` in `-core`): its `key`, `label`, `component`, `number`, whether it's `complete`, `current` and `reachable`, and its `completeUrl`. Once the shopper has done what the step asks, the component posts to `completeUrl`, the `checkout.step` route (`checkout/steps/{step}`). The checkout redirects back on the next step.

A step whose component does its own work (saving a date of birth, say) posts to your own route first, then to `completeUrl` once that request succeeds. With a `complete` callable, the server only counts the step as done after your route has saved what the callable checks. Here `/age-check` stands for your satellite's route: it validates the date, saves the check that `AgeChecks::passed()` reads, and redirects back.

```tsx
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { __, type StorefrontCheckoutStep } from '@artisanpack-ui/ecommerce-storefront-core';

export function AgeCheck({ step }: { step: StorefrontCheckoutStep }) {
  const [dateOfBirth, setDateOfBirth] = useState('');

  const confirm = () => {
    router.post('/age-check', { date_of_birth: dateOfBirth }, {
      preserveScroll: true,
      onSuccess: () => {
        if (null !== step.completeUrl) {
          router.post(step.completeUrl, {}, { preserveScroll: true });
        }
      },
    });
  };

  return (
    <div>
      <label>
        {__('Date of birth')}
        <input type="date" value={dateOfBirth} onChange={(event) => setDateOfBirth(event.target.value)} />
      </label>
      <button type="button" onClick={confirm}>{__('Continue')}</button>
    </div>
  );
}
```

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceStorefrontRegistries } from '@artisanpack-ui/ecommerce-storefront-core';
import { AgeCheck } from './AgeCheck';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<ComponentType<any>>) => {
  registries.checkoutSteps.register('age-check', AgeCheck);
});
```

A post for a step that isn't an added step, or one the shopper can't reach yet (an earlier step isn't done), moves the shopper to the furthest step they can open instead.

## Holding the shopper back

The `completeUrl` request comes from the browser, so on its own it only says the shopper clicked. For a step that must hold the shopper back, give it a `complete` callable:

- **With `complete`,** the server asks the callable whether the step is done. The post alone no longer counts. The checkout asks again just before it places the order, and refuses with "Finish the steps above before placing your order." if any added step isn't done.
- **Without `complete`,** the step counts as done once the shopper posts to `completeUrl` (and only when they could reach it).

Keep `complete` fast and free of side effects: it runs each time the checkout works out its steps.

## Before the order is placed

After every added step is checked, and just before the order is placed, the storefront fires the `ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder` action with the cart and the placement context (the note, IP address and user agent). Use it for a last check or to copy your step's data onto the order. See [Checkout](../checkout.md).

## Related

- [Checkout layouts](../checkout/layouts.md): multi-step and single-page.
- [Payment drivers](../checkout/payment-drivers.md): the payment step's UI per gateway.
- [Client hooks](client-hooks.md): `HOOKS.register` and the other client registries.
- [Hooks reference](../reference/hooks.md)
