---
title: Usage
menu_order: 30
---

# Usage

The storefront lives at `/shop` (the `storefront.route_prefix` config key) and the customer account at `/account` (`account.route_prefix`). Storefront pages are public; account pages need a signed-in user.

## Linking to the storefront

Link to a page by route name, as with the Livewire storefront:

```php
route( 'artisanpack.ecommerce.storefront.catalog' );
```

Behind the scenes each page is a controller action that renders an Inertia page, such as `EcommerceStorefront/Catalog/Index`, which the React or Vue package draws. When the storefront runs beside the Livewire one with its own `route_name_prefix`, build names with `Support\StorefrontRoutes`:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

StorefrontRoutes::url( 'catalog' );
StorefrontRoutes::url( 'orders.index', group: StorefrontRoutes::ACCOUNT );
```

## Adding middleware

Add the host's own checks to the route groups, such as `verified` on the account pages:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'account' => [
    'middleware' => [ 'web', 'auth', 'verified' ],
    // ...
],
```

## Right-to-left languages

The languages in `storefront.rtl_locales` (`ar`, `he`, `fa` and `ur` by default) render right to left: the root view sets `dir="rtl"` and every page receives `ecommerceStorefront.direction`.

## Showing a toast after an action

Controller actions queue toasts for the next page with `Toasts`:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;

Toasts::success( __( 'Added to cart' ) );

return back();
```

The next page receives them in the `ecommerceStorefront.toasts` prop and shows each one once.
