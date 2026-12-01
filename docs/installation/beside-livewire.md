---
title: Beside the Livewire Storefront
menu_order: 50
meta_description: Run the Inertia ecommerce storefront next to ecommerce-storefront-livewire in one app, and move from the Livewire storefront to the Inertia one.
---

# Beside the Livewire Storefront

The Inertia storefront is a port of [ecommerce-storefront-livewire](https://docs.artisanpackui.dev/ecommerce-storefront-livewire/home) 2.0. Both storefronts work on the same engine data, use the same store settings and the same translation strings, so you can run them side by side while you migrate, or to compare them.

## What the two storefronts share

| | Shared? | Notes |
| --- | --- | --- |
| Engine data and settings | Yes | Neither storefront has tables of its own |
| Store settings | Yes | Both add `storefront.checkout_layout` and `storefront.terms_url` to the engine's Checkout settings |
| Rate limits | Yes | Writes from either storefront count toward the same engine limiters, such as `ecommerce.cart.mutate` |
| Translation overrides | Yes | Both read `lang/vendor/ecommerce-storefront` |
| Checkout session state | Yes | Both keep the checkout's progress under the same `ecommerce-storefront.checkout.*` session keys |
| Config | No | `config/artisanpack/ecommerce-storefront-livewire.php` and `config/artisanpack/ecommerce-storefront-inertia.php` |
| URL paths | Clash by default | Both use `/shop` and `/account` |
| Route names | Clash by default | Both use `artisanpack.ecommerce.storefront.*` and `artisanpack.ecommerce.account.*` |
| Guest order links in emails | One wins | The first provider to boot points the engine's `checkout.order_view_url` at its own order page |
| Visual-editor blocks | Clash by default | Both register the `artisanpack-commerce/*` blocks |
| Server hooks | No | `ap.ecommerceStorefrontLivewire.*` and `ap.ecommerceStorefrontInertia.*` |

## Running both in one app

### 1. Give the Inertia storefront its own paths and route names

The Livewire storefront has no setting for its route-name prefixes, so change the Inertia storefront's, in both groups:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'storefront' => [
	'routes_enabled'    => true,
	'route_prefix'      => 'shop-inertia',
	'route_name_prefix' => 'artisanpack.ecommerce.storefront-inertia.',
	'middleware'        => [ 'web' ],
	'rtl_locales'       => [ 'ar', 'he', 'fa', 'ur' ],
	'tagline'           => null,
	'nav_categories'    => 3,
],

'account' => [
	'route_prefix'                  => 'account-inertia',
	'route_name_prefix'             => 'artisanpack.ecommerce.account-inertia.',
	'middleware'                    => [ 'web', 'auth' ],
	'claim_requires_verified_email' => true,
],
```

The Inertia storefront now answers at `/shop-inertia` and `/account-inertia`, with route names such as `artisanpack.ecommerce.storefront-inertia.product`. Its links, form posts, JSON routes and the `ecommerceStorefront.routes` shared prop all follow the prefixes, so nothing else needs changing. A missing trailing dot on a `route_name_prefix` is added for you, and an empty one falls back to the default.

Keep the two `account.middleware` lists the same, so both storefronts ask for the same sign-in and verification.

### 2. Choose which storefront guest order links open

Guest confirmation emails link to the engine's `artisanpack.ecommerce.checkout.order_view_url`. When it is empty, each storefront's provider fills it with its own signed order page, and the one that boots first wins. Set it yourself in `.env` to choose, keeping the `{token}` placeholder:

```env
ECOMMERCE_ORDER_VIEW_URL="https://example.com/shop/order/{token}"
```

### 3. Register the commerce blocks once

With `artisanpack-ui/visual-editor` installed, both storefronts register blocks under the same `artisanpack-commerce/*` names. Turn the blocks off in one of them:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'visual_editor' => [
	'blocks'    => false,
	'templates' => false,
],
```

### 4. Don't check out in both in one session

The two storefronts keep the checkout's progress (the cart being checked out, the completed steps, a confirmed payment) under the same session keys. A shopper who checks out in one storefront and then in the other within the same browser session can see the first checkout's state in the second. While you compare them, use a separate browser session for each.

## Moving from the Livewire storefront

### Copy your configuration

The Inertia config has every key the Livewire config has, with the same meaning, except `storefront.layout`: the Inertia storefront draws its own layout in the React or Vue pages, and the `inertia` block takes its place. It adds `storefront.route_name_prefix` and `account.route_name_prefix`. Copy your changed values across from `config/artisanpack/ecommerce-storefront-livewire.php`. See [Configuration](../reference/configuration.md).

`payments.drivers` changes meaning: it now maps a driver key to a client component key, not a Livewire component. See [Payment Drivers](../checkout/payment-drivers.md).

### Port your extensions

Engine-level extensions (settings, product types, payment gateways, the engine's own hooks) need no changes. Storefront-level extensions do:

| Livewire storefront | Inertia storefront |
| --- | --- |
| Filters named `ap.ecommerceStorefrontLivewire.*` | The same filter under `ap.ecommerceStorefrontInertia.*`, with the same arguments. See [Hooks](../reference/hooks.md) |
| Filters that took Blade view names or HTML (`header.actions`, `product.sections`, `product.soldOut`, `product.addToCartActions`) | The same filters take client component keys. Register the React or Vue component under that key in a client registry. See [Extending](../extending.md) |
| Classes under `ArtisanPackUI\EcommerceStorefrontLivewire\` | The class of the same role under `ArtisanPackUI\EcommerceStorefrontInertia\`. See [PHP API](../reference/php-api.md) |
| A Livewire purchase form or payment driver | A React or Vue component registered through the `HOOKS.register` client hook, plus the server registry entry that names it. See [Extending](../extending.md) |
| `storefront.layout`, your own Blade layout and `partials.global` | The pages draw the header, footer, cart drawer and toaster themselves. To serve them from your own root view, see [Your Own Inertia Entry](own-inertia-entry.md) |
| Published Blade views and `<x-artisanpack-ec-*>` components | The pages live in the React and Vue packages. Change them through the extension points instead |
| `ap.ecommerceStorefrontLivewire.layout.viteEntries` | `ap.ecommerceStorefrontInertia.layout.viteEntries`, which filters the entries the Inertia root view loads. See [Root View](../frontend/root-view.md#adding-entries) |

Translation overrides in `lang/vendor/ecommerce-storefront` keep working unchanged.

### Switch over

1. Run both storefronts as above, and check each page and extension in the Inertia storefront.
2. Remove the Livewire storefront: `composer remove artisanpack-ui/ecommerce-storefront-livewire`, then delete its config, any views you published to `resources/views/vendor/ecommerce-storefront`, and the front-end lines its installer added that nothing else uses.
3. Put the Inertia storefront's `route_prefix` and `route_name_prefix` keys back to their defaults (`shop`, `artisanpack.ecommerce.storefront.`, `account` and `artisanpack.ecommerce.account.`), or delete them. Bookmarks to `/shop` and code that links to `artisanpack.ecommerce.storefront.*` route names then reach the Inertia storefront.
4. Turn `visual_editor.blocks` back on if you turned it off, and put `visual_editor.templates` back to the value it had before (leave it `false` if the store doesn't render its pages through visual-editor templates). Check `artisanpack.ecommerce.checkout.order_view_url` points at the Inertia storefront's order page (or is empty).
5. Run `php artisan route:cache` again if you cache routes.

Leave `lang/vendor/ecommerce-storefront` in place: the Inertia storefront reads it.
