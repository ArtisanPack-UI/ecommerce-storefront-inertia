---
title: Toasts
menu_order: 40
meta_description: Queue storefront toasts from a controller with Toasts, add actions such as Undo, how the next page shows them once, and how to change them in the browser.
---

# Toasts

A storefront write tells the shopper how it went with a toast. The controller queues the toast and redirects back; the page that loads next receives it in the `ecommerceStorefront.toasts` shared prop, and the React or Vue layout hands it to the toaster. This is the Inertia counterpart of the Livewire storefront's `SendsToasts`, and the toasts look the same.

## Queuing a toast

`ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts` has one method per color, each taking a title, an optional description and optional extras:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;

public function store(): RedirectResponse
{
	// ... the write ...

	Toasts::success( __( 'Address saved' ) );

	return back();
}
```

| Method | Color |
|---|---|
| `Toasts::success( string $title, ?string $description = null, array $options = [] )` | `success` |
| `Toasts::warning( string $title, ?string $description = null, array $options = [] )` | `warning` |
| `Toasts::error( string $title, ?string $description = null, array $options = [] )` | `error` |
| `Toasts::push( string $color, string $title, ?string $description = null, array $options = [] )` | Any of `success`, `warning`, `error` or `info`; anything else becomes `info` |

There is no `info()` shortcut; use `push( 'info', … )`. Translate the title and description with `__()` before passing them: the toaster shows them as they are, as text, never as markup.

```php
Toasts::warning( __( 'Slow down' ), __( 'Too many attempts. Try again in a moment.' ) );
Toasts::push( 'info', __( 'Prices are now shown in euros.' ) );
```

The storefront's own controllers answer a write with a redirect back, so Inertia follows it with a `GET` and the page shows the toast. Do the same in your own storefront routes.

## Toast options

`$options` takes the design's extras. Each is checked by `ToastPayload::make()`, and a value that doesn't pass is dropped:

| Option | What it does |
|---|---|
| `variant` | `inverse` for the dark toast the design uses for a removal with "Undo". Anything else is the default toast. |
| `id` | A toast id (letters, digits, `-`, `_`, `:` and `.`). A toast sent with the id of one still showing replaces it, so only the latest of a kind stays. |
| `icon` | An icon name (letters, digits and hyphens) in place of the color's status icon. |
| `action` | One button. See [Actions](#actions). A toast with an action stays until the shopper dismisses it. |

```php
Toasts::success( __( 'Saved for later' ), null, [
	'id'   => 'saved-for-later',
	'icon' => 'bookmark',
] );
```

## Actions

An action is `[ 'label' => …, 'url' => … ]`. Without a `method`, the button opens the URL, which must be an `http(s)` URL or a root-relative path:

```php
Toasts::success( __( 'Added to your wishlist' ), null, [
	'action' => [ 'label' => __( 'View wishlist' ), 'url' => '/wishlist' ],
] );
```

With `'method' => 'post'`, the button sends an Inertia `POST` visit to the URL instead, for an action that changes something. A post action must stay on this site, so its URL must be root-relative. This is how the cart's "Undo" works:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartFeedback;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

Toasts::success( __( ':name was removed from your cart.', [ 'name' => $name ] ), null, [
	'id'      => CartFeedback::REMOVED_TOAST_ID,
	'variant' => 'inverse',
	'icon'    => 'trash',
	'action'  => [
		'label'  => __( 'Undo' ),
		'url'    => StorefrontRoutes::url( 'cart.undo', [], false ),
		'method' => 'post',
	],
] );
```

A Livewire toast's action could also call a method on the component that sent it. An Inertia page has no such component, so only URL actions exist. An action that changes data must be a `post` action: a `GET` must never change anything.

## How toasts reach the page

- Toasts are flashed to the session under `Toasts::SESSION_KEY` (`ecommerce-storefront-inertia.toasts`), in the order they were queued. Several toasts in one request all show.
- When the next storefront response builds `ecommerceStorefront`, `Toasts::pull()` removes them from the session and puts them in `toasts`. Each toast is shown once, on one page.
- A toast queued during a request that renders a page directly, without a redirect, shows on that same page.
- Without a session (a console command, a queued job), queuing does nothing.

Malformed session entries (anything without a string `title` and a known `color`) are dropped when the toasts are pulled.

Each toast in the prop is a `StorefrontToast`: `title`, `description` (`string | null`) and `color`, plus `variant`, `id`, `icon` and `action` when they were set.

### Toasts in JSON answers

A few routes answer JSON instead of redirecting: the cart's shipping quote (`cart.shipping-rates`) and the checkout's payment check (`checkout.payment.payable`). When one is throttled, it answers `429` and puts the toasts it queued in a `toasts` key of the JSON body, since no page follows to pull them. The React and Vue pages show those toasts themselves; do the same if you call these routes from your own code.

## Toasts and validation errors

Validation errors don't need a toast. The storefront's writes go through form requests, so a failed one puts the messages in the page's `errors` prop, where the form shows them beside each field and in its error summary. Turn your own domain errors into field errors the same way:

```php
use Illuminate\Validation\ValidationException;

throw ValidationException::withMessages( [
	'coupon' => __( 'This coupon has expired.' ),
] );
```

Keep toasts for the outcome of an action that worked, partly worked or was refused as a whole.

## Toasts the storefront queues for you

Some toasts come from the storefront's own helpers, and show on your routes too when they use them:

| When | Toast |
|---|---|
| A write goes over one of the engine's storefront rate limits (such as `ecommerce.cart.mutate`), through `StorefrontRateLimits::attempt()` | A warning, "Slow down", with "Too many attempts. Try again in :seconds seconds." |
| `ActionGuard::run()` gets an invalid or expired action token | A warning, "This page has expired.", with "Reload the page and try again." |
| `ActionGuard::run()` gets a repeat while the first submit is still running | A warning, "Still working on it.", with "Your earlier request is still being processed. Wait a moment before trying again." |
| A download link's signature has expired or was changed | A warning on the downloads page, "This download link has expired", with "Try again from your downloads." |

Action tokens, which keep an order from being placed twice, are described in [Advanced](../advanced.md).

## Partial reloads

The toasts are pulled only when a response includes `ecommerceStorefront`. A partial reload whose `only` list leaves it out doesn't read them, and the flash expires at the end of that request, so the toast is lost. Inertia carries a visit's `only` list over to the redirect that follows a write, so when you post with `only`, include `ecommerceStorefront`:

```ts
import { router } from '@inertiajs/react';

router.patch(url, data, { only: ['ecommerceStorefront', 'ecommerceStorefrontCart'] });
```

Use `@inertiajs/vue3` for Vue.

## Changing toasts in the browser

The layout passes each toast through the `HOOKS.toast` client filter (`ap.ecommerceStorefront.toast`) before showing it. Return the toast, a changed copy, or `null` to drop it:

```ts
import { addFilter } from '@artisanpack-ui/hooks-js';
import { HOOKS, type StorefrontToast } from '@artisanpack-ui/ecommerce-storefront-core';

addFilter(HOOKS.toast, (toast: StorefrontToast): StorefrontToast | null => {
  if ('success' === toast.color && undefined === toast.action && null === toast.description) {
    return null;
  }

  return toast;
});
```

The filter and the other client hooks are covered in [Extending](../extending.md).
