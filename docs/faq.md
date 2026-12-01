---
title: FAQ
menu_order: 95
meta_description: "Short answers about the Inertia ecommerce storefront: stacks, versions, SSR and SEO, sign-in, checkout, payments, translations and the Livewire storefront."
---

# FAQ

## Do I need the Livewire storefront too?

No. This package is the storefront for Inertia apps, with the same pages, routes, config keys and translation strings as ecommerce-storefront-livewire. You can run both while you migrate; see [Beside the Livewire Storefront](installation/beside-livewire.md).

## Can I use React and Vue at the same time?

No. `inertia.stack` picks one, and you install that stack's page package: `@artisanpack-ui/ecommerce-storefront-react` or `@artisanpack-ui/ecommerce-storefront-vue`. See [React](installation/react.md) or [Vue](installation/vue.md).

## Do the four packages need the same version?

Yes. The Composer package, `-core`, `-react` and `-vue` release together and share one version number. Keep them on the same version; a mismatch usually shows up as `EcommerceStorefrontPageNotFoundError` or props a page doesn't expect.

## Why are the page names not file paths?

So one controller serves both front ends. Each front-end package maps the names to its own files. See [Pages](frontend/pages.md).

## Can I serve the storefront from my app's own Inertia entry?

Yes. Point `inertia.root_view` at your root view, resolve storefront pages with `isEcommerceStorefrontPage()` and `resolveEcommerceStorefrontPage()`, and keep the translations element and the storefront's head tags. See [Your Own Inertia Entry](installation/own-inertia-entry.md).

## Do I need SSR for SEO?

No. Without server-side rendering, the root view still prints each page's title, meta description, canonical URL, robots directive, Open Graph tags and JSON-LD on the first page load, so crawlers read them without running JavaScript. SSR adds a rendered page body on top, which shoppers see before the JavaScript loads. See [Server-Side Rendering](installation/server-side-rendering.md) and [SEO](seo.md).

## Can I use SSR for my app but not the storefront?

Yes. Set `inertia.ssr` to `false` in the storefront config. The storefront's pages then render in the browser while your own pages keep SSR. See [Server-Side Rendering](installation/server-side-rendering.md#keeping-the-storefront-client-rendered).

## Which versions are supported?

PHP 8.3+, Laravel 12 or 13, Inertia 2 or 3 (`inertiajs/inertia-laravel` `^2.0|^3.0`) and engine 1.1 or later. Rich product options, "Notify me" and line option summaries need engine 1.4, and the storefront detects them. See [Requirements](installation/requirements.md).

## Does the storefront have its own database tables?

No. It reads and writes the engine's tables through the engine's services and ships no migrations.

## Who handles sign-in and registration?

Your application. The storefront links to the route names in `auth.login_route`, `auth.register_route`, `auth.logout_route`, `auth.profile_route` and `auth.password_route`, and hides a link whose route doesn't exist. A Laravel starter kit provides them all. See [Requirements](installation/requirements.md#authentication-routes).

## What should my logout do?

Sign the user out as usual, and also call `Inertia::clearHistory()`. The storefront encrypts the Inertia history of its private pages, and clearing it keeps a shopper's orders and addresses from coming back with Back after sign-out. See [Root View](frontend/root-view.md#private-pages-and-history-encryption).

## Can guests check out?

Yes, by default. The engine's `checkout.guest_checkout` setting lets guests check out (`allowed`), makes them create an account during checkout (`required_account`), or makes shoppers sign in (`disabled`). Guests can find their order later with the order lookup page. See [Guest Checkout](checkout/guest-checkout.md).

## Can I change the URLs?

Set `storefront.route_prefix` (`shop`) and `account.route_prefix` (`account`). Route names follow `storefront.route_name_prefix` and `account.route_name_prefix` (`artisanpack.ecommerce.storefront.` and `artisanpack.ecommerce.account.`). See [Configuration](reference/configuration.md).

## Which payment gateways does it support?

The engine ships Stripe, which the storefront takes payments with through Stripe's Payment Element. A gateway package that renders a client payment plugs in through a payment driver: a server registry entry plus a React or Vue component. See [Payment Drivers](checkout/payment-drivers.md).

## Can an order be placed twice?

No. Placing the order runs once per action token, so a double click, a replayed request or a payment confirmation reported twice still makes one order. See [Advanced](advanced.md).

## Do I need the visual editor?

No. With `artisanpack-ui/visual-editor` installed, the storefront adds commerce blocks, and with `visual_editor.templates` on and `artisanpack-ui/cms-framework` installed, it renders its pages through editable templates. Without it, nothing changes. See [Visual Editor](visual-editor.md).

## Can my package add to a page?

Yes. Change props on the server with the `ap.ecommerceStorefrontInertia.*` filters, and register React or Vue components in the client registries (such as purchase forms, payment drivers, header actions, product sections, cart sections and checkout steps) with the `HOOKS.register` client hook. See [Extending](extending.md).

## How do I try it with data?

Run `php artisan ecommerce:seed-demo` against a development database. See [Getting Started](getting-started.md).

## Which languages does it ship?

English, Spanish, French, German, Brazilian Portuguese, Japanese, Simplified Chinese, Italian and Arabic. The last five are machine-translated and waiting for review. Right-to-left languages get a right-to-left layout. See [Localization](localization.md).

## Where do I change a translation?

Publish the catalogs with `php artisan vendor:publish --tag=ecommerce-storefront-inertia-lang` and edit `lang/vendor/ecommerce-storefront/{locale}.json`. The Livewire storefront reads the same folder. See [Localization](localization.md).

## Is it accessible?

It targets WCAG 2.2 AA, with the same design and behavior as the Livewire storefront. See [Accessibility](accessibility.md).
