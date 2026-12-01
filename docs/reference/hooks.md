---
title: Hooks
menu_order: 20
meta_description: Every server filter and action the Inertia ecommerce storefront fires, its client hooks, and the hooks from other packages it uses.
---

# Hooks

Every filter and action the storefront fires on the server, the client hooks the React and Vue storefronts fire, and the hooks from other packages the storefront uses.

Register server hooks with `addFilter()` and `addAction()` from `artisanpack-ui/hooks`, usually in a service provider's `boot()`. A filter gets the value first and must return a value of the same shape; every other argument is passed too, so declare only the ones you need. A filter that returns the wrong type is ignored, and the storefront's own value is used. Register client hooks with `addAction()` and `addFilter()` from `@artisanpack-ui/hooks-js`; the names are in `HOOKS` from `@artisanpack-ui/ecommerce-storefront-core`.

The server hooks keep ecommerce-storefront-livewire's names, with the `ap.ecommerceStorefrontInertia.` prefix instead of `ap.ecommerceStorefrontLivewire.`. Where a Livewire hook takes a view name or a Livewire component, the Inertia hook takes a client component key, rendered from one of the client registries handed to `HOOKS.register`. Every hook here is **Since:** 1.0.0.

## Server filters

### Layout and shared props

| Filter | Arguments | Return | Applied when | Docs |
| --- | --- | --- | --- | --- |
| `ap.ecommerceStorefrontInertia.sharedProps` (`SharedProps::FILTER`) | `array $props`, `Request $request` | The `ecommerceStorefront` shared prop | Every storefront page response | [Shared props](../frontend/shared-props.md) |
| `ap.ecommerceStorefrontInertia.layout.viteEntries` | `array $entries` (Vite entry paths, starting with `inertia.entry`) | Vite entry paths. Empty and non-string entries are dropped. | Rendering the root view | [Root view](../frontend/root-view.md) |
| `ap.ecommerceStorefrontInertia.layout.navigation` | `array $links` (each `label`, `url`, `current`) | Links. Incomplete links and unsafe URLs are dropped. | Building the header's store navigation ("Shop all" and the first `storefront.nav_categories` top-level categories) | [Extending](../extending.md) |
| `ap.ecommerceStorefrontInertia.layout.footerLinks` | `array $columns` (key => `[ 'title' => string, 'links' => [ [ 'label', 'url' ], … ] ]`: `shop`, `help`, `account`) | Columns. Empty columns, incomplete links and unsafe URLs are dropped. | Building the footer | [Extending](../extending.md) |
| `ap.ecommerceStorefrontInertia.header.actions` (`LayoutPresenter::HEADER_ACTIONS_FILTER`) | `array $actions` (key => client component key; default `currency`, `account`, `cart`) | Actions, in order. A component key must match `[A-Za-z0-9][A-Za-z0-9._-]*`. | Building the layout props (every page) | [Extending](../extending.md) |

### Catalog

| Filter | Arguments | Return | Applied when | Docs |
| --- | --- | --- | --- | --- |
| `ap.ecommerceStorefrontInertia.catalog.productCard` (`ProductCardPresenter::FILTER`) | `array $card` (`id`, `name`, `url`, `image`, `category`, `price` as a `DisplayPrice`, `stock` as a `StockStatus`, `rating`, `reviews`, `reviews_url`, `quick_add`, `badges`, `actions`, `heading_level`), `Product $product` | The card. A value of the wrong type falls back to the default. `badges` are extra labels on the image; `actions` are `productCardActions` client keys. | Presenting every product card: listings, grids, related products, search, blocks | [Below](#add-a-button-to-every-product-card) |
| `ap.ecommerceStorefrontInertia.catalog.sorts` | `array $sorts` (sort key => label) | Sort options. Keys must be engine sorts (`CatalogQuery::SORTS`); `relevance` is offered on the search page only. | Building a listing's sort menu | [Usage: pages](../usage/pages.md) |
| `ap.ecommerceStorefrontInertia.catalog.filters` | `array $filters` (key => definition), `array $context` (`category`, `tag`, `featured`, and `search`, the term, on the search page) | Filter groups | Building the catalog, category, tag and search filters | [Below](#add-a-catalog-filter) |

### Product page

| Filter | Arguments | Return | Applied when | Docs |
| --- | --- | --- | --- | --- |
| `ap.ecommerceStorefrontInertia.product.sections` | `array $sections` (key => `[ 'component' => string, 'position' => int, 'params' => array ]`; defaults `reviews` 10, `upsells` 20, `related` 30), `Product $product` | Sections. `component` is a `productSections` client key and `params` its props. A section without a component is dropped; a missing position is 100. | Building the product page | [Extending](../extending.md) |
| `ap.ecommerceStorefrontInertia.product.highlights` | `array $highlights` (each `icon`, `title`, optional `description`), `Product $product` | Highlights. Entries without a title are dropped; an icon that isn't lower-case letters, digits and dashes becomes `info`. The default is "Free shipping over …" when `cart.free_shipping_threshold` is set. | Building the list under the purchase form | [Extending](../extending.md) |
| `ap.ecommerceStorefrontInertia.product.shippingReturns` | `string $html` (empty), `Product $product` | HTML, cleaned with the storefront's `kses()` allow list before it is sent. Empty hides the "Shipping & returns" section. | Building the product page | [Extending](../extending.md) |
| `ap.ecommerceStorefrontInertia.product.soldOut` | `?string $component` (`sold-out`), `Product $product`, `?ProductVariant $variant` | A `productSections` client key, or `null` for no notice | Presenting a sold-out product or variant. The default notice is left out while the purchase form offers its own "Notify me" signup. | [Extending](../extending.md) |
| `ap.ecommerceStorefrontInertia.product.addToCartActions` | `array $actions` (empty), `Product $product` | `addToCartActions` client keys, such as a wishlist button. Keys must match `[A-Za-z0-9_.:-]+`. | Presenting every purchase form | [Extending](../extending.md) |
| `ap.ecommerceStorefrontInertia.product.backInStockEnabled` | `bool $enabled` (`true`), `Product $product` | `bool`. `false` drops the "Notify me" signup, leaving the disabled button and its reason. | Presenting a sold-out product's purchase form, and the back-in-stock signup route. Only with an engine that has `BackInStockService` (1.4+). | [Extending](../extending.md) |
| `ap.ecommerceStorefrontInertia.recentlyViewed.productIds` | `array $ids` (empty), `int $limit`, `?Customer $customer`, `?Product $product` (the product being viewed) | Product ids, most recent first. Answered by ecommerce-recently-viewed. The viewed product and ids that aren't positive are dropped. | Building the recently viewed row | [Extending](../extending.md) |

### Cart and checkout

| Filter | Arguments | Return | Applied when | Docs |
| --- | --- | --- | --- | --- |
| `ap.ecommerceStorefrontInertia.cart.sections` (`CartPagePresenter::SECTIONS_FILTER`) | `array $sections` (key => `[ 'component', 'position', 'params' ]`; default `cross-sells`, component `related-products`, position 10), `?Cart $cart` | Sections. `component` is a `cartSections` client key and `params` its props (plain values only). | Building the cart page | [Cart](../usage/cart.md) |
| `ap.ecommerceStorefrontInertia.checkout.steps` | `array $steps` (key => `[ 'label', 'component' => null ]`, the core steps), `Cart $cart` | Steps. Add one with `label`, `component` (a `checkoutSteps` client key), optional `before` and optional `complete`. | Building the checkout's steps (every checkout page and submit) | [Below](#add-a-checkout-step) |
| `ap.ecommerceStorefrontInertia.checkout.paymentMethod` | `array $details` (`[ 'description' => null, 'icon' => null ]`), `string $key` (the gateway's key), `string $label` (its name) | `description` (a line under the name) and `icon` (an icon name). An empty or non-string value isn't shown. | Building each gateway's card on the payment step | [Payment drivers](../checkout/payment-drivers.md) |

### Orders and addresses

| Filter | Arguments | Return | Applied when | Docs |
| --- | --- | --- | --- | --- |
| `ap.ecommerceStorefrontInertia.order.statusLabel` | `string $label`, `Order $order` | A non-empty label; anything else keeps the default | Showing an order's status to the shopper (confirmation, order view, account) | [Below](#rename-an-order-status) |
| `ap.ecommerceStorefrontInertia.address.regions` | `array $regions` (country => code => name) | Regions. A country listed here gets a select. | Building a country's address format | [Localization](../localization.md) |
| `ap.ecommerceStorefrontInertia.address.postcodeExamples` | `array $examples` (country => example) | Examples, for the "For example: …" hint | Building a country's address format | [Localization](../localization.md) |
| `ap.ecommerceStorefrontInertia.address.postcodePatterns` | `array $patterns` (country => PCRE pattern) | Patterns. A country with one requires a postcode in that format; an invalid pattern is ignored. | Building an address format and validating an address | [Localization](../localization.md) |

### Search engines

| Filter | Arguments | Return | Applied when | Docs |
| --- | --- | --- | --- | --- |
| `ap.ecommerceStorefrontInertia.seo.meta` | `array $meta` (`title`, `description`, `canonical`, `robots`, `image`, `type`), `?string $page`, `?Model $subject` (the product, category or tag) | The tags. Keys you leave out keep their value; set one to `null` to drop it. Unsafe URLs are dropped, and descriptions are cut to 160 characters. | Rendering a page's head tags and the `seo` prop | [SEO](../seo.md) |
| `ap.ecommerceStorefrontInertia.seo.schema` | `array $schemas` (JSON-LD entries: `Product`, `BreadcrumbList`, …), `?string $page`, `?Model $subject` | JSON-LD entries. Anything that isn't a non-empty array is dropped. | Rendering a page's JSON-LD, or handing it to `artisanpack-ui/seo`'s schema collector | [SEO](../seo.md) |

`$page` is `product`, `category`, `tag`, `catalog`, `search`, `cart`, `checkout`, `confirmation`, `lookup`, `order-view` or `account`.

### Visual editor

These run only when visual-editor is installed and `visual_editor.blocks` is on.

| Filter | Arguments | Return | Applied when | Docs |
| --- | --- | --- | --- | --- |
| `ap.ecommerceStorefrontInertia.blocks` | `array $classes` (`StorefrontBlock` class names; the 12 core blocks) | Block classes. Anything that isn't a `StorefrontBlock` subclass is skipped. | Registering the commerce blocks, and finding one to present | [Blocks](../visual-editor/blocks.md) |
| `ap.ecommerceStorefrontInertia.patterns` | `array $patterns` (slug => `title`, `description`, `content`) | Patterns. Entries without a title or content, or with an invalid slug, are dropped. | Offering the block patterns to the editor | [Visual editor](../visual-editor.md) |
| `ap.ecommerceStorefrontInertia.templates` | `array $templates` (slug => `title`, `description`, `content`) | Templates, dropped as patterns are | Offering the default templates to the site editor (`visual_editor.templates` on) | [Templates](../visual-editor/templates.md) |

A page looks for templates most specific first: `single-product-{slug}` → `single-product-{type}` → `single-product`; `product-category-{slug}` → `product-category` → `product-archive`; `product-tag-{slug}` → `product-tag` → `product-archive`. The catalog, cart, checkout and search pages use `product-archive`, `cart`, `checkout` and `search-results`.

## Server actions

| Action | Arguments | Fired when | Use |
| --- | --- | --- | --- |
| `ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder` | `Cart $cart`, `array $context` (`customer_note`, `ip_address`, `user_agent`, each left out when empty) | Just before the engine first places the order from the cart: when the shopper confirms the payment, or presses "Place order" when nothing is due. Every added checkout step is checked again first. Not fired when the engine resumes the payment of an order already placed. | Throw a `CartOperationException` to stop the order with its message; any other exception stops it with a generic error. |
| `ap.ecommerceStorefrontInertia.checkout.paymentMismatch` | `Cart $cart`, `string $gatewayKey`, `string $reference`, `PaymentSession $session` | The gateway confirmed a payment that can't place the order: it was made for an earlier cart total, or for a payment session the cart has since replaced (another tab, a reload). Fires once per payment, from the checkout or the `checkout.return` route; the payment is also reported. | Alert staff, refund, or place the order by hand. The shopper is told to contact the store, never to pay again, and the checkout won't set up another payment for that cart. |
| `ap.ecommerceStorefrontInertia.checkout.marketingConsentPending` | `Order $order`, `Customer $customer` | A guest ticked the marketing checkbox with the email of a customer record that already existed and hadn't opted in. The customer's `accepts_marketing` is left alone, since the email isn't verified, and the order's `marketing_consent` meta has `applied: false`. | Send a confirmation (double opt-in) email. |

See [Guest checkout](../checkout/guest-checkout.md) and [Payment drivers](../checkout/payment-drivers.md).

## Client hooks

The React and Vue storefronts fire these with `@artisanpack-ui/hooks-js`. The names are properties of `HOOKS`, and all start with `CLIENT_HOOK_PREFIX` (`ap.ecommerceStorefront.`).

| Hook | Constant | Type | Arguments | Return | Fired when | Docs |
| --- | --- | --- | --- | --- | --- | --- |
| `ap.ecommerceStorefront.register` | `HOOKS.register` | Action | `registries: EcommerceStorefrontRegistries` (`productForms`, `paymentDrivers`, `headerActions`, `productCardActions`, `addToCartActions`, `productSections`, `cartSections`, `checkoutSteps`) | None | Once, before the first storefront page renders | [Extending](../extending.md) |
| `ap.ecommerceStorefront.pageProps` | `HOOKS.pageProps` | Filter | `props` (the page's props), `pageName: string` (such as `EcommerceStorefront/Product/Show`) | The props | Before every storefront page renders | [Extending](../extending.md) |
| `ap.ecommerceStorefront.toast` | `HOOKS.toast` | Filter | `toast: StorefrontToast` (`title`, `description`, `color`, and optionally `variant`, `id`, `icon`, `action`) | The toast, or `null` to drop it | Before each toast is shown | [Toasts](../frontend/toasts.md) |

Register a component under `HOOKS.register` with the key the server names:

| Registry | Server key from |
| --- | --- |
| `productForms` | The product type (`ProductFormRegistry`) |
| `paymentDrivers` | A gateway's client `driver` (`PaymentDriverRegistry`, `payments.drivers`) |
| `headerActions` | `ap.ecommerceStorefrontInertia.header.actions` |
| `productCardActions` | A card's `actions` (`ap.ecommerceStorefrontInertia.catalog.productCard`) |
| `addToCartActions` | `ap.ecommerceStorefrontInertia.product.addToCartActions` |
| `productSections` | `ap.ecommerceStorefrontInertia.product.sections` and `product.soldOut` |
| `cartSections` | `ap.ecommerceStorefrontInertia.cart.sections` |
| `checkoutSteps` | A step's `component` (`ap.ecommerceStorefrontInertia.checkout.steps`) |

## Hooks from other packages

| Hook | Owner | Type | How the storefront uses it |
| --- | --- | --- | --- |
| `ap.ecommerce.product.listQuery` | `artisanpack-ui/ecommerce` | Filter: `Builder $query`, …; returns `Builder` | The storefront subscribes and leaves products whose type package is uninstalled out of every catalog listing, product grid and database search, since their pages 404. |
| `ap.ecommerce.checkout.finalized` | `artisanpack-ui/ecommerce` | Action: `Order $order`, `Cart $cart` | The storefront subscribes and records the marketing consent given at checkout on the order (`marketing_consent` meta). May fire `checkout.marketingConsentPending`. |
| `ap.ecommerce.product.saved`, `product.deleted`, `product.published`, `product.unpublished`, `variant.saved`, `inventory.outOfStock` | `artisanpack-ui/ecommerce` | Actions | The storefront subscribes and clears its category and filter-count cache. |
| `ap.ecommerce.inventory.adjusted` | `artisanpack-ui/ecommerce` | Action: `$item`, `int $delta`, `int $onHand` | The storefront subscribes and clears the same cache when stock comes back (on hand went from none to some). |
| `ap.ecommerce.customer.orderClaimed` | `artisanpack-ui/ecommerce` | Action: `Customer $customer`, `Order $order` | **Fired** by `CreateCustomerAccount` when a guest creates an account at checkout and the order just placed is attached to it. The engine fires it for orders claimed from the account. |
| `ap.ecommerce.product.viewed` | `artisanpack-ui/ecommerce` | Action: `Product $product`, `?Customer $customer` | Fired through the engine's `ProductViews::record()` once per product page view, not on partial reloads, prefetches, same-page query visits or the load after a write. ecommerce-recently-viewed listens to it. |
| `ap.visualEditor.resources` | `artisanpack-ui/visual-editor` | Filter: `array $resources` (slug => model class) | The storefront subscribes and maps `products` to the engine's product model, unless the host mapped it. |
| `ap.visualEditor.patterns` | `artisanpack-ui/visual-editor` | Filter: `array $patterns` | The storefront subscribes and adds its patterns (after `ap.ecommerceStorefrontInertia.patterns`), keeping any with the same slug. |
| `ap.visualEditor.templates` | `artisanpack-ui/visual-editor` | Filter: `array $templates` | With `visual_editor.templates` on, the storefront subscribes and adds its templates (after `ap.ecommerceStorefrontInertia.templates`) as theme templates of the active theme, keeping any with the same slug. |

The engine's `ap.ecommerce.*` hooks are documented in the [ecommerce engine docs](https://docs.artisanpackui.dev/ecommerce/home).

## Browser events

The Livewire storefront's `ecommerce-cart-updated` and `ecommerce-cart-open` browser events have no Inertia counterpart. A write redirects back and the page reloads its props, so the cart count follows. The cart drawer opens when the layout's `cart.open` prop is `true`, which the storefront sets after an add when `cart.after_add` is `drawer`.

## Examples

### Add a button to every product card

```php
use ArtisanPackUI\Ecommerce\Models\Product;

addFilter( 'ap.ecommerceStorefrontInertia.catalog.productCard', function ( array $card, Product $product ): array {
	$card['actions'][] = 'wishlist-heart';

	return $card;
} );
```

Then register a `wishlist-heart` component in the `productCardActions` registry under `HOOKS.register`. It gets the card.

### Add a catalog filter

```php
use ArtisanPackUI\Ecommerce\Catalog\CatalogQuery;

addFilter( 'ap.ecommerceStorefrontInertia.catalog.filters', function ( array $filters, array $context ): array {
	unset( $filters['rating'] );

	$filters['material'] = [
		'type'    => 'options', // Or 'toggle'.
		'label'   => __( 'Material' ),
		'options' => [ 'wool' => __( 'Wool' ), 'linen' => __( 'Linen' ) ],
		'apply'   => fn ( CatalogQuery $query, array $values ) => $query->withAttribute( 'material', $values ),
	];

	return $filters;
} );
```

- Unset a core key (`category`, `tag`, `price`, `attributes`, `in_stock`, `on_sale`, `rating`) to remove its group. Core groups keep their type; you can change their `label`, and restrict the attribute groups with `attributes.only` (attribute keys).
- A custom group needs a key of up to 60 letters, digits, `_` or `-`, a `type` of `options` or `toggle`, a `label`, and a callable `apply`. An `options` group needs at least one option.
- A custom group's value is read from `f[{key}]` in the query string. `apply` gets the chosen option values, or `true` for a toggle.
- Custom groups are left off the search page.

### Add a checkout step

```php
use ArtisanPackUI\Ecommerce\Models\Cart;

addFilter( 'ap.ecommerceStorefrontInertia.checkout.steps', function ( array $steps, Cart $cart ): array {
	$steps['age-check'] = [
		'label'     => __( 'Date of birth' ),
		'component' => 'age-check', // The client `checkoutSteps` registry key.
		'before'    => 'payment', // Optional; `review` by default.
		'complete'  => fn ( Cart $cart ): bool => AgeChecks::passed( $cart ), // Optional.
	];

	return $steps;
} );
```

- The core steps are `contact`, `address`, `shipping` (only for carts that ship), `review` and `payment`. They can't be removed, renamed or reordered.
- `before` is `address`, `shipping`, `review` or `payment`. A skipped `shipping` means the next core step. Added steps keep the order they were added in.
- An entry without a label or component, with an invalid key, or with a `complete` that isn't callable is ignored.
- When the shopper has done the step, the component posts to the step's `completeUrl` (the `checkout.step` route). That request comes from the browser, so a step that must hold the shopper back gives `complete`: the checkout then asks it on the server, and again just before the order is placed. A step without one counts as done once it reports done, and only when the shopper could reach it.

### Rename an order status

```php
use ArtisanPackUI\Ecommerce\Models\Order;

addFilter( 'ap.ecommerceStorefrontInertia.order.statusLabel', function ( string $label, Order $order ): string {
	if ( 'processing' === $order->system_status ) {
		return __( 'Being prepared' );
	}

	return $label;
} );
```

The default labels are "Awaiting payment", "Processing", "Completed", "Cancelled", "Refunded" and "Payment failed". Other statuses show a headline-cased label.

### Alert staff about a stranded payment

```php
use ArtisanPackUI\Ecommerce\Models\Cart;
use Illuminate\Support\Facades\Log;

addAction( 'ap.ecommerceStorefrontInertia.checkout.paymentMismatch', function ( Cart $cart, string $gatewayKey, string $reference ): void {
	Log::warning( 'Stranded checkout payment', [ 'cart' => $cart->id, 'gateway' => $gatewayKey, 'reference' => $reference ] );
} );
```
