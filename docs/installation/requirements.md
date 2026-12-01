---
title: Requirements
menu_order: 10
meta_description: The PHP, Laravel, Inertia, Node and npm packages the Inertia storefront needs, the host routes and gateway it relies on, and optional packages.
---

# Requirements

## Server requirements

- **PHP 8.3+** with the `intl` extension
- **Laravel 12 or 13**
- **`artisanpack-ui/ecommerce` 1.1 or later**, installed and migrated

Composer installs these with the package:

| Package | Version | Why |
| --- | --- | --- |
| `artisanpack-ui/ecommerce` | `^1.1` (1.4+ recommended) | The engine: catalog queries, carts, checkout, orders, payment gateways, settings. Engine 1.4 or later adds rich product options, the "Notify me" back-in-stock signup and line option summaries, and the storefront uses them when they are there |
| `inertiajs/inertia-laravel` | `^2.0` or `^3.0` | Renders the storefront pages |
| `artisanpack-ui/core` | `^1.0` | Shared helpers |
| `artisanpack-ui/hooks` | `^1.2` | The server filters used to [extend the storefront](../extending.md) |
| `artisanpack-ui/security` | `^1.0.3` or `^2.0` | Output escaping and sanitization |

Your app doesn't need an Inertia setup of its own. The storefront's routes run their own Inertia middleware and render into the storefront's own root view, so an app with no other Inertia pages works too.

The package has no migrations. It reads and writes the engine's tables through the engine's services.

## Front-end requirements

The storefront pages are drawn by one of two npm packages. Pick the one that matches your app:

| Stack | Pages package | Built on |
| --- | --- | --- |
| React | `@artisanpack-ui/ecommerce-storefront-react` | `@artisanpack-ui/react` |
| Vue | `@artisanpack-ui/ecommerce-storefront-vue` | `@artisanpack-ui/vue` |

Both need:

- **Node 20+**
- **Vite** with `laravel-vite-plugin`, plus `@vitejs/plugin-react` or `@vitejs/plugin-vue`
- **`@artisanpack-ui/ecommerce-storefront-core`**, which holds the storefront stylesheet, translations, money and SEO helpers, hook names and prop types
- **The Inertia client for your stack** (`@inertiajs/react` or `@inertiajs/vue3`), on the same major version as `inertiajs/inertia-laravel`: 2.3.22 or later on 2.x, or 3.1.0 or later on 3.x, the first versions that escape `<Head>`'s `title` prop (see [Root View](../frontend/root-view.md))
- **`react` and `react-dom`**, or **`vue`**

The Composer package and the three npm packages share one version number. Keep them on the same version.

The storefront's own styles come from `@artisanpack-ui/ecommerce-storefront-core/storefront.css`, the same `ec-*` styles as ecommerce-storefront-livewire 2.0. It uses the design system's `--apui-*` tokens and no Tailwind or daisyUI.

See [React](react.md) or [Vue](vue.md) for the install steps. Server-side rendering is optional; see [Server-Side Rendering](server-side-rendering.md).

## Authentication routes

The host owns sign-in, registration, sign-out, and the profile and password screens. The storefront links to these route names:

| Config key | Default | Used for |
| --- | --- | --- |
| `auth.login_route` | `login` | The header "Sign in" link, checkout sign-in, order lookup and reviews |
| `auth.register_route` | `register` | The "create an account" links at checkout and on the order confirmation page |
| `auth.logout_route` | `logout` | The account menu's "Sign out" button, which posts to it |
| `auth.profile_route` | `settings.profile` | Links from the account dashboard and profile page |
| `auth.password_route` | `settings.password` | Links from the account dashboard and profile page |

A missing route hides its link. A Laravel starter kit provides all five names. `php artisan ecommerce-storefront-inertia:install` warns when the sign-in or registration route is missing.

Your logout action should also clear the Inertia history, so the storefront's private pages can't come back with Back after sign-out. See [Root View](../frontend/root-view.md#private-pages-and-history-encryption).

## Payment gateway

Shoppers can't pay until the engine has a payment gateway registered and configured. The engine ships Stripe (`ECOMMERCE_STRIPE_ENABLED`, `ECOMMERCE_STRIPE_SECRET_KEY`, `ECOMMERCE_STRIPE_PUBLISHABLE_KEY`). See [Payment Drivers](../checkout/payment-drivers.md).

## Optional packages

The storefront detects these at runtime and uses them when present:

| Package | Minimum version | What it adds |
| --- | --- | --- |
| `artisanpack-ui/visual-editor` | `1.8` | Commerce blocks and block patterns. With `visual_editor.templates` on and `artisanpack-ui/cms-framework` installed, editable storefront templates. See [Visual Editor](../visual-editor.md). |
| `artisanpack-ui/cms-framework` | `2.11` (required by visual-editor 1.8) | Editable storefront templates: pages resolve saved templates through its template resolver and active theme. |
| `artisanpack-ui/media-library` | | Responsive product, variant and category images with a `srcset` from the library's image sizes. Without it, images come from http(s) image URLs. |
| `artisanpack-ui/seo` | `1.4` | The storefront's JSON-LD goes to the SEO package's schema collector, printed by `<x-seo:schema />` in the root view. Meta tags are still rendered by the storefront. See [SEO](../seo.md). |
