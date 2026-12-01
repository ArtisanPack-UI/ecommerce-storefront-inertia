---
title: Front End
menu_order: 40
meta_description: Stack-neutral page names, the page-resolver convention, the root view and the shared props of the Inertia ecommerce storefront.
---

# Front End

The Composer package renders Inertia pages by name, and the React and Vue packages draw them. This page describes the contract between them: what a page is called, how a front end finds it, and what every page receives.

## Page names

Every storefront page name is `EcommerceStorefront/` followed by the page's path. The path mirrors the ecommerce-storefront-livewire component the page ports:

| Livewire component | Inertia page |
|---|---|
| `Livewire\Catalog\Index` | `EcommerceStorefront/Catalog/Index` |
| `Livewire\Catalog\CategoryShow` | `EcommerceStorefront/Catalog/CategoryShow` |
| `Livewire\Product\Show` | `EcommerceStorefront/Product/Show` |
| `Livewire\Cart\Index` | `EcommerceStorefront/Cart/Index` |
| `Livewire\Account\Orders` | `EcommerceStorefront/Account/Orders` |

The names carry no stack and no file extension, so one controller serves both front ends. In PHP they are constants on `ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages`; in TypeScript, `isEcommerceStorefrontPage()` tells them apart from the host's pages.

## The resolver convention

`@artisanpack-ui/ecommerce-storefront-react` and `@artisanpack-ui/ecommerce-storefront-vue` each export `resolveEcommerceStorefrontPage(name)`, built with `createPageResolver()` from `-core`:

```ts
import { createPageResolver } from '@artisanpack-ui/ecommerce-storefront-core';

export const resolveEcommerceStorefrontPage = createPageResolver(
    import.meta.glob('./pages/**/*.tsx'),
    { base: './pages/' },
);
```

The rules every front-end package follows:

- **A page file sits at its name's path.** `EcommerceStorefront/Product/Show` is `pages/Product/Show.tsx` (React) or `pages/Product/Show.vue` (Vue). The resolver strips the `base` folder and the file extension from each key; keys may include or leave out the `EcommerceStorefront/` prefix.
- **Each page module default-exports its component.** The resolver unwraps `default`.
- **An unknown name rejects with `EcommerceStorefrontPageNotFoundError`**, which carries the name, instead of rendering nothing.
- **Pages set their own layout** (the storefront header, footer and toaster), so a host's resolver needs no storefront-specific layout code.

A host that serves the storefront from its own entry combines the two resolvers:

```ts
resolve: (name) => isEcommerceStorefrontPage(name) ? resolveEcommerceStorefrontPage(name) : resolveAppPage(name),
```

## The root view

Storefront pages render into `ecommerce-storefront-inertia::app` (the `inertia.root_view` config key). It:

- sets `lang` on `<html>` from the app locale, and `dir="rtl"` for the languages in `storefront.rtl_locales`;
- loads the Vite entries: `inertia.entry`, passed through the `ap.ecommerceStorefrontInertia.layout.viteEntries` filter, with React Refresh when `inertia.stack` is `react`;
- embeds the locale's translations as JSON in `<script type="application/json" id="ecommerce-storefront-translations">`;
- gives `<body>` the `ec-storefront` class the stylesheet hangs off.

The translations are sent once, with the first page. Inertia visits between storefront pages don't resend them. A root view of your own needs the same element:

```blade
<script type="application/json" id="ecommerce-storefront-translations">{!! \ArtisanPackUI\EcommerceStorefrontInertia\Support\Translations::json() !!}</script>
```

The storefront's routes run their own Inertia middleware after your `web` group, so the storefront's root view wins and your app's shared props are kept.

## Styles

`@artisanpack-ui/ecommerce-storefront-core/storefront.css` holds the `ec-*` styles from ecommerce-storefront-livewire, unchanged: design-system tokens (`--apui-*`) only, logical properties throughout, inside `@layer apui.components`. Import it once, in the entry, after the design system's stylesheet.

## Translations

The storefront's strings are English keys, shared with the Livewire storefront. Call `loadTranslations()` once in the entry (the React and Vue packages do it for you), then use `__()` and `trans_choice()` from `-core`:

```ts
import { __, trans_choice } from '@artisanpack-ui/ecommerce-storefront-core';

__('Add to cart');
__('Order #:number', { number: 1001 });
trans_choice(':count item|:count items', count);
```

Replacements and plural rules follow Laravel's, so a string reads the same in PHP and JavaScript.

## Shared props

Every storefront page receives `ecommerceStorefront` (typed as `EcommerceStorefrontSharedProps`) besides its own props:

| Prop | Type | What it is |
|---|---|---|
| `locale` | `string` | The app locale, such as `pt_BR` |
| `direction` | `'ltr' \| 'rtl'` | The locale's text direction (`storefront.rtl_locales`) |
| `routes.storefront.namePrefix` | `string` | The storefront route-name prefix, such as `artisanpack.ecommerce.storefront.` |
| `routes.storefront.base` | `string \| null` | The catalog URL |
| `routes.account.namePrefix` | `string` | The account route-name prefix, such as `artisanpack.ecommerce.account.` |
| `routes.account.base` | `string \| null` | The account dashboard URL, or null when the account routes aren't registered |
| `toasts` | `StorefrontToast[]` | Toasts queued by the previous request, shown once |

Feature areas add their own keys as they are ported; the `ap.ecommerceStorefrontInertia.sharedProps` filter adds more. Type a page's props with `StorefrontPageProps<TProps>`.

## Extending the storefront from JavaScript

The React and Vue storefronts fire hooks with `@artisanpack-ui/hooks-js`. The names are in `HOOKS`:

```ts
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS } from '@artisanpack-ui/ecommerce-storefront-core';

addAction(HOOKS.register, (registries) => {
    registries.productForms.register('engraved', EngravedForm);
    registries.paymentDrivers.register('paypal-buttons', PayPalButtons);
});
```

`HOOKS.register` hands over the client registries: `productForms` (keyed by product type, like the PHP `ProductFormRegistry`) and `paymentDrivers` (keyed by the `driver` a gateway's client config names, like the PHP `PaymentDriverRegistry`). Register a component under the same key your package uses on the server; the server's props say which key applies to the page. The full list is in the [Reference](reference.md#client-hooks).
