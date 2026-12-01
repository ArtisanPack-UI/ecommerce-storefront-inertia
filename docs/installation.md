---
title: Installation
menu_order: 20
meta_description: Install the Inertia ecommerce storefront, publish its config and root view, set up React or Vue, and wire sign-in and payments.
---

# Installation

Everything you need to install the Inertia ecommerce storefront and wire it into your application.

- [Requirements](installation/requirements.md): PHP, Laravel, Inertia, Node, sign-in routes, a payment gateway and the optional packages the storefront uses
- [React](installation/react.md): the npm packages, Vite plugin and entry file for the React pages
- [Vue](installation/vue.md): the npm packages, Vite plugin and entry file for the Vue pages
- [Your Own Inertia Entry](installation/own-inertia-entry.md): serve the storefront from your app's root view and Vite entry
- [Beside the Livewire Storefront](installation/beside-livewire.md): run both storefronts in one app, and move from the Livewire storefront
- [Server-Side Rendering](installation/server-side-rendering.md): render the storefront pages on the server with Inertia's SSR server

## Install via Composer

```bash
composer require artisanpack-ui/ecommerce-storefront-inertia
```

The service provider is discovered automatically and registers the storefront with the engine's satellite registry. The package has no migrations: it reads and writes the engine's tables through the engine's services. The engine must be installed and migrated first.

## Run the install command

```bash
php artisan ecommerce-storefront-inertia:install --stack=react
```

| Option | What it does |
|---|---|
| `--stack=react` or `--stack=vue` | The front end the storefront pages use. Without it, the command asks, or picks `react` when it can't ask. Any other value fails. |
| `--ssr` | Also prints the server-side rendering setup. See [Server-Side Rendering](installation/server-side-rendering.md). |
| `--force` | Overwrites a config file and root view you published before. |

The command:

1. publishes `config/artisanpack/ecommerce-storefront-inertia.php`, with `inertia.stack` and `inertia.entry` set for the stack;
2. publishes the root view to `resources/views/vendor/ecommerce-storefront-inertia/app.blade.php`;
3. prints the npm packages, the Vite entry file, the `vite.config.js` line, and the resolver lines for booting from your own entry;
4. with `--ssr`, prints a client entry that hydrates the server's markup, the SSR entry, the Vite `ssr` option, the build and the SSR server;
5. checks that the routes named in `auth.login_route` and `auth.register_route` exist;
6. checks that a payment gateway is registered and configured. The engine's Stripe gateway counts as configured once both `artisanpack.ecommerce.gateways.stripe.secret_key` and `publishable_key` are set; other gateways count once registered.

The checks only warn. Nothing fails the install, and the command is safe to run again. See [Artisan Commands](reference/commands.md).

Then follow [React](installation/react.md) or [Vue](installation/vue.md) to install the npm packages and add the Vite entry.

## Publishing

| Tag | Publishes to | Use it to |
| --- | --- | --- |
| `ecommerce-storefront-inertia-config` | `config/artisanpack/ecommerce-storefront-inertia.php` | Change defaults (the install command does this) |
| `ecommerce-storefront-inertia-views` | `resources/views/vendor/ecommerce-storefront-inertia` | Change the root view (the install command does this) |
| `ecommerce-storefront-inertia-lang` | `lang/vendor/ecommerce-storefront` | Override translations |

```bash
php artisan vendor:publish --tag=ecommerce-storefront-inertia-lang
```

The config loads under `artisanpack.ecommerce-storefront-inertia`:

```php
config( 'artisanpack.ecommerce-storefront-inertia.storefront.route_prefix' ); // 'shop'
```

The keys match the Livewire storefront's, except that `storefront.layout` (a Blade layout) is replaced by the `inertia` block, and the storefront and account groups each take a `route_name_prefix`. Every key is in [Configuration](reference/configuration.md).

The root view loads under the `ecommerce-storefront-inertia::` namespace as `ecommerce-storefront-inertia::app`. The pages themselves live in the React and Vue packages, so there are no page views to publish. Prefer the [extension points](extending.md) to changing the published root view, which won't pick up fixes in later releases. See [Root View](frontend/root-view.md).

Translations publish to `lang/vendor/ecommerce-storefront`, the folder ecommerce-storefront-livewire uses, so one set of overrides serves both storefronts. See [Localization](localization.md).

## Routes

The storefront registers two route groups:

| Group | Path prefix | Route names | Middleware |
| --- | --- | --- | --- |
| Storefront (catalog, search, product, cart, checkout, confirmation, order lookup) | `storefront.route_prefix` (`shop`) | `storefront.route_name_prefix` (`artisanpack.ecommerce.storefront.`) | `storefront.middleware` (`web`) |
| Customer account | `account.route_prefix` (`account`) | `account.route_name_prefix` (`artisanpack.ecommerce.account.`) | `account.middleware` (`web`, `auth`) |

Both groups then run the storefront's own Inertia middleware. Every route is a controller action, so `php artisan route:cache` works. Set `storefront.routes_enabled` to `false` to register your own routes; that turns off both groups. Every route is listed in [Routes](reference/routes.md).

## Sign-in and registration

The host owns sign-in, registration, sign-out and the profile and password screens. The storefront links to the route names in `auth.*` (`login`, `register`, `logout`, `settings.profile` and `settings.password` by default), and a missing route hides its link. The customer account pages need a signed-in user (`account.middleware`). See [Requirements](installation/requirements.md#authentication-routes).

## Uninstalling

The storefront registers itself with the engine's `SatelliteRegistry`. It owns no tables, columns, migrations or product types, so it ships no uninstaller. When the engine marks the satellite uninstalled, the provider wires nothing: no publish tags, views, commands, routes, settings or hooks.

## Next steps

- [React](installation/react.md) or [Vue](installation/vue.md): required before the storefront renders
- [Configuration](reference/configuration.md): every key you can tune
- [Getting Started](getting-started.md): the shortest path to a working storefront
