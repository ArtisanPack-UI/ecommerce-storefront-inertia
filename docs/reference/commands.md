---
title: Artisan Commands
menu_order: 30
meta_description: The Artisan command the Inertia ecommerce storefront ships, its options and output, and the engine commands it relies on.
---

# Artisan Commands

The storefront ships one command, `ecommerce-storefront-inertia:install`. It is registered only when the app runs in the console.

## `ecommerce-storefront-inertia:install`

```bash
php artisan ecommerce-storefront-inertia:install [--stack=react|vue] [--ssr] [--force]
```

Sets the storefront up in a host application for a React or Vue front end.

| Option | What it does |
| --- | --- |
| `--stack=` | The front end the storefront pages use: `react` or `vue` (case and surrounding spaces don't matter). When it's missing, the command asks, defaulting to `react`, or uses `react` when it can't ask (`--no-interaction`). Any other value prints "Choose a stack: react or vue." and the command fails. |
| `--ssr` | Also print the server-side rendering setup, and print a client entry that hydrates the server's markup instead of one that renders from scratch. |
| `--force` | Overwrite a config file and root view you published before. |

It:

1. prints "Installing the ecommerce storefront for React." (or Vue);
2. publishes `config/artisanpack/ecommerce-storefront-inertia.php` (tag `ecommerce-storefront-inertia-config`), then sets `inertia.stack` and `inertia.entry` for the stack. It writes both together, and only while both still hold the package defaults, so a config you already changed is left alone and the two never name different stacks. It then warns about each of `inertia.stack` and `inertia.entry` that doesn't match the stack, telling you to fix it yourself or run again with `--force`;
3. publishes the root view to `resources/views/vendor/ecommerce-storefront-inertia/app.blade.php` (tag `ecommerce-storefront-inertia-views`);
4. prints the front-end steps for the stack:
   - the `npm install` line for the packages and the `npm install --save-dev` line for the Vite plugin;
   - the entry file to create, with its contents (the hydrating one with `--ssr`);
   - the line to add to the `input` array of the `laravel()` plugin in `vite.config.js`;
   - with `--ssr`, the [server-side rendering steps](#the---ssr-steps);
   - the resolver lines for [booting the storefront from your own Inertia entry](../installation/own-inertia-entry.md) instead, after setting `inertia.root_view` to your root view;
   - without `--ssr`, a note that you can run the command again with `--ssr`, and that pages still send their title, meta tags and structured data without it;
   - a link to the installation docs;
5. checks the host's sign-in routes: it warns for each of `auth.login_route` and `auth.register_route` that isn't a registered route, and suggests installing an auth starter kit or changing the two keys. When both exist it prints "Sign-in and registration routes found.";
6. checks the payment gateways: it warns when no gateway is registered ("Enable Stripe (ECOMMERCE_STRIPE_ENABLED and its keys) or install a gateway package"), or when none is configured. The built-in Stripe gateway counts as configured once `gateways.stripe.secret_key` and `gateways.stripe.publishable_key` are set; other gateways count once registered. Otherwise it prints "Payment gateways ready:" and their keys.

The checks only warn: the command still succeeds. It is safe to run again.

The packages, entries and plugin it prints for each stack:

| Stack | npm packages | Vite plugin | Entry | SSR entry |
| --- | --- | --- | --- | --- |
| `react` | `@artisanpack-ui/ecommerce-storefront-react`, `@artisanpack-ui/ecommerce-storefront-core`, `@inertiajs/react`, `react`, `react-dom` | `@vitejs/plugin-react` | `resources/js/ecommerce-storefront.tsx` | `resources/js/ecommerce-storefront-ssr.tsx` |
| `vue` | `@artisanpack-ui/ecommerce-storefront-vue`, `@artisanpack-ui/ecommerce-storefront-core`, `@inertiajs/vue3`, `vue` | `@vitejs/plugin-vue` | `resources/js/ecommerce-storefront.ts` | `resources/js/ecommerce-storefront-ssr.ts` |

The entry files are the ones in [React](../installation/react.md) and [Vue](../installation/vue.md). The command doesn't run npm or write any front-end file itself.

### The `--ssr` steps

With `--ssr`, the command also prints:

1. the SSR entry to create (`resources/js/ecommerce-storefront-ssr.tsx` or `.ts`), with its contents;
2. the `ssr:` option to give the `laravel()` plugin in `vite.config.js`. An app with its own SSR entry resolves the storefront pages there instead;
3. the build and server commands, `npx vite build && npx vite build --ssr` and `php artisan inertia:start-ssr`;
4. the `.env` switch, `INERTIA_SSR_ENABLED=true`, and a note that setting `inertia.ssr` to `false` keeps the storefront client-rendered.

See [Server-side rendering](../installation/server-side-rendering.md).

## Publish tags

The command publishes the config and the root view for you. To publish one of them, or the translations, yourself:

```bash
php artisan vendor:publish --tag=ecommerce-storefront-inertia-config
```

Every tag is listed in [Routes](routes.md#publish-tags).

## Engine commands the storefront relies on

These belong to `artisanpack-ui/ecommerce`. See the [ecommerce engine docs](https://docs.artisanpackui.dev/ecommerce/home) for their options.

| Command | Use |
| --- | --- |
| `php artisan migrate` | Create the engine's tables. The storefront has no migrations of its own. |
| `php artisan ecommerce:seed-demo` | Seed a demo store to explore the storefront. See [Getting started](../getting-started.md). |
| `vendor/bin/testbench ecommerce:lint:translations --no-engine --path=src --path=resources --lang=lang` | Check this package's translations, as its CI does. See [Localization](../localization.md). |
