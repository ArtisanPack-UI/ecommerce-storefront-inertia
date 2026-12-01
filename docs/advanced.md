---
title: Advanced
menu_order: 80
meta_description: How a storefront request flows, its middleware and rate limits, one-time action tokens, routing pages yourself, testing your app, and performance.
---

# Advanced

How the storefront works inside, and what to know when you test or tune an app that runs it. The Artisan commands are in [Commands](reference/commands.md). Running the package's own test suites is covered in `CONTRIBUTING.md`.

## How a request flows

```text
GET  Route → Controller action
              → presenter                         (reads: engine queries, prices, stock)
              → Inertia::render( Pages::… , props )   or PrivatePages::render()
                  → root view + ecommerceStorefront shared prop
                      → React or Vue page

POST Route → Form request (validate)
              → engine service, under a rate limit (writes)
              → Toasts::success( … )
              → back()  → the GET above, with the toast and any errors
```

- **Every page is a controller action** that renders one Inertia page by name. There are no closures in the routes, so `php artisan route:cache` works.
- **Reads go through presenters.** The classes in `src/Inertia/Presenters/` build each page's props from the engine's queries and services. Money is formatted and HTML made safe on the server, so the pages only draw.
- **Writes go through form requests and engine services.** A form request validates; the controller calls the engine, under the engine's rate limit, then queues a toast and redirects back. The engine's refusals become field errors, so they arrive in the page's `errors` prop. The storefront owns no tables.
- **Parts of a page load on demand.** Related products are a deferred prop, the cart drawer is an optional prop, and header search suggestions, shipping quotes, address formats, recently viewed products, block props and the payable check are JSON routes.
- **Private pages stay private.** Cart, checkout, order, lookup and account responses are sent with `Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow` and `Referrer-Policy: same-origin`, and their history state is encrypted. See [Orders](usage/orders.md#private-pages-and-browser-history).

Every route is listed in [Routes](reference/routes.md).

## Middleware

Every storefront route runs `storefront.middleware` (`web` by default), and every account route runs `account.middleware` (`web` and `auth`). After them, both run `HandleStorefrontInertiaRequests` (alias `ecommerce-storefront.inertia`), which:

- sets the storefront's root view (`inertia.root_view`);
- shares the `ecommerceStorefront` prop and the optional `ecommerceStorefrontCart` prop.

It's added last, so it runs after any Inertia middleware in your `web` group: the storefront's root view wins, and your own shared props are kept. `StorefrontRoutes::middleware( $group )` returns the full list for a group, for routes of your own that should behave like the storefront's.

The `downloads.file` route also runs `RedirectInvalidDownloadSignature`, which sends an expired or altered link back to the downloads page with a toast. `downloads.stream` runs Laravel's `ValidateSignature`.

## Rate limits

Shopper actions run through the engine's rate-limit policies, in the same buckets the REST API and the Livewire storefront use, so switching surfaces doesn't reset them. They count against the shopper's cart, or the signed-in customer, or the IP when there is neither. Over the limit, the action doesn't run, and a "Slow down" toast says how long to wait.

| Policy | Covers |
| --- | --- |
| `ecommerce.cart.mutate` | Adding, changing and removing cart lines, undo, removing a coupon, shipping quotes and choosing a rate, switching currency, the cart merge choice, checking or confirming a payment with the gateway, the payable check and the return route. Also **Buy again**, the address book and profile saves in the account, and the account check at checkout's review step: the engine has no account write policy yet, so these share the shopper-write policy. |
| `ecommerce.coupon.attempt` | Applying a coupon |
| `ecommerce.checkout.finalize` | Placing an order |
| `ecommerce.review.submit` | Submitting a review |
| `ecommerce.backInStock.subscribe` | Signing up for a back-in-stock email |
| `ecommerce.lookup.attempt` | Guest order lookup |
| `ecommerce.claim.attempt` | Claiming a guest order |
| `ecommerce.catalog.read` | The search page and header search suggestions |

The limits are engine settings (`artisanpack.ecommerce.rate_limits`). Your own actions can use the same helper:

```php
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;

$cart = StorefrontRateLimits::attempt(
	'ecommerce.cart.mutate',
	fn () => app( StorefrontCartService::class )->changeCurrency( $cart, $code ),
	retryAfter: $retryAfter,
);

if ( null !== $retryAfter ) {
	return back();
}
```

Over the limit, `attempt()` doesn't run the callback, sets `$retryAfter` to the seconds to wait, and queues the "Slow down" toast.

## One-time action tokens

Placing an order carries a one-time action token, so a double click, a repeated confirmation or a retried request places one order. `ArtisanPackUI\EcommerceStorefrontInertia\Support\ActionGuard` is the Inertia counterpart of the Livewire storefront's `WithActionToken`, and you can use it for money-moving writes of your own:

1. The presenter mints a token for the page with `ActionGuard::issue( $context, $action, $subject )`. The token is bound to the shopper (their user id, or the session id for a guest), the context, the action and an optional subject (a model or a scalar).
2. The client posts it back with the write.
3. The controller wraps the write in `ActionGuard::run()`.

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;

$result = ActionGuard::run(
	(string) $request->input( 'token' ),
	'gift-cards',
	'redeem',
	fn (): array => $giftCards->redeem( $cart, $code ),
	$cart,
);

if ( null === $result ) {
	return back();
}

Toasts::success( __( 'Gift card applied.' ) );

return back();
```

`run()` runs the write once per token, through the engine's `IdempotentAction`, and replays its stored result for a repeat. So the write's result must be something the engine can store: `null`, a scalar, an array, or Eloquent models and collections (stored as references and fetched again on replay). `run()` returns `null` without running anything when:

- the token is invalid, for another shopper or subject, or older than 12 hours (`ActionTokens::TTL_SECONDS`): it queues "This page has expired. Reload the page and try again.";
- a repeat arrives while the first is still running: it queues "Still working on it."

A write that throws isn't stored, so it can be retried with the same token.

> **Warning:** The token stops a double submit or a replayed request from running the write twice. It doesn't make a retry after a failed write safe. When a write completes an external effect (a gateway charge) and then throws, a retry can repeat the effect. Make such writes atomic, or idempotent at the provider.

## Registering routes yourself

Set `storefront.routes_enabled` to `false` and register the routes in your own route file. This turns off the account routes too. `routes/storefront.php` and `routes/account.php` in the package are the reference. Keep:

- the route names under `storefront.route_name_prefix` and `account.route_name_prefix`, since links, props and redirects look them up with `StorefrontRoutes`;
- `StorefrontRoutes::middleware()` (or your middleware followed by `HandleStorefrontInertiaRequests`) on every route;
- the package's controller actions, so pages get their props and page names.

A route you leave out drops its links: the storefront checks `StorefrontRoutes::has()` before linking, so a missing route reads as `null` in the props rather than an error. With the routes off, the storefront doesn't set the engine's `checkout.order_view_url`, so set it yourself (see [Orders](usage/orders.md#links-in-guest-emails)). The middleware alias is still registered. When the routes are cached, the package doesn't register them again.

## Running beside the Livewire storefront

For a migration, or to compare the two, both storefronts can run in one app. Give each its own `route_prefix` and `route_name_prefix`, for the storefront and the account groups. See [Beside Livewire](installation/beside-livewire.md).

The two share the engine, the translations folder (`lang/vendor/ecommerce-storefront`) and the checkout's session keys (`ecommerce-storefront.checkout.*`). Don't let one shopper's session check out through both at once.

## Testing your app with the storefront

Storefront pages are ordinary Inertia responses, so test them with Laravel's HTTP tests and Inertia's `assertInertia()`. In the test environment:

- the engine's tables need to exist (use `RefreshDatabase`);
- there should be no Vite build: call `$this->withoutVite()`, because the root view loads the storefront's entry;
- the page components live in `node_modules`, so pass `false` as `component()`'s second argument (or set `inertia.testing.ensure_pages_exist` to `false`) so Inertia doesn't look for the page file.

```php
// tests/Feature/ShopTest.php
use App\Models\User;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use ArtisanPackUI\EcommerceStorefrontInertia\Testing\DemoStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses( RefreshDatabase::class );

beforeEach( function (): void {
	$this->withoutVite();
} );

it( 'lists the catalog', function (): void {
	DemoStore::seed();

	$this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
		->assertOk()
		->assertInertia( fn ( Assert $page ) => $page
			->component( Pages::CATALOG_INDEX, false )
			->has( 'listing' )
			->where( 'ecommerceStorefront.locale', 'en' ) );
} );

it( 'keeps the cart private', function (): void {
	$this->get( route( 'artisanpack.ecommerce.storefront.cart' ) )
		->assertOk()
		->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' );
} );

it( 'sends guests to sign in for their account', function (): void {
	$this->get( route( 'artisanpack.ecommerce.account.dashboard' ) )
		->assertRedirect();
} );

it( 'shows the account to a signed-in shopper', function (): void {
	$this->actingAs( User::factory()->create() )
		->get( route( 'artisanpack.ecommerce.account.dashboard' ) )
		->assertOk()
		->assertInertia( fn ( Assert $page ) => $page
			->component( Pages::ACCOUNT_DASHBOARD, false )
			->has( 'shell.entries' ) );
} );
```

To check the toast a write queued, assert on the session before it is pulled: `->assertSessionHas( Toasts::SESSION_KEY )`. After a redirect has been followed, the toasts are in the page's `ecommerceStorefront.toasts` prop instead.

When your tests define the engine's rate limiters, many writes in one test can hit a limit; clear it with `RateLimiter::clear()` or raise it in the test environment. Checkout tests need a payment gateway; register a fake one with the engine's `PaymentGatewayRegistry`, and a matching driver with `PaymentDriverRegistry`.

## The demo store

`ArtisanPackUI\EcommerceStorefrontInertia\Testing\DemoStore::seed()` runs the engine's `ecommerce:seed-demo` with a fixed size and seed (12 products, 5 orders, seed 44), so every run produces the same rows. It is the store ecommerce-storefront-livewire's browser suite uses, and the package's feature tests, the React and Vue stories and the cross-stack parity checks seed it too, so a page shows the same products in every stack.

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Testing\DemoStore;

DemoStore::seed();              // into an empty store
DemoStore::seed( fresh: true ); // empty the engine's tables first
```

It throws a `RuntimeException` with the seeder's output when the seeder fails. The options it passes are in `DemoStore::OPTIONS`, and they include `--force`, so only call it against a development or test database. To try the storefront by hand with more data, run the engine's seeder yourself:

```bash
php artisan ecommerce:seed-demo
```

## Performance

The storefront is built to stay fast with thousands of products and deep category trees.

### Queries

Listings (catalog, category, tag, search, product grids, related products, recently viewed, the cart and the cart drawer) load what their cards need in a fixed number of queries, however many products a page shows: the gallery and the engine's display data (prices, stock rows, variants with theirs). A variable product page runs the same queries for 2 variants or 20.

Card images from `artisanpack-ui/media-library` are looked up in one query per page too: listings preload them before building the cards. Without the media library, preloading does nothing. When you build your own listing, eager-load the same relations and preload the images:

```php
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductCardPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;

$products = Product::query()->storefrontVisible()->with( ProductCardPresenter::relations() )->paginate( 24 );

ProductImages::preloadCards( $products );

// Category tiles, or anything else with a media id:
ProductImages::preload( $categories->pluck( 'image_media_id' ) );
```

### Caching

Catalog filter counts, category grid counts, attribute labels and swatches, and search facet counts are cached for `performance.cache_ttl` seconds (600 by default), tagged `ecommerce-storefront` on stores that support tags (`Support\StorefrontCache`). The category tree itself is cached by the engine's `CategoryTree`. On stores with locks, one request recomputes a missing entry while the others wait for it, so a flush doesn't send every shopper to the database at once.

The cache is cleared when:

- a product is saved, deleted, published or unpublished;
- a category, tag, price, attribute, attribute value or variant is saved or deleted;
- a product runs out of stock or comes back into stock.

An ordinary sale doesn't clear it: only stock going to or from none does. The engine fires no hook when a product's categories or tags are re-synced (`ProductService::setCategories()` and `setTags()`), so counts can lag behind those changes for up to `performance.cache_ttl` seconds. `StorefrontCache::flush()` clears it by hand.

Set `performance.cache_ttl` to `0` to turn the cache off. Do this if an `ap.ecommerce.product.listQuery` filter shows different shoppers different products (per customer group, for example), since the counts are shared.

### Props that load later

- **Related products, upsells and cross-sells** are a deferred prop (`relatedProducts`, group `related`), so the product and cart pages render without waiting for them.
- **The cart drawer's lines** are an optional prop (`ecommerceStorefrontCart`), sent only when the drawer asks for them with a partial reload, or right after an add that opens it. Pages don't pay for the cart's lines and images on every load. The header count is always up to date.
- **Reviews** load with the product page, so links to `#reviews` land on them.

Keep `ap.ecommerceStorefrontInertia.sharedProps` callbacks cheap: they run on every storefront response.

### Images

With `artisanpack-ui/media-library` installed, images carry a `srcset` built from its `medium` and `large` image sizes and a `sizes` hint for where they are shown (cards, gallery, category tiles, cart and search thumbnails). The lightbox and zoom use the `full` size. The storefront registers no image sizes of its own; change the widths with the media library's `image_sizes` config. Every image has `width` and `height`, from the media item when it is known and from the box it fills otherwise, so the page doesn't shift as images load.

### Translations

`Translations::catalogue()` keeps each locale's catalog in memory for the life of the PHP process. Under Octane or another long-running worker, call `Translations::flush()` after changing translation files, or restart the workers.

### Malformed URLs

A catalog, category, tag, search or product URL with a malformed query string (`?per_page=abc`, `?sort[]=x`, `?variant=abc`) renders the page with the bad values dropped, instead of failing with a server error.

### Caching routes and config

Cache your routes and config in production as usual. The storefront's routes are all controller actions.
