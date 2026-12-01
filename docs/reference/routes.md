---
title: Routes
menu_order: 40
meta_description: Every storefront and account route, with its method, path, name, controller, request, response and rate limit, plus the middleware and publish tags.
---

# Routes

Every storefront route is a controller action registered from `routes/storefront.php` or `routes/account.php`, so the routes work with `php artisan route:cache`. This page lists all of them.

## Conventions

- **Paths** are relative to the group's prefix: `storefront.route_prefix` (`/shop` by default) for the storefront group, and `account.route_prefix` (`/account`) for the account group.
- **Names** are relative to the group's name prefix: `storefront.route_name_prefix` (`artisanpack.ecommerce.storefront.`) or `account.route_name_prefix` (`artisanpack.ecommerce.account.`). These are the names ecommerce-storefront-livewire uses, so `product` is `artisanpack.ecommerce.storefront.product`. Build them with `StorefrontRoutes::name()` or `StorefrontRoutes::url()` so a changed prefix is respected.
- **Pages** are Inertia page names relative to `EcommerceStorefront/`, so `Catalog/Index` is `EcommerceStorefront/Catalog/Index`. See [Pages](../frontend/pages.md).
- **Back** means a redirect to the previous page, usually with a toast. Validation errors come back as Inertia form errors, under the key named.
- **JSON** routes answer a plain JSON body that a page fetches itself.
- **Private** responses carry `Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow` and `Referrer-Policy: same-origin`. A private page is also marked `noindex` in its head tags and kept encrypted in the browser's history; call `Inertia::clearHistory()` when a shopper signs out.
- **Limits** are the engine's rate-limit policies. See [Rate limits](#rate-limits).
- A product, category, tag or order that doesn't exist, isn't visible, or isn't the shopper's answers `404`.

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

$productUrl = StorefrontRoutes::url( 'product', [ 'product' => $product->slug ] );
$ordersUrl  = StorefrontRoutes::url( 'orders.index', [], true, StorefrontRoutes::ACCOUNT );
```

## Middleware

| Group | Stack, in order |
| --- | --- |
| Storefront | `storefront.middleware` (`[ 'web' ]` by default), then `HandleStorefrontInertiaRequests` |
| Account | `account.middleware` (`[ 'web', 'auth' ]` by default), then `HandleStorefrontInertiaRequests` |

| Middleware | Alias | What it does |
| --- | --- | --- |
| `Http\Middleware\HandleStorefrontInertiaRequests` | `ecommerce-storefront.inertia` | Renders pages into `inertia.root_view` and shares the `ecommerceStorefront` props, the optional `ecommerceStorefrontCart` drawer prop and the `ecommerceStorefrontTemplate` prop. It runs last, after any Inertia middleware in your `web` group, so the storefront's root view wins and your own shared props are kept. With `inertia.ssr` off, it turns Inertia's `inertia.ssr.enabled` off while the page renders. |
| `Http\Middleware\RedirectInvalidDownloadSignature` | | Checks a download link's signature like Laravel's `ValidateSignature`, but sends a shopper whose link expired or was changed back to the downloads page with a warning toast. When the downloads route isn't registered, it answers `403`. Only on `downloads.file`. |
| `Illuminate\Routing\Middleware\ValidateSignature` | | Answers `403` to a stream link whose signature is invalid, since a media player can't follow a redirect. Only on `downloads.stream`. |

The route files add the middleware by class name. The alias is registered too, for routes you register yourself with `storefront.routes_enabled` set to `false`.

### Rate limits

The storefront defines no limiters of its own: writes count against the engine's policies, in the same buckets the REST API and the Livewire storefront use, keyed by the shopper's cart, else the signed-in customer, else the IP address.

| Policy | Counts |
| --- | --- |
| `ecommerce.catalog.read` | Each search page load and each header search suggestion lookup |
| `ecommerce.cart.mutate` | Cart changes, currency switches, the shipping estimate, checkout steps and payment checks, cart merges, "Buy again", and address book and profile writes |
| `ecommerce.coupon.attempt` | Applying a coupon |
| `ecommerce.checkout.finalize` | Placing an order |
| `ecommerce.backInStock.subscribe` | Back-in-stock signups |
| `ecommerce.review.submit` | Review submissions |
| `ecommerce.lookup.attempt` | Guest order lookups |
| `ecommerce.claim.attempt` | Claiming guest orders |

Over the limit, the action doesn't run and the shopper goes back with a "Slow down" warning toast that says how long to wait. The lookup and claim forms show the wait as their failure message instead. A throttled search shows a throttled state instead of results. The JSON routes answer as listed below.

## Catalog and search

| Method | Path | Name | Action | Response | Limit |
| --- | --- | --- | --- | --- | --- |
| GET | `/` | `catalog` | `CatalogController@index` | Page `Catalog/Index` (`header`, `listing`) | |
| GET | `/category/{path}` | `category` | `CatalogController@category` | Page `Catalog/CategoryShow` (`category`, `listing`). Another chain ending in a known slug redirects (`301`) to the canonical one, keeping the query string. | |
| GET | `/tag/{tag}` | `tag` | `CatalogController@tag` | Page `Catalog/TagShow` (`tag`, `listing`) | |
| GET | `/search` | `search` | `SearchController@index` | Page `Search/Index` (`listing`), sent with `X-Robots-Tag: noindex, follow` | `ecommerce.catalog.read` |
| GET | `/search/suggest` | `search.suggest` | `SearchController@suggest` | JSON: `StorefrontHeaderSearchResults` for `?q=`. Sent with `X-Robots-Tag: noindex` and `Cache-Control: no-store, private`. Over the limit, its state is `throttled`. | `ecommerce.catalog.read` |
| POST | `/currency` | `currency` | `CurrencyController@update` (`SwitchCurrencyRequest`) | Back with a toast. A cart in another currency is re-priced. | `ecommerce.cart.mutate` (re-pricing only) |
| GET | `/address-format` | `address-format` | `AddressFormatController@show` | JSON: `StorefrontAddressFormat` for `?country=` | |

- `{path}` is the category's slug chain, such as `clothing/shirts`, matching `[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*`. `{tag}` is a tag slug.
- The catalog, category, tag and search pages read the listing from the query string: `sort`, `per_page`, `page`, `category`, `tag`, `price_min`, `price_max`, `price_currency`, `attr[{key}][]`, `in_stock`, `on_sale`, `rating` and `f[{key}]`, plus `q` on the search page. Malformed values fall back to the defaults instead of failing.
- `currency` posts `currency`, an enabled store currency (error key `currency`). A currency the shopper's currency resolver won't keep, or a cart the engine can't re-price, goes back with an error toast and nothing changed.
- `address-format` gives the generic format for a `country` that isn't a two-letter code, rather than a validation error a `fetch()` couldn't read.

## Product page

| Method | Path | Name | Action | Response | Limit |
| --- | --- | --- | --- | --- | --- |
| GET | `/products/{product}` | `product` | `ProductController@show` | Page `Product/Show` | |
| POST | `/products/{product}/cart` | `product.add` | `CartAddController@add` (`AddToCartRequest`) | Back with the `cart.after_add` feedback. Lines the engine refused come back as errors on their fields. | `ecommerce.cart.mutate` |
| POST | `/products/{product}/options` | `product.options` | `ProductController@form` | JSON: `{ component, props }`, the purchase form redrawn for the posted state | |
| POST | `/products/{product}/notify` | `product.notify` | `BackInStockController@store` (`BackInStockRequest`) | Back. A signup that went through is flashed to the product page. | `ecommerce.backInStock.subscribe` |
| POST | `/products/{product}/reviews` | `product.reviews.store` | `ReviewController@store` (`StoreReviewRequest`) | Back. The review is flashed to the product page with whether it was published. | `ecommerce.review.submit` |
| POST | `/cart/add` | `cart.add` | `CartAddController@quickAdd` (`QuickAddRequest`) | Back with the `cart.after_add` feedback, or an error toast | `ecommerce.cart.mutate` |
| GET | `/recently-viewed` | `recently-viewed` | `RecentlyViewedController@show` | JSON: `StorefrontRecentlyViewed` | |

- `{product}` is the product's slug (`[A-Za-z0-9_\-]+`). A hidden product, or one whose type package is uninstalled, is a `404`.
- `product` reads `?variant=` (the chosen variant), `?review-rating=` (the reviews' rating filter) and `?reviews-page=`. A full page load records a product view; partial reloads, prefetches, same-page query visits and the load after a write don't.
- `product.add` validates the purchase form's own fields, with its own rules and messages: each product type's form decides them. See [Extending](../extending.md).
- `product.options` takes `options` and `selected` (at most 100 entries each), `variant_id` and `changed`. Only the form's own fields come back in its values.
- `product.notify` takes `email` (required, at most 254 characters) and, for a variant, `variant_id` or `selected`. A failed signup comes back on `email`. A form that doesn't offer the signup goes back with nothing done.
- `product.reviews.store` takes `rating` (1–5), `title` and `body`, and for guests `author_name` and `author_email`. A refusal comes back on `review`, checked before the fields: an ineligible shopper sees why. A product whose page leaves out the reviews section (see `ap.ecommerceStorefrontInertia.product.sections`) is a `404`. Titles and bodies are stored as plain text.
- `cart.add` takes `product_id` and an optional `quantity`. A product with options can't be quick-added: the shopper is told to choose its options on its page.
- `recently-viewed` reads `product` (the product being viewed, left out of the list), `limit` (default 4), `columns` (default 4) and `heading` (up to 120 characters).

## Cart

| Method | Path | Name | Action | Response | Limit |
| --- | --- | --- | --- | --- | --- |
| GET | `/cart` | `cart` | `CartController@index` | Private page `Cart/Index` | |
| PATCH | `/cart/lines/{line}` | `cart.lines.update` | `CartController@update` (`UpdateCartLineRequest`) | Back, announcing the new total. `quantity` 0 removes the line. | `ecommerce.cart.mutate` |
| DELETE | `/cart/lines/{line}` | `cart.lines.destroy` | `CartController@remove` | Back with an inverse toast that has an "Undo" action | `ecommerce.cart.mutate` |
| POST | `/cart/undo` | `cart.undo` | `CartController@undo` | Back, with the line removed last added again | `ecommerce.cart.mutate` |
| POST | `/cart/coupon` | `cart.coupon` | `CartController@applyCoupon` (`CartCouponRequest`) | Back. A refused code comes back on `code`. | `ecommerce.coupon.attempt` |
| DELETE | `/cart/coupon` | `cart.coupon.destroy` | `CartController@removeCoupon` (`CartCouponRequest`) | Back | `ecommerce.cart.mutate` |
| POST | `/cart/shipping-rates` | `cart.shipping-rates` | `CartController@quoteShipping` (`ShippingEstimateRequest`) | JSON: `{ rates, announcement }` | `ecommerce.cart.mutate` |
| POST | `/cart/shipping` | `cart.shipping` | `CartController@selectShipping` (`ShippingEstimateRequest`) | Back. A rate the engine refuses comes back on `rate`. | `ecommerce.cart.mutate` |
| POST | `/cart/merge` | `cart.merge` | `CartMergeController@resolve` (`ResolveCartMergeRequest`) | Back with a toast | `ecommerce.cart.mutate` |

- `{line}` is a cart item id. A line from another cart, or one already gone, goes back with nothing changed.
- `cart.lines.update` takes `quantity` (0 up to the engine's line maximum). Errors, including the engine's, come back on `quantities.{line}`.
- `cart.lines.destroy` keeps the line for "Undo". The toast's action posts to `cart.undo` (its `method` is `post`), and every removal toast shares one id, so the newest replaces the last.
- `cart.coupon` and `cart.coupon.destroy` take `code` (up to 64 characters).
- `cart.shipping-rates` and `cart.shipping` take `country` (two letters), `region` and `postcode`; `cart.shipping` also takes `rate`, a rate id from the quote. `rates` is a list of `{ id, label, amount }`, where `amount` is a `StorefrontMoney`, and `announcement` is the live-region message. Without a cart, `rates` is `[]`. A failing rate provider is a validation error on `rate`. Over the limit, it answers `429` with `Retry-After` and `{ rates: null, announcement, toasts }`, where `toasts` carries the "Slow down" toast.
- `cart.merge` takes `resolution`: `keep_guest_currency`, `switch_to_account_currency` or `cancel_merge`. A guest gets `403`. A merge already resolved goes back with nothing changed.

## Checkout

| Method | Path | Name | Action | Response | Limit |
| --- | --- | --- | --- | --- | --- |
| GET | `/checkout` | `checkout` | `CheckoutController@show` | Private page `Checkout/Index`, or a private redirect (to the cart when there is nothing to check out, or to the order confirmation) | |
| GET | `/checkout/return` | `checkout.return` | `CheckoutReturnController` | Private redirect to the checkout, its payment step, or the order confirmation | `ecommerce.cart.mutate` |
| POST | `/checkout/contact` | `checkout.contact` | `CheckoutController@contact` (`CheckoutContactRequest`) | Next step | `ecommerce.cart.mutate` |
| POST | `/checkout/address` | `checkout.address` | `CheckoutController@address` (`CheckoutAddressRequest`) | Next step | `ecommerce.cart.mutate` |
| POST | `/checkout/shipping-rate` | `checkout.shipping-rate` | `CheckoutController@chooseRate` (`CheckoutShippingRequest`) | The shipping step again, with the rate chosen | `ecommerce.cart.mutate` |
| POST | `/checkout/shipping` | `checkout.shipping` | `CheckoutController@shipping` (`CheckoutShippingRequest`) | Next step | `ecommerce.cart.mutate` |
| POST | `/checkout/steps/{step}` | `checkout.step` | `CheckoutController@stepCompleted` | Next step | |
| POST | `/checkout/review` | `checkout.review` | `CheckoutController@review` (`CheckoutReviewRequest`) | Next step | `ecommerce.cart.mutate` (account email check) |
| POST | `/checkout/gateway` | `checkout.gateway` | `CheckoutController@gateway` (`CheckoutGatewayRequest`) | The payment step, with the payment set up | `ecommerce.cart.mutate` |
| POST | `/checkout/payment/confirmed` | `checkout.payment.confirmed` | `CheckoutController@paymentConfirmed` (`CheckoutPaymentRequest`) | The order confirmation, or the payment step with errors | `ecommerce.checkout.finalize` |
| POST | `/checkout/payment/failed` | `checkout.payment.failed` | `CheckoutController@paymentFailed` | The payment step | `ecommerce.cart.mutate` |
| POST | `/checkout/payment/payable` | `checkout.payment.payable` | `CheckoutController@payable` (`CheckoutPaymentRequest`) | Private JSON: `{ payable: bool }` | `ecommerce.cart.mutate` |
| POST | `/checkout/place` | `checkout.place` | `CheckoutController@place` (`CheckoutPaymentRequest`) | The order confirmation, or the checkout with errors | `ecommerce.checkout.finalize` |

- Every POST except `checkout.payment.payable` answers a private redirect: to where the flow sends the shopper (the order confirmation, or the cart), else to the checkout on the step to show (`?step=`), with the errors and the input except `password`. The checkout page reads `?step=`.
- `checkout.contact` takes `email` and `marketing_consent`.
- `checkout.address` takes `shipping` and `billing` (address fields), `billing_same_as_shipping` (`true` when left out), `saved_shipping` and `saved_billing` (address book ids), and `save_to_address_book`. Errors are keyed like `shipping.city`.
- `checkout.shipping-rate` and `checkout.shipping` take `rate`, a rate id.
- `{step}` is a step a satellite added through `ap.ecommerceStorefrontInertia.checkout.steps` (`[a-z0-9][a-z0-9_\-]{0,63}`). It counts only when the shopper could reach it, and a step with a `complete` callable is asked on the server instead.
- `checkout.review` takes `note`, `accept_terms`, `create_account` and `password`.
- `checkout.gateway` takes `gateway`, a gateway key.
- `checkout.payment.confirmed` takes the payment driver's `reference` and the one-time action `token` from the page's props; `checkout.place` takes the `token`. The token stops a repeated submit from placing a second order.
- `checkout.payment.payable` takes `reference` and answers whether that payment session still pays for the order, so a driver doesn't charge a total that changed in another tab. Over the limit, it answers `429` with `{ payable: false, toasts }`.
- `checkout.return` is where redirect gateways send the shopper back. It reads `?reference=` (or Stripe's `?payment_intent=`). A payment that isn't confirmed, or doesn't belong to the checkout, goes back to the payment step with a warning toast. A payment confirmed for an earlier total is recorded as stranded (`ap.ecommerceStorefrontInertia.checkout.paymentMismatch`) and the checkout stays locked.

See [Checkout](../checkout.md) and [Payment drivers](../checkout/payment-drivers.md).

## Orders

| Method | Path | Name | Action | Response | Limit |
| --- | --- | --- | --- | --- | --- |
| GET | `/orders/{order}/confirmation` | `confirmation` | `OrderController@confirmation` | Private page `Order/Confirmation` | |
| GET | `/order-lookup` | `lookup` | `OrderLookupController@show` | Private page `Order/Lookup` | |
| POST | `/order-lookup` | `lookup.find` | `OrderLookupController@find` (`OrderLookupRequest`) | A private redirect to `order-view` with a fresh signed token, or back to the lookup page with the failure | `ecommerce.lookup.attempt` |
| GET | `/order/{token}` | `order-view` | `OrderController@view` | Private page `Account/OrderShow` | |

- `{order}` is the order id. The signed-in owner sees their order; anyone else needs the signed `?token=` the engine gives a guest's order. Without either it is a `404`.
- `lookup.find` takes `email` and `order_number`. The failure (`message`, and `notFound` when no order matched) is flashed to the lookup page's `failure` prop, as are the engine's lockout and the rate limit's wait. The token lasts `order_lookup.link_ttl_minutes`.
- `{token}` is the engine's signed order-view token, `{id}-{expiry}-{hmac}`. A malformed, changed or expired token is a `404`. The signed-in owner sees the order as in their account; anyone else sees it read only. The engine's `checkout.order_view_url` points here; see [Configuration](configuration.md#settings-that-live-elsewhere).

See [Orders](../usage/orders.md).

## Visual-editor blocks

| Method | Path | Name | Action | Response | Limit |
| --- | --- | --- | --- | --- | --- |
| GET | `/blocks/props` | `blocks.props` | `BlockPropsController@show` | Private JSON: `{ block }`, the block's presentation | |

It reads `name` (an `artisanpack-commerce/*` block name), `attributes` (a JSON object of up to 4096 bytes; anything else counts as none) and `product` (a product id, for blocks that show the current product). An unknown block, or blocks being off, is a `404`. Interactive blocks rendered from saved content without a template's props fetch their props here. See [Blocks](../visual-editor/blocks.md).

## Account

Every account route needs a signed-in user (`auth` in `account.middleware`). Account pages are private, and each gets the `shell` prop with the account menu. Records that aren't the shopper's are a `404`.

| Method | Path | Name | Action | Response | Limit |
| --- | --- | --- | --- | --- | --- |
| GET | `/` | `dashboard` | `Account\DashboardController@show` | Page `Account/Dashboard` | |
| GET | `/orders` | `orders.index` | `Account\OrderController@index` | Page `Account/Orders` | |
| GET | `/orders/{order}` | `orders.show` | `Account\OrderController@show` | Page `Account/OrderShow` | |
| POST | `/orders/{order}/buy-again` | `orders.buy-again` | `Account\OrderController@buyAgain` | Back with a toast, opening the cart drawer | `ecommerce.cart.mutate` |
| GET | `/addresses` | `addresses` | `Account\AddressController@index` | Page `Account/Addresses` | |
| POST | `/addresses` | `addresses.store` | `Account\AddressController@store` (`SaveAddressRequest`) | Back with a toast | `ecommerce.cart.mutate` |
| PATCH | `/addresses/{address}` | `addresses.update` | `Account\AddressController@update` (`SaveAddressRequest`) | Back with a toast | `ecommerce.cart.mutate` |
| DELETE | `/addresses/{address}` | `addresses.destroy` | `Account\AddressController@destroy` | Back with a toast | `ecommerce.cart.mutate` |
| POST | `/addresses/{address}/default` | `addresses.default` | `Account\AddressController@makeDefault` (`MakeDefaultAddressRequest`) | Back with a toast | `ecommerce.cart.mutate` |
| GET | `/downloads` | `downloads` | `Account\DownloadController@index` | Page `Account/Downloads` | |
| POST | `/downloads/{download}/link` | `downloads.link` | `Account\DownloadController@link` | An Inertia location visit to a fresh signed file link (private), or back with a warning toast | |
| GET | `/downloads/{download}` | `downloads.file` | `Account\DownloadController@file` | The file as an attachment (private), spending a download | |
| GET | `/downloads/{download}/stream` | `downloads.stream` | `Account\DownloadController@stream` | The file for the browser's player (private, byte-range aware). The first request of a stream spends a download. | |
| GET | `/profile` | `profile` | `Account\ProfileController@show` | Page `Account/Profile` | |
| PATCH | `/profile` | `profile.update` | `Account\ProfileController@update` (`UpdateProfileRequest`) | Back with a toast | `ecommerce.cart.mutate` |
| PATCH | `/profile/preferences` | `profile.preferences` | `Account\ProfileController@preferences` (`UpdatePreferencesRequest`) | Back with a toast | `ecommerce.cart.mutate` |
| GET | `/claim` | `claim` | `Account\ClaimController@show` | Page `Account/Claim` | |
| POST | `/claim` | `claim.store` | `Account\ClaimController@store` (`ClaimOrdersRequest`) | Back. The result is flashed to the claim page's `claimed` or `failure` prop. | `ecommerce.claim.attempt` |

- `{order}`, `{address}` and `{download}` are numeric ids.
- `orders.index` reads `?status=` (`open`, `completed` or `cancelled`) and `?page=`, 10 orders a page.
- `orders.buy-again` adds the order's lines that can still be bought, skipping free gifts. Lines the engine refuses are named in a warning toast; when none can be added, it shows an error toast.
- `addresses.store` and `addresses.update` take the address form's fields, `label` (up to 120 characters), `is_default_shipping` and `is_default_billing`. Errors are keyed by field (`city`, `label`); the engine's other errors go in one error toast. A shopper whose email isn't verified can't create the customer record an address needs, and is told so.
- `addresses.default` takes `type`: `shipping` or `billing`.
- `downloads` pages its files with `?downloads=` and its license keys with `?licenses=`, 20 a page.
- `downloads.link` signs a link that lasts 10 minutes (240 minutes for a streaming-only file, on the stream route), and sends the browser there. An expired or used-up download goes back with a warning toast.
- `downloads.file` and `downloads.stream` need a valid temporary signature. A prefetch (`Purpose` or `Sec-Purpose: prefetch`) gets an empty `204` and spends no download. An unavailable file sends `downloads.file` back to the downloads page with a warning toast; `downloads.stream` answers the engine's status code.
- `profile.update` must send all four fields, `first_name`, `last_name`, `phone` and `accepts_marketing`, even when empty. Turning `accepts_marketing` off also turns marketing off on every notification channel.
- `profile.preferences` takes `preferences[{channel}][{category}]` booleans. Order and account messages can't be turned off, and marketing stays off without `accepts_marketing`.
- `claim.store` takes `order_number` and `postal_code`. See `account.claim_requires_verified_email` in [Configuration](configuration.md#customer-account-routes).

See [Customer account](../usage/customer-account.md).

## Publish tags

| Tag | Publishes | To |
| --- | --- | --- |
| `ecommerce-storefront-inertia-config` | The config file | `config/artisanpack/ecommerce-storefront-inertia.php` |
| `ecommerce-storefront-inertia-views` | The root view and its partials | `resources/views/vendor/ecommerce-storefront-inertia` |
| `ecommerce-storefront-inertia-lang` | The translation catalogues | `lang/vendor/ecommerce-storefront` |

```bash
php artisan vendor:publish --tag=ecommerce-storefront-inertia-views
```

The install command publishes the first two for you; see [Artisan commands](commands.md).
