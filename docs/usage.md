---
title: Usage
menu_order: 30
meta_description: What shoppers get from the storefront, how to link to its pages, and the behavior every page shares.
---

# Usage

What shoppers get from the storefront, and the behavior every page shares. The pages are the same as ecommerce-storefront-livewire's; here each one is a controller action that renders an Inertia page, which the React or Vue package draws.

## In this section

- [Pages](usage/pages.md): every page, its path, route name and Inertia page, and what the shopper sees on the catalog, search and product pages.
- [Cart](usage/cart.md): the cart page, the cart drawer, "Add to cart" feedback and the cart merge prompt.
- [Orders](usage/orders.md): the order confirmation, guest order lookup and the signed order view.
- [Customer account](usage/customer-account.md): the account pages, their menu, downloads and claiming guest orders.

Checkout has its own section: see [Checkout](checkout.md).

## What shoppers get

- **Browsing.** A catalog with filters, sorting and paging; category and tag pages; search with a header search box; product pages with a gallery, a purchase form for each product type, reviews and related products.
- **Cart.** A cart page, a slide-out cart drawer and a header cart button with a count. A currency switcher when the store sells in more than one currency.
- **Checkout.** Contact, address, shipping, review and payment, as a multi-step checkout or a single page. Confirming the payment places the order. See [Checkout](checkout.md).
- **After the order.** A confirmation page, a guest order lookup and signed order links for guests.
- **Account.** A dashboard, order history and order detail, an address book, downloads and license keys, a profile with notification preferences, and a page to claim guest orders.

## Linking to the storefront

The storefront lives at `/shop` (the `storefront.route_prefix` config key) and the customer account at `/account` (`account.route_prefix`). Link to a page by route name, as with the Livewire storefront:

```php
route( 'artisanpack.ecommerce.storefront.catalog' );
route( 'artisanpack.ecommerce.account.orders.index' );
```

If you changed `storefront.route_name_prefix` or `account.route_name_prefix` (for example to run beside the Livewire storefront), build the URL with `StorefrontRoutes`, so the link follows the prefix:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

$catalogUrl = StorefrontRoutes::url( 'catalog' );
$ordersUrl  = StorefrontRoutes::url( 'orders.index', [], true, StorefrontRoutes::ACCOUNT );
```

`StorefrontRoutes::has( $name )` tells you whether a route is registered, which is useful when the routes may be switched off.

## Adding middleware

Every storefront route runs `storefront.middleware` (`web` by default) and every account route runs `account.middleware` (`web` and `auth`). The storefront's own Inertia middleware is added after them. Add your own checks to these lists, such as `verified` on the account pages:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'account' => [
	'middleware' => [ 'web', 'auth', 'verified' ],
],
```

## Behavior every page shares

- **Shareable URLs.** Catalog filters, sort, page size and page, the search term, the chosen variant, the review rating filter and page, the order-history status filter and the checkout step live in the query string, so a link reopens the same view and Back and Forward work.
- **Form posts that redirect back.** Every change (adding to the cart, a checkout step, an address) is a form post to its own route. It runs through a form request, calls the engine, then redirects back with its errors in the page's `errors` prop and its result as a toast. See [Toasts](frontend/toasts.md).
- **Private pages.** The cart, checkout, confirmation, order lookup, signed order view and every account page are sent with `Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow` and `Referrer-Policy: same-origin`, and their Inertia history state is encrypted. Search results are `noindex, follow`. See [Orders](usage/orders.md#private-pages-and-browser-history).
- **Owned records.** An order or address that isn't the shopper's is a 404, so its existence isn't given away. Order lookup and claiming give one message for every failure, for the same reason.
- **Rate limits.** Cart changes, coupons, reviews, lookups, claims, searches and placing the order count against the engine's rate limiters. Over a limit, the action doesn't run and a "Slow down" toast says how long to wait. See [Advanced](advanced.md#rate-limits).
- **Live regions.** Cart changes, result counts and checkout steps come with a short message for screen readers in the props (`feedback.announcement`, `status.announcement`), which the pages put in a polite live region.
- **Money** comes from the engine in integer minor units and is formatted on the server in the shopper's currency. Prices follow the currency the shopper chose.
- **Right to left.** The languages in `storefront.rtl_locales` render right to left. See [Localization](localization.md#right-to-left-languages).
