---
title: React
menu_order: 20
meta_description: Install the React pages for the Inertia ecommerce storefront, add the Vite plugin and entry, and build.
---

# React

These steps set the storefront up with `@artisanpack-ui/ecommerce-storefront-react`. `php artisan ecommerce-storefront-inertia:install --stack=react` prints the same packages and lines.

## 1. Run the install command

```bash
php artisan ecommerce-storefront-inertia:install --stack=react
```

It publishes the config with `inertia.stack` set to `react` and `inertia.entry` set to `resources/js/ecommerce-storefront.tsx`, and publishes the root view.

> **Note:** When the config is already published, the command writes `'stack'` and `'entry'` only while both still hold the package's defaults, and always together. A config that names Vue, or that you've customized, is left alone, and the command warns about each of `inertia.stack` and `inertia.entry` that doesn't match React. Then `inertia.stack` must be `react` and `inertia.entry` must point at your React entry (`resources/js/ecommerce-storefront.tsx` by default), or the root view keeps loading the Vue entry. Fix them by hand. Running the command again with `--force` also fixes them, but it replaces the config file and every published view, including a root view you've customized, so back those up first. See [Artisan Commands](../reference/commands.md).

## 2. Install the npm packages

```bash
npm install @artisanpack-ui/ecommerce-storefront-react @artisanpack-ui/ecommerce-storefront-core @inertiajs/react react react-dom
npm install --save-dev @vitejs/plugin-react
```

| Package | Used for |
| --- | --- |
| `@artisanpack-ui/ecommerce-storefront-react` | The storefront pages and `resolveEcommerceStorefrontPage()` |
| `@artisanpack-ui/ecommerce-storefront-core` | The storefront stylesheet, translations, money and SEO helpers, hook names and prop types |
| `@inertiajs/react` | The Inertia client |
| `react`, `react-dom` | React |
| `@vitejs/plugin-react` | Compiles JSX and enables React Refresh in development |

Skip any you already have. Keep `@inertiajs/react` on the same major version as `inertiajs/inertia-laravel`.

## 3. Create the entry file

Create `resources/js/ecommerce-storefront.tsx`:

```tsx
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
import { loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { createInertiaApp } from '@inertiajs/react';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';
import { createRoot } from 'react-dom/client';

loadTranslations();

createInertiaApp({
  resolve: (name) => resolveEcommerceStorefrontPage(name),
  setup({ el, App, props }) {
    createRoot(el).render(<App {...props} />);
  },
});
```

The entry imports the storefront stylesheet once, reads the translations the root view embedded, and hands every page name to the storefront's resolver. The pages set their own layout (the header, footer, cart drawer and toaster), so the entry needs nothing else. See [Pages](../frontend/pages.md) for how the resolver finds a page.

Vite compiles `.tsx` without a TypeScript setup of your own. If you'd rather use `.jsx`, name the file `resources/js/ecommerce-storefront.jsx` and set `inertia.entry` to match.

With [server-side rendering](server-side-rendering.md), the entry hydrates the server's markup with `hydrateRoot()` instead of `createRoot()`. `install --stack=react --ssr` prints that version.

## 4. Add the plugin and the entry to Vite

In `vite.config.js`, add the React plugin and list the entry in the `input` of the `laravel()` plugin:

```js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [
    laravel({
      input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/ecommerce-storefront.tsx'],
      refresh: true,
    }),
    react(),
  ],
});
```

Keep your app's own entries in `input`. The path you add must match `inertia.entry`, because the root view loads that entry with `@vite`.

## 5. Build

```bash
npm run build
```

Or run `npm run dev` while you work. The root view adds `@viteReactRefresh` when `inertia.stack` is `react`, so React Refresh works with the dev server.

Then open `/shop`.

## Loading your own stylesheet too

The root view loads only `inertia.entry`. To add another entry, such as your app's stylesheet, use the `ap.ecommerceStorefrontInertia.layout.viteEntries` filter. See [Root View](../frontend/root-view.md#adding-entries).

## Booting from your own entry

To serve the storefront from your app's existing Inertia entry and root view instead of a separate one, see [Your Own Inertia Entry](own-inertia-entry.md).
