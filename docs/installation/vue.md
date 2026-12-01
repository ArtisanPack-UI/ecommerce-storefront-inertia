---
title: Vue
menu_order: 30
meta_description: Install the Vue pages for the Inertia ecommerce storefront, add the Vite plugin and entry, and build.
---

# Vue

These steps set the storefront up with `@artisanpack-ui/ecommerce-storefront-vue`. `php artisan ecommerce-storefront-inertia:install --stack=vue` prints the same packages and lines.

## 1. Run the install command

```bash
php artisan ecommerce-storefront-inertia:install --stack=vue
```

It publishes the config with `inertia.stack` set to `vue` and `inertia.entry` set to `resources/js/ecommerce-storefront.ts`, and publishes the root view.

> **Note:** When the config is already published, the command writes `'stack'` and `'entry'` only while both still hold the package's defaults, and always together, so it never leaves them naming different stacks. If you've customized either one, it changes neither and warns about each of `inertia.stack` and `inertia.entry` that doesn't match Vue. Then `inertia.stack` must be `vue` and `inertia.entry` must point at your Vue entry (`resources/js/ecommerce-storefront.ts` by default), or the root view loads the wrong entry or React's refresh setup. Fix them by hand. Running the command again with `--force` also fixes them, but it replaces the config file and every published view, including a root view you've customized, so back those up first. Editing the config by hand overwrites nothing. See [Artisan Commands](../reference/commands.md).

## 2. Install the npm packages

```bash
npm install @artisanpack-ui/ecommerce-storefront-vue @artisanpack-ui/ecommerce-storefront-core @inertiajs/vue3 vue
npm install --save-dev @vitejs/plugin-vue
```

| Package | Used for |
| --- | --- |
| `@artisanpack-ui/ecommerce-storefront-vue` | The storefront pages and `resolveEcommerceStorefrontPage()` |
| `@artisanpack-ui/ecommerce-storefront-core` | The storefront stylesheet, translations, money and SEO helpers, hook names and prop types |
| `@inertiajs/vue3` | The Inertia client |
| `vue` | Vue 3 |
| `@vitejs/plugin-vue` | Compiles single-file components |

Skip any you already have. Keep `@inertiajs/vue3` on the same major version as `inertiajs/inertia-laravel`.

## 3. Create the entry file

Create `resources/js/ecommerce-storefront.ts`:

```ts
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
import { loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-vue';
import { createApp, h } from 'vue';

loadTranslations();

createInertiaApp({
  resolve: (name) => resolveEcommerceStorefrontPage(name),
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el);
  },
});
```

The entry imports the storefront stylesheet once, reads the translations the root view embedded, and hands every page name to the storefront's resolver. The pages set their own layout (the header, footer, cart drawer and toaster), so the entry needs nothing else. See [Pages](../frontend/pages.md) for how the resolver finds a page.

Vite compiles `.ts` without a TypeScript setup of your own. If you'd rather use `.js`, name the file `resources/js/ecommerce-storefront.js` and set `inertia.entry` to match.

With [server-side rendering](server-side-rendering.md), the entry mounts with `createSSRApp()` instead of `createApp()`, so Vue hydrates the server's markup. `install --stack=vue --ssr` prints that version.

## 4. Add the plugin and the entry to Vite

In `vite.config.js`, add the Vue plugin and list the entry in the `input` of the `laravel()` plugin:

```js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
  plugins: [
    laravel({
      input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/ecommerce-storefront.ts'],
      refresh: true,
    }),
    vue(),
  ],
});
```

Keep your app's own entries in `input`. The path you add must match `inertia.entry`, because the root view loads that entry with `@vite`.

## 5. Build

```bash
npm run build
```

Or run `npm run dev` while you work.

Then open `/shop`.

## Loading your own stylesheet too

The root view loads only `inertia.entry`. To add another entry, such as your app's stylesheet, use the `ap.ecommerceStorefrontInertia.layout.viteEntries` filter. See [Root View](../frontend/root-view.md#adding-entries).

## Booting from your own entry

To serve the storefront from your app's existing Inertia entry and root view instead of a separate one, see [Your Own Inertia Entry](own-inertia-entry.md).
