---
title: Client Hooks
menu_order: 90
meta_description: The Inertia storefront's JavaScript hooks, the client registries handed to HOOKS.register, and the pageProps and toast filters, with React and Vue examples.
---

# Client Hooks

The React and Vue storefronts fire hooks with `@artisanpack-ui/hooks-js`, so satellites and hosts extend them from JavaScript the way the `ap.ecommerceStorefrontInertia.*` filters extend the server. Use them to register the components that draw your forms, sections, buttons and steps, and to adjust page props and toasts before they show.

## Hook names

The names are in `HOOKS`, exported by `@artisanpack-ui/ecommerce-storefront-core`. Every client hook starts with `CLIENT_HOOK_PREFIX`, `ap.ecommerceStorefront.`. The server's hooks start with `ap.ecommerceStorefrontInertia.` instead, so the two never collide.

| Constant | Hook | Kind | Arguments | Returns |
| --- | --- | --- | --- | --- |
| `HOOKS.register` | `ap.ecommerceStorefront.register` | Action | `registries: EcommerceStorefrontRegistries<TComponent>` | Nothing |
| `HOOKS.pageProps` | `ap.ecommerceStorefront.pageProps` | Filter | `props`, `pageName: string` | The props |
| `HOOKS.toast` | `ap.ecommerceStorefront.toast` | Filter | `toast: StorefrontToast` | The toast, or `null` to drop it |

`EcommerceStorefrontHookName` is the type of any value in `HOOKS`.

**Since:** 1.0.0

### `HOOKS.register`

Fired once, before the first storefront page renders, with the client registries. Register every component here.

### `HOOKS.pageProps`

Applied to every storefront page's props before the page renders, with the page name (`EcommerceStorefront/Product/Show`). Return the props, changed or not. Return a new object rather than changing the one you're given.

### `HOOKS.toast`

Applied to each toast (`StorefrontToast`: `title`, `description`, `color`, and the optional `variant`, `id`, `icon` and `action`) before it's shown. Return the toast, a changed copy, or `null` to drop it. See [Toasts](../frontend/toasts.md).

## Where to register

`@artisanpack-ui/hooks-js` keeps one set of hooks per page, shared by every copy of the package, so a callback you add from any module reaches the storefront. It only has to be added before the storefront fires the hook. Put your callbacks in a module and import it at the top of the storefront's Vite entry, before `createInertiaApp()` runs:

```tsx
// resources/js/ecommerce-storefront.tsx
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
import './ecommerce-storefront-extensions';
import { createInertiaApp } from '@inertiajs/react';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';
import { createRoot } from 'react-dom/client';

createInertiaApp({
  resolve: (name) => resolveEcommerceStorefrontPage(name),
  setup({ el, App, props }) {
    createRoot(el).render(<App {...props} />);
  },
});
```

A satellite ships its registration module and tells the host to import it the same way. If the host boots the storefront from its own entry, or renders it on the server, import the module in every entry that renders storefront pages (the SSR entry too). See [Installation](../installation.md). Install `@artisanpack-ui/hooks-js` if your package doesn't have it yet:

```bash
npm install @artisanpack-ui/hooks-js
```

## The client registries

`HOOKS.register` hands you an `EcommerceStorefrontRegistries<TComponent>`, where `TComponent` is your stack's component type. Each registry maps the key the server names to the component that draws it:

| Registry | Draws | The server names the key in | Built-in keys |
| --- | --- | --- | --- |
| `productForms` | Product page purchase forms, by product type | `ProductFormRegistry` (see [Product forms](product-forms.md)) | `simple`, `variable`, `grouped`, `bundled`, `digital`, `options` |
| `paymentDrivers` | Checkout payment UIs, by the gateway's `driver` | `PaymentDriverRegistry` (see [Payment drivers](../checkout/payment-drivers.md)) | `redirect`, `stripe-payment-element` |
| `headerActions` | The header's action slots | The `header.actions` filter (see [Navigation](navigation.md#header-actions)) | `currency`, `account`, `cart` |
| `productCardActions` | Buttons on a product card's image | The card's `actions` (see [Catalog and product cards](catalog.md#card-actions)) | None |
| `addToCartActions` | Buttons beside "Add to cart" | The `product.addToCartActions` filter (see [Product page](product-page.md)) | None |
| `productSections` | Product page sections and the sold-out notice | The `product.sections` and `product.soldOut` filters (see [Product page](product-page.md)) | `reviews`, `related-products`, `sold-out`; React also registers `recently-viewed` |
| `cartSections` | Sections below the cart | The `cart.sections` filter (see [Cart sections](cart-sections.md)) | `related-products` |
| `checkoutSteps` | Checkout steps a satellite adds | The `checkout.steps` filter (see [Checkout steps](checkout-steps.md)) | None |

The React and Vue storefronts draw the built-in keys themselves. To replace one of those drawings, register your component under its key; to remove the entry from the page, remove it on the server, so its props aren't built at all.

The server decides whether an entry applies to the page and sends its props. The client registry only says which component draws a key. A key the server sends with no registered component draws nothing, and a component registered for a key the server never sends never shows.

### Registry methods

Every registry is a `ClientRegistry<TComponent>`:

| Method | Returns | What it does |
| --- | --- | --- |
| `register( key, component, options? )` | `void` | Adds an entry, or replaces the one with the same key. `options.position` sets the sort order (default 100; built-in entries use 10, 20, 30, …). |
| `unregister( key )` | `void` | Removes an entry |
| `has( key )` | `boolean` | Whether an entry is registered |
| `get( key )` | `RegistryEntry \| undefined` | One entry: `{ key, component, position }` |
| `all()` | `RegistryEntry[]` | Every entry, by position then key, as the PHP registries sort |

`register()` throws a `RegistryError` for an empty key or a missing component.

Where an entry sits on the page comes from the server: sections by their `position`, header actions and steps in the order the filter returns them. The client `position` only orders `all()`.

### Creating registries

`createRegistries()` returns a fresh, empty `EcommerceStorefrontRegistries`, built from `createClientRegistry()`. The React and Vue storefronts use them to build the set they hand to `HOOKS.register`. You only need them in tests of your registration module.

## React example

```tsx
// resources/js/ecommerce-storefront-extensions.tsx
import type { ComponentType } from 'react';
import { addAction, addFilter } from '@artisanpack-ui/hooks-js';
import { HOOKS, __ } from '@artisanpack-ui/ecommerce-storefront-core';
import type { EcommerceStorefrontRegistries, StorefrontToast } from '@artisanpack-ui/ecommerce-storefront-core';
import { SubscriptionForm } from './subscriptions/SubscriptionForm';
import { WishlistButton } from './wishlist/WishlistButton';
import { WishlistHeart } from './wishlist/WishlistHeart';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<ComponentType<any>>) => {
  registries.productForms.register('subscription', SubscriptionForm);
  registries.headerActions.register('wishlist', WishlistButton);
  registries.productCardActions.register('wishlist-heart', WishlistHeart);
});

addFilter(HOOKS.toast, (toast: StorefrontToast): StorefrontToast | null => {
  if ('success' !== toast.color || null !== toast.description) {
    return toast;
  }

  return { ...toast, description: __('Orders ship within two business days.') };
});
```

## Vue example

```ts
// resources/js/ecommerce-storefront-extensions.ts
import type { Component } from 'vue';
import { addAction, addFilter } from '@artisanpack-ui/hooks-js';
import { HOOKS } from '@artisanpack-ui/ecommerce-storefront-core';
import type { EcommerceStorefrontRegistries, ProductShowProps } from '@artisanpack-ui/ecommerce-storefront-core';
import AgeCheck from './age-check/AgeCheck.vue';
import GiftMessage from './gifts/GiftMessage.vue';
import SizeGuide from './size-guide/SizeGuide.vue';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<Component>) => {
  registries.productSections.register('size-guide', SizeGuide);
  registries.cartSections.register('gift-message', GiftMessage);
  registries.checkoutSteps.register('age-check', AgeCheck);
});

addFilter(HOOKS.pageProps, (props: Record<string, unknown>, pageName: string) => {
  if ('EcommerceStorefront/Product/Show' !== pageName) {
    return props;
  }

  const { highlights } = props as unknown as ProductShowProps;

  return {
    ...props,
    highlights: highlights.slice(0, 2),
  };
});
```

## Rules for client hooks

- **Never decide on the client what a shopper may see or do.** A filter can hide something, but the browser already has whatever the server sent. Decide on the server, and check every request on the server.
- **Keep filters fast and pure.** `HOOKS.pageProps` runs for every page, and both filters run before something renders. Under SSR they run on the server too, so don't touch `window` or `document` in them.
- **Translate with `-core`.** Use `__()` and `trans_choice()` from `@artisanpack-ui/ecommerce-storefront-core`, so your strings follow the storefront's locale.
- **Pass a priority when order matters.** `addAction()` and `addFilter()` take a priority as their third argument; lower runs first, and the default is 10. See the [hooks-js docs](https://docs.artisanpackui.dev/hooks-js/home).
