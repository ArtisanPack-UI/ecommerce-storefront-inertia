---
title: Server-Side Rendering
menu_order: 60
meta_description: Render the Inertia storefront pages on the server with Inertia's SSR server, load translations per page, and opt the storefront out.
---

# Server-Side Rendering

Server-side rendering (SSR) is optional. With it, Inertia's SSR server renders a storefront page to HTML before it reaches the browser, and the React or Vue page then hydrates that markup. Shoppers see the page before the JavaScript has loaded.

You don't need SSR for search engines. Without it, the root view still prints the page's title, description, canonical URL, robots directive, Open Graph tags and JSON-LD on every full page load, so crawlers read them without running JavaScript. See [SEO](../seo.md).

## 1. Print the setup

Run the install command with `--ssr`:

```bash
php artisan ecommerce-storefront-inertia:install --stack=react --ssr
```

Besides the usual steps, it prints a client entry that hydrates the server's markup, the SSR entry, the Vite `ssr` option, the build commands, the SSR server command and the `.env` switch. Without `--ssr`, the command ends with a reminder that the flag exists. See [Artisan Commands](../reference/commands.md).

## 2. Hydrate in the client entry

The client entry (`inertia.entry`) hydrates the markup the server rendered instead of rendering from scratch.

For React, `resources/js/ecommerce-storefront.tsx` uses `hydrateRoot()`:

```tsx
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
import { loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { createInertiaApp } from '@inertiajs/react';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';
import { hydrateRoot } from 'react-dom/client';

loadTranslations();

createInertiaApp({
  resolve: (name) => resolveEcommerceStorefrontPage(name),
  setup({ el, App, props }) {
    hydrateRoot(el, <App {...props} />);
  },
});
```

For Vue, `resources/js/ecommerce-storefront.ts` uses `createSSRApp()`:

```ts
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
import { loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-vue';
import { createSSRApp, h } from 'vue';

loadTranslations();

createInertiaApp({
  resolve: (name) => resolveEcommerceStorefrontPage(name),
  setup({ el, App, props, plugin }) {
    createSSRApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el);
  },
});
```

## 3. Create the SSR entry

The SSR server runs a second entry. For React, create `resources/js/ecommerce-storefront-ssr.tsx`:

```tsx
import { loadPageTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { createInertiaApp } from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';
import ReactDOMServer from 'react-dom/server';

createServer((page) =>
  createInertiaApp({
    page,
    render: (app) => {
      loadPageTranslations(page);

      return ReactDOMServer.renderToString(app);
    },
    resolve: (name) => resolveEcommerceStorefrontPage(name),
    setup: ({ App, props }) => <App {...props} />,
  }),
);
```

For Vue, create `resources/js/ecommerce-storefront-ssr.ts`:

```ts
import { loadPageTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { createInertiaApp } from '@inertiajs/vue3';
import createServer from '@inertiajs/vue3/server';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-vue';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';

createServer((page) =>
  createInertiaApp({
    page,
    render: (app) => {
      loadPageTranslations(page);

      return renderToString(app);
    },
    resolve: (name) => resolveEcommerceStorefrontPage(name),
    setup({ App, props, plugin }) {
      return createSSRApp({ render: () => h(App, props) }).use(plugin);
    },
  }),
);
```

The SSR entry imports no stylesheet: the browser loads it from the client entry.

### Why the translations load in `render`

On the browser, `loadTranslations()` reads the translations element in the root view. The SSR server has no document, so it can't. Instead, a full page load that the SSR server may render carries the locale's translations in its props, as `ecommerceStorefront.translations`, and `loadPageTranslations(page)` reads them from there.

Call it inside `render`, right before `renderToString()`, not once at the top of the file and not in `setup`. One SSR server process renders many requests, in many locales, and `-core` keeps one set of translations per process. Inertia awaits between `setup` and `render`, so another request could load its own language in that gap. React's `renderToString()` is synchronous, so nothing can run between loading a page's translations and rendering it. A page that carries no translations clears the previous page's, so its strings fall back to English rather than another shopper's locale.

> **Warning:** Vue's `renderToString()` is asynchronous. With `-core` 1.0, an SSR process that renders Vue pages in more than one locale can show a page in another request's language if two renders overlap. Run one SSR process per locale, or keep SSR to one locale, until `-core` keeps translations per render.

## 4. Point Vite at the SSR entry

Add the `ssr` option to the `laravel()` plugin in `vite.config.js`:

```js
laravel({
  input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/ecommerce-storefront.tsx'],
  ssr: 'resources/js/ecommerce-storefront-ssr.tsx',
  refresh: true,
}),
```

Use the `.ts` file names for Vue.

## 5. Build and start the SSR server

Build both bundles, then start Inertia's SSR server:

```bash
npx vite build && npx vite build --ssr
php artisan inertia:start-ssr
```

Keep the SSR server running in production under a process monitor, as you would a queue worker.

## 6. Turn SSR on

SSR is switched on for the whole app by Inertia's own `inertia.ssr.enabled` config key. Set it in `.env`:

```env
INERTIA_SSR_ENABLED=true
```

If the SSR server is down, or its bundle hasn't been built, Inertia renders the page in the browser instead. The root view then prints the search-engine tags itself, so nothing is lost but the head start.

## Keeping the storefront client-rendered

The storefront follows `inertia.ssr.enabled` unless its own `inertia.ssr` key is `false`:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'inertia' => [
	'stack'     => 'react',
	'root_view' => 'ecommerce-storefront-inertia::app',
	'entry'     => 'resources/js/ecommerce-storefront.tsx',
	'ssr'       => false,
],
```

Use it when the rest of your app uses SSR but the storefront shouldn't. The storefront's Inertia middleware switches `inertia.ssr.enabled` off while a storefront page renders and puts it back afterwards, so your own pages keep SSR, and a long-running worker such as Octane doesn't carry the change over to the next request.

## When a page carries its translations

The `ecommerceStorefront.translations` prop is only added when all of these hold, so ordinary Inertia visits stay small:

- SSR is enabled for the storefront: `inertia.ssr.enabled` is on and the storefront's `inertia.ssr` isn't `false`;
- the request is a full page load, not an Inertia visit (no `X-Inertia` header);
- Inertia has something to render with: the SSR bundle is built, Vite runs hot, or `inertia.ssr.ensure_bundle_exists` is off.

`ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSsr` answers these questions, if your own code needs them:

| Method | Returns |
| --- | --- |
| `StorefrontSsr::optedOut()` | `true` when the storefront config sets `inertia.ssr` to `false` |
| `StorefrontSsr::enabled()` | `true` when `inertia.ssr.enabled` is on and the storefront hasn't opted out |
| `StorefrontSsr::mayRender( Request $request )` | `true` when a response to `$request` may be rendered on the server: `enabled()`, a full page load, and a bundle or hot Vite server to render with |

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSsr;

if ( StorefrontSsr::mayRender( $request ) ) {
	// This page load may be rendered by the SSR server.
}
```

See [PHP API](../reference/php-api.md).

## Using your own SSR entry

If your app already has an SSR entry, don't add a second one. Resolve the storefront pages in yours, as the client entry does in [Your Own Inertia Entry](own-inertia-entry.md), and call `loadPageTranslations(page)` in `render`, right before the page renders:

```tsx
import { isEcommerceStorefrontPage, loadPageTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';
import { createInertiaApp } from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import ReactDOMServer from 'react-dom/server';

createServer((page) =>
  createInertiaApp({
    page,
    render: (app) => {
      loadPageTranslations(page);

      return ReactDOMServer.renderToString(app);
    },
    resolve: (name) =>
      isEcommerceStorefrontPage(name) ? resolveEcommerceStorefrontPage(name) : resolveAppPage(name),
    setup: ({ App, props }) => <App {...props} />,
  }),
);
```

`resolveAppPage` stands for your app's own resolver. `loadPageTranslations()` is harmless on your own pages: they carry no storefront translations, so it only clears the storefront's.
