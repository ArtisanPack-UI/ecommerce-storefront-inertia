---
title: Troubleshooting
menu_order: 99
meta_description: Symptoms, causes and fixes for common problems with the Inertia ecommerce storefront, from blank pages and missing styles to SSR and translations.
---

# Troubleshooting

## "Unable to locate file in Vite manifest"

**Cause:** The root view loads `inertia.entry` (and anything added with `ap.ecommerceStorefrontInertia.layout.viteEntries`), but that entry isn't in your Vite build.

**Fix:** Add the entry to the `input` array of the `laravel()` plugin in `vite.config.js`, then run `npm run build`, or keep `npm run dev` running. In tests, call `$this->withoutVite()`.

## The storefront page is blank

**Cause:** One of these:

- The entry doesn't boot Inertia with the storefront's resolver, or isn't the file `inertia.entry` names.
- `inertia.stack` doesn't match the entry: with `react`, the root view adds `@viteReactRefresh`, which a Vue build can't serve.
- A root view of your own (`inertia.root_view`) is missing `@inertia` or `@inertiaHead`.

**Fix:** Run `php artisan ecommerce-storefront-inertia:install --stack=react` (or `vue`) and compare your entry and config with what it prints. Check the browser console for the error. See [React](installation/react.md), [Vue](installation/vue.md) or [Your Own Inertia Entry](installation/own-inertia-entry.md).

## "No ecommerce storefront page is registered as …"

**Cause:** The resolver has no page under that name, so it threw `EcommerceStorefrontPageNotFoundError`. Usually `-react` or `-vue` is on a different version from the Composer package, which renders a page the front end doesn't have yet. It also happens when a host resolver sends a non-storefront name to `resolveEcommerceStorefrontPage()`.

**Fix:** Install the same version of all four packages. In a combined resolver, send only names for which `isEcommerceStorefrontPage()` is true to the storefront's resolver. See [Pages](frontend/pages.md).

## The storefront is unstyled

**Cause:** The storefront stylesheet or the design system's styles aren't loaded. The entry must import `@artisanpack-ui/ecommerce-storefront-core/storefront.css`, which uses the design system's `--apui-*` tokens. With a root view of your own, `<body>` may also be missing the `ec-storefront` class.

**Fix:** Import the stylesheet at the top of the entry, make sure the design-system styles your stack's installation guide lists are loaded, and rebuild:

```ts
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
```

With your own root view, add `ec-storefront` to `<body>` on storefront pages. See [Your Own Inertia Entry](installation/own-inertia-entry.md).

## Storefront routes return 404

**Cause:** The routes are turned off, the prefix is different, or the engine has the storefront satellite marked uninstalled, in which case the package registers nothing.

**Fix:** Check `storefront.routes_enabled`, `storefront.route_prefix` and `account.route_prefix` in the config, run `php artisan route:list --name=artisanpack.ecommerce.storefront` to see what is registered, and clear a cached route list with `php artisan route:clear`.

## The storefront's links open the Livewire storefront's pages

**Cause:** Both storefronts are installed and use the same route names, `artisanpack.ecommerce.storefront.*` and `artisanpack.ecommerce.account.*`. Whichever registers last wins.

**Fix:** Give this storefront its own `route_name_prefix` and `route_prefix` in both the `storefront` and `account` groups. See [Beside the Livewire Storefront](installation/beside-livewire.md).

## The "Sign in", "Create an account" or "Sign out" link is missing

**Cause:** The route named in `auth.login_route`, `auth.register_route` or `auth.logout_route` doesn't exist. The storefront hides links to routes that aren't registered.

**Fix:** Install an auth starter kit, or set the config keys to your own route names. `php artisan ecommerce-storefront-inertia:install` warns when the sign-in or registration route is missing. See [Requirements](installation/requirements.md#authentication-routes).

## Shoppers can't pay at checkout

**Cause:** No payment gateway is registered with the engine, or the one registered has no API keys.

**Fix:** Enable Stripe with `ECOMMERCE_STRIPE_ENABLED`, `ECOMMERCE_STRIPE_SECRET_KEY` and `ECOMMERCE_STRIPE_PUBLISHABLE_KEY`, or install a gateway package. Run `php artisan ecommerce-storefront-inertia:install` to check. See [Payment Drivers](checkout/payment-drivers.md).

## Form posts fail with 419

**Cause:** The CSRF token is missing or the session expired. A root view of your own may be missing the `csrf-token` meta tag.

**Fix:** Keep `<meta name="csrf-token" content="{{ csrf_token() }}">` in the root view, and reload the page after a long idle. Make sure `storefront.middleware` and `account.middleware` include `web`, which starts the session.

## The storefront shows English strings in another locale

**Cause:** One of these:

- A root view of your own is missing the `ecommerce-storefront-translations` script element, or `lang` on `<html>`.
- The entry doesn't call `loadTranslations()` before the first page renders.
- The locale changed during an Inertia visit. The catalog only arrives with a full page load.
- An override uses a key that isn't in the package's `lang/en.json`, so it never reaches the browser.
- With SSR, the SSR entry doesn't call `loadPageTranslations(page)` in `render`.

**Fix:** Add the element and `lang` (see [Root View](frontend/root-view.md#using-a-root-view-of-your-own)), call `loadTranslations()` in the entry, send the shopper on with a full page load after changing their language, override only existing keys, and load each page's translations in the SSR entry (see [Server-Side Rendering](installation/server-side-rendering.md)). See [Localization](localization.md).

## Translation overrides don't show up

**Cause:** The override is in the wrong folder or locale file, or a long-running worker still holds the old catalog.

**Fix:** Put overrides in `lang/vendor/ecommerce-storefront/{locale}.json` (not `ecommerce-storefront-inertia`), keyed by the exact English string. Under Octane or another long-running worker, call `Translations::flush()` or restart the workers.

## An Arabic or Hebrew page reads left to right

**Cause:** A root view of your own doesn't set `dir` on `<html>`, or the locale's language isn't in `storefront.rtl_locales`.

**Fix:** Set `dir="{{ Translations::direction() }}"` on `<html>`, and add the language to `storefront.rtl_locales`. Only the language part of the locale counts, so `ar_EG` follows `ar`. See [Localization](localization.md).

## Pages have no description, canonical URL or structured data without JavaScript

**Cause:** A root view of your own doesn't print the storefront's head tags on pages the SSR server didn't render. With `artisanpack-ui/seo` installed, the structured data also needs `<x-seo:schema />`.

**Fix:** Add the `<title inertia data-inertia>` and `@include( 'ecommerce-storefront-inertia::partials.seo' )` on storefront pages, after `@inertiaHead`, and the SEO package's component. See [Your Own Inertia Entry](installation/own-inertia-entry.md) and [SEO](seo.md).

## The SSR server renders the wrong language

**Cause:** The SSR entry loads translations once, at the top of the file, instead of for each page. One SSR process renders many requests, so the first request's locale sticks.

**Fix:** Call `loadPageTranslations(page)` inside `render`, right before `renderToString()`, as the entry `install --ssr` prints does. See [Server-Side Rendering](installation/server-side-rendering.md#why-the-translations-load-in-render).

## Storefront pages aren't server-rendered

**Cause:** One of these:

- `INERTIA_SSR_ENABLED` (Inertia's `inertia.ssr.enabled`) is off.
- The storefront's own `inertia.ssr` is `false`.
- The SSR bundle isn't built, or the SSR server isn't running. Inertia then quietly renders in the browser.
- The Vite `ssr` option doesn't point at the SSR entry.

**Fix:** Turn both keys on, build both bundles with `npx vite build && npx vite build --ssr`, and start the server with `php artisan inertia:start-ssr`. See [Server-Side Rendering](installation/server-side-rendering.md).

## Back after sign-out shows the shopper's cart or orders

**Cause:** The logout action doesn't clear the Inertia history, so the encrypted history of the storefront's private pages can still be read in that browser session.

**Fix:** Call `Inertia::clearHistory()` in your logout action. See [Root View](frontend/root-view.md#private-pages-and-history-encryption).

## Private pages throw a crypto error in the browser

**Cause:** Inertia's history encryption needs `window.crypto.subtle`, which browsers only provide in a secure context.

**Fix:** Serve the storefront over HTTPS, or `localhost` in development.

## A toast never appears

**Cause:** One of these:

- The write answered JSON or redirected to a page outside the storefront, so no storefront page pulled the toast.
- The visit used `only` without `ecommerceStorefront`, so the redirect after the write didn't read the toasts and the flash expired.
- A `HOOKS.toast` filter returned `null` for it.

**Fix:** Redirect back to a storefront page, include `ecommerceStorefront` in a write's `only` list, show the `toasts` of a JSON answer yourself, and check your client filters. See [Toasts](frontend/toasts.md).

## "This page has expired." when placing an order

**Cause:** The checkout's action token was refused: it expired, or it belongs to another shopper or cart. Nothing was placed.

**Fix:** Reload the checkout to get a fresh token and place the order again. See [Advanced](advanced.md).

## "Slow down" on cart or review actions

**Cause:** The shopper hit one of the engine's storefront rate limits, such as `ecommerce.cart.mutate`.

**Fix:** Wait for the time in the message. To change a limit, change that policy under `rate_limits` in the engine's config (`artisanpack.ecommerce.rate_limits`, such as `cart.mutate`). See [ecommerce](https://docs.artisanpackui.dev/ecommerce/home).

## Category counts or filters are out of date

**Cause:** The category tree and filter counts are cached for `performance.cache_ttl` seconds. They're cleared when the catalog changes through the engine, but not when rows are changed directly in the database.

**Fix:** Run `php artisan cache:clear`, or lower `performance.cache_ttl`. See [Configuration](reference/configuration.md).

## Storefront pages don't use my visual-editor templates

**Cause:** `visual_editor.templates` is off (the default), or `artisanpack-ui/cms-framework` isn't installed.

**Fix:** Set `visual_editor.templates` to `true` and install `cms-framework`. See [Templates](visual-editor/templates.md).

## Nothing from the storefront is registered

**Cause:** The satellite was uninstalled through the engine's `SatelliteRegistry`, so the service provider wires no routes, views, commands, settings or hooks. Only the config, the registries and the translations are still registered.

**Fix:** Reinstall the satellite through the engine. See [ecommerce](https://docs.artisanpackui.dev/ecommerce/home).
