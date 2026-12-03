---
title: Your Own Inertia Entry
menu_order: 40
meta_description: Serve the Inertia ecommerce storefront from your app's own root view and Vite entry instead of the storefront's separate ones.
---

# Your Own Inertia Entry

By default the storefront renders into its own root view (`ecommerce-storefront-inertia::app`) and boots from its own Vite entry, so your app's Inertia setup is untouched. If your app already runs Inertia on the same stack, you can serve the storefront from your app's root view and entry instead: one bundle, and Inertia visits between your pages and the storefront without a full page load.

## How the two setups differ

| | Separate entry (default) | Your own entry |
| --- | --- | --- |
| Root view | `ecommerce-storefront-inertia::app` | Your root view, such as `app` |
| Vite entry | `inertia.entry`, loaded by the storefront's root view | Your app's entry |
| Resolver | `resolveEcommerceStorefrontPage()` alone | Your resolver, handing storefront pages to `resolveEcommerceStorefrontPage()` |
| `ap.ecommerceStorefrontInertia.layout.viteEntries` | Applies | Not used: your root view decides what it loads |
| Search-engine tags on the first page load | Printed by the root view | Printed only if your root view includes them (step 3) |
| Links from your Inertia pages to the storefront | Plain links (a full page load) | Inertia links work |

## 1. Install the pages package

Install the npm packages for your stack as in [React](react.md) or [Vue](vue.md), but skip the separate entry file and its `vite.config.js` input.

## 2. Point the storefront at your root view

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'inertia' => [
	'stack'     => 'react',
	'root_view' => 'app',
	'entry'     => 'resources/js/app.tsx',
	'ssr'       => true,
],
```

`root_view` is any Blade view name. The storefront's routes run their own Inertia middleware after your `web` group, so storefront pages render into this view and your app's shared props are kept alongside the storefront's `ecommerceStorefront` prop. With your own root view, `entry` is only read if your view reads it.

## 3. Add the storefront's pieces to your root view

Your root view needs these things the storefront's own root view provides:

- **The translations element.** The storefront reads its strings from it. It's sent with the first full page load only, and Inertia visits don't resend it, so include it on every page, not only storefront ones. Otherwise a shopper who lands on one of your pages and then follows an Inertia link into the storefront sees English strings.
- **`lang` and `dir` on `<html>`** from the app locale. The storefront's plural rules follow `lang`, and right-to-left locales need `dir="rtl"`.
- **`class="ec-storefront"` on `<body>`** for storefront pages. The storefront stylesheet gives the page its background, color, font and full-height layout through that class.
- **The `csrf-token` meta tag**, or your own CSRF setup, for the storefront's form posts.
- **The storefront's head tags** on storefront pages: the `<title>` and the search-engine tags, so crawlers read them without running JavaScript. Skip them when the SSR server rendered the page, which puts them in `@inertiaHead` instead. With `artisanpack-ui/seo` installed, add its `<x-seo:schema />` too.
- **`@viteReactRefresh`** before `@vite`, for React. It's what lets React Refresh work with the dev server.

```blade
{{-- resources/views/app.blade.php --}}
@php
	use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
	use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo;
	use ArtisanPackUI\EcommerceStorefrontInertia\Support\Translations;

	$isStorefrontPage = Pages::isStorefrontPage( $page['component'] );
@endphp
<!DOCTYPE html>
<html lang="{{ Translations::htmlLang() }}" dir="{{ Translations::direction() }}">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="csrf-token" content="{{ csrf_token() }}">
	<script type="application/json" id="ecommerce-storefront-translations">{!! Translations::json() !!}</script>
	@viteReactRefresh
	@vite( [ 'resources/js/app.tsx' ] )
	@inertiaHead
	@if ( $isStorefrontPage && empty( $__inertiaSsrResponse ) )
		<title inertia data-inertia>{{ app( StorefrontSeo::class )->documentTitle() }}</title>
		@include( 'ecommerce-storefront-inertia::partials.seo' )
	@endif
	@if ( $isStorefrontPage && StorefrontSeo::seoPackageInstalled() )
		<x-dynamic-component component="seo:schema" />
	@endif
</head>
<body @class( [ 'ec-storefront' => $isStorefrontPage ] )>
	@inertia
</body>
</html>
```

`Translations::json()` escapes its output for a `<script>` element, so `{!! !!}` is safe here. The element has `type="application/json"`, so it never runs and needs no CSP nonce. The head tags carry both `inertia` and `data-inertia` (Inertia 2 and 3), so the layout's `<Head>` replaces them on the first visit instead of adding a second set. What each part does is in [Root View](../frontend/root-view.md).

> **Note:** The `ec-storefront` body class only changes when the browser loads a page in full. After an Inertia visit from one of your pages into the storefront, the body keeps the class it had. The same goes the other way: after an Inertia visit from the storefront to one of your pages, the body keeps `ec-storefront`. If your own pages and the storefront need different page backgrounds, link between them with a plain `<a href>` in both directions.

## 4. Resolve the storefront pages in your entry

Hand names that start with `EcommerceStorefront/` to the storefront's resolver, and everything else to yours. Import the storefront stylesheet once, and call `loadTranslations()` before the first page renders so the storefront reads its strings.

### React

```tsx
// resources/js/app.tsx
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
import { isEcommerceStorefrontPage, loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

loadTranslations();

const resolveAppPage = (name: string) =>
  resolvePageComponent(`./Pages/${name}.tsx`, import.meta.glob('./Pages/**/*.tsx'));

createInertiaApp({
  resolve: (name) =>
    isEcommerceStorefrontPage(name) ? resolveEcommerceStorefrontPage(name) : resolveAppPage(name),
  setup({ el, App, props }) {
    createRoot(el).render(<App {...props} />);
  },
});
```

### Vue

```ts
// resources/js/app.ts
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
import { isEcommerceStorefrontPage, loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h, type DefineComponent } from 'vue';

loadTranslations();

const resolveAppPage = (name: string) =>
  resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob<DefineComponent>('./Pages/**/*.vue'));

createInertiaApp({
  resolve: (name) =>
    isEcommerceStorefrontPage(name) ? resolveEcommerceStorefrontPage(name) : resolveAppPage(name),
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el);
  },
});
```

These entries render on the client, for an app without SSR. If your app renders on the server (step 5), keep its client entry hydrating the server's markup: `hydrateRoot(el, <App {...props} />)` from `react-dom/client` in place of `createRoot(el).render(...)`, or `createSSRApp` in place of `createApp` in Vue. The resolver and props stay the same.

`resolveAppPage` stands for whatever your app resolves pages with today. Storefront pages set their own layout, so your resolver shouldn't wrap them in your app's layout.

The storefront's page names, and the resolver convention behind `resolveEcommerceStorefrontPage()`, are in [Pages](../frontend/pages.md).

## 5. Server-side rendering (optional)

If your app has its own SSR entry, resolve the storefront pages there the same way, and call `loadPageTranslations(page)` in its `render`, right before rendering. See [Server-Side Rendering](server-side-rendering.md#using-your-own-ssr-entry).

## 6. Build

```bash
npm run build
```

Your entry already sits in the `input` of the `laravel()` plugin, so `vite.config.js` needs only the React or Vue plugin.
