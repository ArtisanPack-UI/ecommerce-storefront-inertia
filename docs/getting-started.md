---
title: Getting Started
menu_order: 10
---

# Getting Started

This gets the storefront running in a Laravel app that already has the ecommerce engine installed and migrated.

## Install the packages

```bash
composer require artisanpack-ui/ecommerce-storefront-inertia
php artisan ecommerce-storefront-inertia:install --stack=react
```

The install command publishes `config/artisanpack/ecommerce-storefront-inertia.php` and the root view, then prints the npm packages, the Vite entry and the lines to add. For React:

```bash
npm install @artisanpack-ui/ecommerce-storefront-react @artisanpack-ui/ecommerce-storefront-core @inertiajs/react react react-dom
npm install --save-dev @vitejs/plugin-react
```

## Add the Vite entry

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

Add it to the `input` array of the `laravel()` plugin in `vite.config.js`, with `@vitejs/plugin-react` in `plugins`.

## Sign-in and payments

The storefront links to your app's sign-in and registration routes (`login` and `register` by default; see `auth.*` in the config) and takes payments through the engine's gateways. The install command warns when either is missing.

## Open the storefront

Run `npm run dev` and visit `/shop`.

## Next steps

- [Installation](installation.md) covers Vue, your own Inertia entry and every option.
- [Front End](frontend.md) explains the page names and the resolver.
