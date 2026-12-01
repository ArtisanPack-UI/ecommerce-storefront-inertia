---
title: Getting Started
menu_order: 10
meta_description: Get the Inertia ecommerce storefront running with React in a few minutes, from composer require to a working shop.
---

# Getting Started

This gets the storefront running in a Laravel app that already has the ecommerce engine installed and migrated. It uses React; the [Vue](installation/vue.md) steps are the same with the Vue packages.

## 1. Install the packages

```bash
composer require artisanpack-ui/ecommerce-storefront-inertia
php artisan ecommerce-storefront-inertia:install --stack=react
```

The install command publishes `config/artisanpack/ecommerce-storefront-inertia.php` and the root view, then prints the npm packages, the Vite entry and the lines to add. It also warns when your sign-in or registration route is missing, or when no payment gateway is ready. Install the npm packages it prints:

```bash
npm install @artisanpack-ui/ecommerce-storefront-react @artisanpack-ui/ecommerce-storefront-core @inertiajs/react react react-dom
npm install --save-dev @vitejs/plugin-react
```

## 2. Add the Vite entry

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

Add it to the `input` array of the `laravel()` plugin in `vite.config.js`, with `@vitejs/plugin-react` in `plugins`. See [React](installation/react.md).

## 3. Check sign-in and payments

The host owns sign-in and registration. The storefront links to the `login` and `register` routes by default; a Laravel starter kit provides them. To take payments, enable a gateway in the engine. For Stripe, set `ECOMMERCE_STRIPE_ENABLED`, `ECOMMERCE_STRIPE_SECRET_KEY` and `ECOMMERCE_STRIPE_PUBLISHABLE_KEY`. See [Payment Drivers](checkout/payment-drivers.md).

## 4. Seed a demo store (optional)

The engine ships a demo seeder that creates products, customers and orders:

```bash
php artisan ecommerce:seed-demo
```

Run it against a development database only, never a live store.

## 5. Open the storefront

Run `npm run dev` and visit `/shop`. From there you can browse the catalog, open a product, add it to the cart and check out. Signed-in customers find their orders, addresses and downloads under `/account`.

## Next steps

- [Installation](installation.md) covers [Vue](installation/vue.md), [your own Inertia entry](installation/own-inertia-entry.md), [server-side rendering](installation/server-side-rendering.md) and running [beside the Livewire storefront](installation/beside-livewire.md).
- [Usage](usage.md) describes each page.
- [Front End](frontend.md) explains the page names, the resolver and the props every page receives.
