---
title: Configuration
menu_order: 10
meta_description: Every key in config/artisanpack/ecommerce-storefront-inertia.php, with its default and effect, and the engine and app keys the storefront reads.
---

# Configuration

`php artisan ecommerce-storefront-inertia:install` publishes the config to `config/artisanpack/ecommerce-storefront-inertia.php`. You can also publish it with `php artisan vendor:publish --tag=ecommerce-storefront-inertia-config`. It loads under the runtime key `artisanpack.ecommerce-storefront-inertia`:

```php
config( 'artisanpack.ecommerce-storefront-inertia.catalog.per_page' ); // 24
```

Every key has a default, so you only need the keys you change. The keys match ecommerce-storefront-livewire's, with three differences: the `inertia` block replaces `storefront.layout` (a Blade layout), both route groups take a `route_name_prefix`, and `payments.drivers` takes client component keys instead of Livewire component names.

## Storefront routes

| Key | Default | What it controls |
| --- | --- | --- |
| `storefront.routes_enabled` | `true` | Set to `false` to register the storefront and account routes yourself. It turns off both route files. Route names must stay under the two `route_name_prefix` values, or the storefront's links won't find them. With routes off, the engine's `checkout.order_view_url` isn't set for you either (see [Settings that live elsewhere](#settings-that-live-elsewhere)). |
| `storefront.route_prefix` | `'shop'` | URL prefix for every storefront route. Leading and trailing slashes are trimmed, so `'/'` or `''` puts the catalog at the site root. |
| `storefront.route_name_prefix` | `'artisanpack.ecommerce.storefront.'` | Prefix of every storefront route name. A missing trailing dot is added, and an empty value falls back to the default. Keep the default unless the storefront runs [beside the Livewire storefront](../installation/beside-livewire.md), which registers the same names. |
| `storefront.middleware` | `[ 'web' ]` | Middleware on every storefront route, including the JSON routes the pages call. The package appends its Inertia middleware after these. |
| `storefront.rtl_locales` | `[ 'ar', 'he', 'fa', 'ur' ]` | Languages written right to left. The root view sets `<html dir="rtl">` when the app locale's language is one of them. Case doesn't matter, and `pt_BR` matches `pt`. |
| `storefront.tagline` | `null` | The line under the store name in the footer. `null` leaves it out. |
| `storefront.nav_categories` | `3` | How many top-level categories the header and footer list after "Shop all". `0` lists none. Change the links with the `ap.ecommerceStorefrontInertia.layout.navigation` and `layout.footerLinks` filters; see [Hooks](hooks.md). |

Route names look like `artisanpack.ecommerce.storefront.product`. See [Routes](routes.md).

## Inertia

| Key | Default | What it controls |
| --- | --- | --- |
| `inertia.stack` | `'react'` | The front end the pages are written in: `react` (`@artisanpack-ui/ecommerce-storefront-react`) or `vue` (`@artisanpack-ui/ecommerce-storefront-vue`). The install command sets it. The root view adds `@viteReactRefresh` when it is `react`. |
| `inertia.root_view` | `'ecommerce-storefront-inertia::app'` | The Blade view every storefront page renders into. An empty value falls back to the default. Point it at your own root view to [boot the storefront from your own entry](../installation/own-inertia-entry.md). |
| `inertia.entry` | `'resources/js/ecommerce-storefront.tsx'` | The Vite entry the root view loads. The install command sets it to `resources/js/ecommerce-storefront.tsx` for React and `resources/js/ecommerce-storefront.ts` for Vue. It must match the path in the `input` of the `laravel()` plugin in `vite.config.js`. Filter the loaded entries with `ap.ecommerceStorefrontInertia.layout.viteEntries`. |
| `inertia.ssr` | `true` | Lets Inertia's SSR server render storefront pages when Inertia's own `inertia.ssr.enabled` is on. Set it to `false` to keep the storefront client-rendered while the rest of the app uses SSR: the storefront's middleware turns `inertia.ssr.enabled` off while a storefront page renders and puts it back afterwards. Either way the first page load carries the page's title, meta tags and JSON-LD. |

The install command only replaces the package defaults of `inertia.stack` and `inertia.entry`. If you changed them already, it leaves them alone and warns when `inertia.stack` names another stack. See [Root view](../frontend/root-view.md) and [Server-side rendering](../installation/server-side-rendering.md).

## Customer account routes

| Key | Default | What it controls |
| --- | --- | --- |
| `account.route_prefix` | `'account'` | URL prefix for every account route. Slashes are trimmed as for `storefront.route_prefix`. |
| `account.route_name_prefix` | `'artisanpack.ecommerce.account.'` | Prefix of every account route name. Works like `storefront.route_name_prefix`. |
| `account.middleware` | `[ 'web', 'auth' ]` | Middleware on every account route. Keep `auth`: the account pages expect a signed-in user. Add `verified` here when you need it. The package appends its Inertia middleware after these. |
| `account.claim_requires_verified_email` | `true` | Claiming attaches every unclaimed guest order placed with the account's email. With this on, only users whose model implements `MustVerifyEmail` and who have verified may claim, and the dashboard's "orders to claim" count is 0 for everyone else. Turn it off only when your user model doesn't verify emails and you accept that any account can claim orders placed with its address. Verified users of a `MustVerifyEmail` model can always claim. |

See [Customer account](../usage/customer-account.md).

## Customer authentication

The host owns sign-in, registration, sign-out, and the profile and password screens. The storefront links to these route names. A route that isn't registered hides its link.

| Key | Default | What it controls |
| --- | --- | --- |
| `auth.login_route` | `'login'` | The sign-in link: the layout's `auth.login` (the header), the footer's account column, the review form, the order lookup page and the checkout. The install command warns when it is missing. |
| `auth.register_route` | `'register'` | The registration link: the layout's `auth.register` (the header), the checkout, and a guest's order confirmation. The install command warns when it is missing. |
| `auth.logout_route` | `'logout'` | The route "Sign out" posts to: the layout's `auth.logout` and the account menu's `signOutUrl`. |
| `auth.profile_route` | `'settings.profile'` | The host's profile page, linked from the account dashboard and the account profile page. |
| `auth.password_route` | `'settings.password'` | The host's password page, linked from the same places. |
| `auth.create_account_action` | `ArtisanPackUI\EcommerceStorefrontInertia\Actions\CreateCustomerAccount` | The class that creates an account when a guest asks for one at checkout. It must implement `Contracts\CreatesCustomerAccounts`. Any other value turns account creation at checkout off. See [Account creation](../checkout/account-creation.md). |

## Catalog

| Key | Default | What it controls |
| --- | --- | --- |
| `catalog.per_page` | `24` | Products per page when the URL doesn't say otherwise. A value missing from `catalog.per_page_values` falls back to the first value there. |
| `catalog.per_page_values` | `[ 12, 24, 48 ]` | The page sizes a shopper can choose, sorted. Values outside 1–100 are ignored, and an empty list means `[ 24 ]`. |
| `catalog.default_sort` | `'newest'` | The sort when the URL doesn't name one. A key the sort menu doesn't offer (see the `ap.ecommerceStorefrontInertia.catalog.sorts` filter) falls back to the first offered sort. The core sorts are `newest`, `price`, `-price`, `popularity`, `rating` and `name`. |
| `catalog.show_stock_count` | `false` | Low-stock products say "Only 3 left". The engine's `inventory.show_quantity` must be on for the count to be known. |
| `catalog.filter_attributes` | `null` | The attribute keys shoppers can filter by, such as `[ 'colour', 'size' ]`. `null` offers every attribute. |
| `catalog.description` | `null` | The line under the catalog page's "All products" title. `null` or an empty string leaves it out. |

## Search

| Key | Default | What it controls |
| --- | --- | --- |
| `search.keyboard_shortcut` | `true` | Shoppers can press "/" to jump to the header search box, unless focus is in a text field or another widget. It is a single-character shortcut, so WCAG 2.1.4 requires a way to turn it off: set it to `false` to drop the shortcut, its `aria-keyshortcuts` and the "/" hint. |

## Reviews

| Key | Default | What it controls |
| --- | --- | --- |
| `reviews.per_page` | `5` | Approved reviews per page on the product page. Clamped to 1–50. Who may review, and moderation, are engine settings (`artisanpack.ecommerce.reviews`). |

## Related products

| Key | Default | What it controls |
| --- | --- | --- |
| `related.limit` | `4` | How many related products, upsells and cart cross-sells to suggest. Clamped to 1–12. |

## Cart

| Key | Default | What it controls |
| --- | --- | --- |
| `cart.after_add` | `'drawer'` | What happens after "Add to cart" on the product page or a product card's quick add: `drawer` opens the cart drawer, `toast` shows a toast with a "View cart" link, `none` only updates the cart count. Every choice also announces "Added to your cart." to screen readers. |
| `cart.free_shipping_threshold` | `null` | The order amount, after discounts, from which shipping is free. Minor units in the store's base currency (`15000`) or a map of per-currency amounts (`[ 'USD' => 15000, 'EUR' => 14000 ]`), as the engine's free-shipping method takes it. It drives the cart drawer's progress meter and the product page's "Free shipping over …" highlight; it doesn't make shipping free by itself. `null` shows the meter only when a promotion has made shipping free. |

See [Cart](../usage/cart.md).

## Product page

| Key | Default | What it controls |
| --- | --- | --- |
| `product.variation_select_after` | `8` | How many values a variation attribute can have and still be drawn as swatches on the variable product form. Longer lists use a select. `0` always uses swatches. |

## Checkout

| Key | Default | What it controls |
| --- | --- | --- |
| `checkout.layout` | `'multi_step'` | `multi_step` or `single_page`. Any other value means `multi_step`. |
| `checkout.terms_url` | `null` | The terms and conditions page shoppers must accept before placing an order: an `http(s)` URL or a path on this site that starts with `/`. Anything else, or `null`, shows no checkbox. |

The package adds both to the engine's settings registry as `storefront.checkout_layout` and `storefront.terms_url`, so the admin's Checkout settings can change them. A value saved there overrides the config. See [Checkout layouts](../checkout/layouts.md).

## Guest order lookup

| Key | Default | What it controls |
| --- | --- | --- |
| `order_lookup.link_ttl_minutes` | `60` | How long the signed order link that a successful lookup opens keeps working, in minutes (at least 1). Links in guest confirmation emails follow the engine's `checkout.order_view_ttl_days` instead. |

See [Orders](../usage/orders.md).

## Payment drivers

| Key | Default | What it controls |
| --- | --- | --- |
| `payments.drivers` | `[]` | Extra payment drivers: the `driver` a gateway's client config names => the client component key the React and Vue storefronts render from the `paymentDrivers` registry. The core `redirect` and `stripe-payment-element` drivers are always registered; an entry with the same key replaces one. Entries with an empty key or component are ignored. |

```php
'payments' => [
	'drivers' => [
		'paypal-buttons' => 'paypal-buttons',
	],
],
```

A driver registered here gets no server-side props. To pass props, register it with `PaymentDriverRegistry::register()` and a props callable instead. See [Payment drivers](../checkout/payment-drivers.md).

## Performance

| Key | Default | What it controls |
| --- | --- | --- |
| `performance.cache_ttl` | `600` | How long, in seconds, the category tree and the catalog's filter counts stay cached. They are also cleared whenever a product is saved, deleted, published or unpublished, when a variant, category, tag, price or attribute changes, and when stock runs out or comes back. `0` turns the cache off: do this when the `ap.ecommerce.product.listQuery` filter shows different shoppers different products. |

## Visual editor

Used only when `artisanpack-ui/visual-editor` is installed.

| Key | Default | What it controls |
| --- | --- | --- |
| `visual_editor.blocks` | `true` | Register the commerce blocks and patterns with visual-editor 1.8 or later. `false` registers nothing. |
| `visual_editor.templates` | `false` | Offer the default storefront templates to the site editor and render storefront pages through saved templates. Needs `cms-framework`'s template resolver too. It is off by default so installing the editor doesn't change an existing store. |

See [Visual editor](../visual-editor.md).

## Settings that live elsewhere

The storefront also reads, and in two cases writes, keys owned by the engine, Inertia and other packages:

| Key | Owner | Effect in the storefront |
| --- | --- | --- |
| `artisanpack.ecommerce.base_currency` | Engine | The currency for money amounts that don't name one |
| `artisanpack.ecommerce.currency.cookie` | Engine | The cookie that remembers the shopper's chosen currency |
| `artisanpack.ecommerce.store.country` | Engine | The country an empty address form starts with, at checkout and in the address book |
| `artisanpack.ecommerce.reviews.require_purchase` | Engine | Whether a signed-in shopper without a customer record is told a purchase is needed before reviewing |
| `artisanpack.ecommerce.digital.download_limit`, `digital.download_expiry_days` | Engine | The download limit and expiry the digital product form shows when the product doesn't set its own |
| `artisanpack.ecommerce.licenses.activations_limit` | Engine | The activation limit the digital product form shows when the product doesn't set its own |
| `artisanpack.ecommerce.checkout.order_view_url` | Engine | **Written** at boot when it is empty and the storefront routes are on: `{app.url}/{storefront.route_prefix}/order/{token}`, the storefront's signed order page. The engine puts it in guest confirmation emails. Set it yourself to use another page. |
| `artisanpack.ecommerce.gateways.stripe.secret_key`, `gateways.stripe.publishable_key` | Engine | Checked by the install command to report whether Stripe is configured |
| `inertia.ssr.enabled` | Inertia | Server-side rendering of storefront pages, together with `inertia.ssr` above |
| `inertia.ssr.ensure_bundle_exists` | Inertia | When on, storefront pages only count on SSR once the SSR bundle exists (or Vite runs hot) |
| `artisanpack.media.image_sizes.{size}.width` | media-library | The widths in product image `srcset`s |
| `artisanpack.visual-editor.enabled_blocks` | visual-editor | **Written**: the commerce blocks are added to the list, so the editor allows them |
| `artisanpack.visual-editor.resources.products` | visual-editor | The model the editor previews blocks with; the storefront maps `products` to the engine's product model unless you mapped it |
| `app.name` | Laravel | The store name in the header, footer and SEO tags |
| `app.url` | Laravel | The base of the automatic `checkout.order_view_url` |
| `app.key` | Laravel | Signs the checkout's one-time action tokens |
| `auth.providers.users.model` | Laravel | The user model `CreateCustomerAccount` creates at checkout |

The engine also defines the rate limiters every write counts against (`ecommerce.cart.mutate`, `ecommerce.checkout.finalize` and the others listed in [Routes](routes.md)). Store settings that admins edit are stored by the engine's settings repository, not in config files. See the [ecommerce engine docs](https://docs.artisanpackui.dev/ecommerce/home).
