---
title: Installation
menu_order: 20
meta_description: Install the Inertia ecommerce storefront for React or Vue, configure it, and run it beside the Livewire storefront.
---

# Installation

## Requirements

- PHP 8.3+ with the `intl` extension
- Laravel 12 or 13
- `artisanpack-ui/ecommerce` 1.1+, installed and migrated
- `inertiajs/inertia-laravel` 2.x or 3.x (installed with the package)
- Node 20+ and Vite

## Installing the package

```bash
composer require artisanpack-ui/ecommerce-storefront-inertia
```

The service provider is discovered automatically and registers the storefront with the engine's satellite registry.

## Running the install command

```bash
php artisan ecommerce-storefront-inertia:install --stack=react
```

| Option | What it does |
|---|---|
| `--stack=react\|vue` | The front end the storefront pages use. Asked for when omitted; `react` when not interactive. |
| `--force` | Overwrites a previously published config file and root view. |

The command:

1. Publishes the config to `config/artisanpack/ecommerce-storefront-inertia.php` and sets `inertia.stack` and `inertia.entry` for the stack.
2. Publishes the root view to `resources/views/vendor/ecommerce-storefront-inertia/app.blade.php`.
3. Prints the npm packages, the Vite entry file and the resolver lines.
4. Warns when your app has no sign-in or registration route, and when no payment gateway is registered and configured.

## Setting up the front end

### React

```bash
npm install @artisanpack-ui/ecommerce-storefront-react @artisanpack-ui/ecommerce-storefront-core @inertiajs/react react react-dom
npm install --save-dev @vitejs/plugin-react
```

```tsx
// resources/js/ecommerce-storefront.tsx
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

### Vue

```bash
npm install @artisanpack-ui/ecommerce-storefront-vue @artisanpack-ui/ecommerce-storefront-core @inertiajs/vue3 vue
npm install --save-dev @vitejs/plugin-vue
```

```ts
// resources/js/ecommerce-storefront.ts
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
import { loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-vue';
import { createApp, h } from 'vue';

loadTranslations();

createInertiaApp({
    resolve: (name) => resolveEcommerceStorefrontPage(name),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
});
```

### Adding the entry to Vite

```js
// vite.config.js
laravel({
    input: [ 'resources/css/app.css', 'resources/js/app.js', 'resources/js/ecommerce-storefront.tsx' ],
    refresh: true,
}),
```

### Booting the storefront from your own Inertia entry

By default the storefront renders into its own root view with its own entry, so your app's Inertia setup is untouched. To serve the storefront from your app's entry instead, point `inertia.root_view` at your root view and resolve the storefront pages there. Your root view then needs the translations element described in [Front End](frontend.md#the-root-view).

```ts
import { isEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-core';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';

createInertiaApp({
    resolve: (name) => isEcommerceStorefrontPage(name) ? resolveEcommerceStorefrontPage(name) : resolveAppPage(name),
    // ...
});
```

## Configuration

Publish the config on its own with:

```bash
php artisan vendor:publish --tag=ecommerce-storefront-inertia-config
```

The keys match the Livewire storefront's, except that `storefront.layout` (a Blade layout) is replaced by the `inertia` block, and the storefront and account groups each take a `route_name_prefix`. Every key is listed in the [Reference](reference.md#configuration).

## Sign-in and registration

The host owns sign-in, registration, sign-out and the profile and password pages. The storefront links to the route names in `auth.*` (`login`, `register`, `logout`, `settings.profile`, `settings.password`); a missing route hides its link. The customer account pages need an authenticated user (`account.middleware`).

## Running beside the Livewire storefront

Both storefronts use the route names `artisanpack.ecommerce.storefront.*` and `artisanpack.ecommerce.account.*` and the paths `/shop` and `/account`. To run them in one app (while migrating, or to compare them), give this one its own paths and route-name prefixes:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'storefront' => [
    'route_prefix'      => 'shop-inertia',
    'route_name_prefix' => 'artisanpack.ecommerce.storefront-inertia.',
    // ...
],

'account' => [
    'route_prefix'      => 'account-inertia',
    'route_name_prefix' => 'artisanpack.ecommerce.account-inertia.',
    // ...
],
```

## Publishing the views and translations

```bash
php artisan vendor:publish --tag=ecommerce-storefront-inertia-views
php artisan vendor:publish --tag=ecommerce-storefront-inertia-lang
```

Translations publish to `lang/vendor/ecommerce-storefront`, the folder the Livewire storefront uses, so one set of overrides serves both.
