---
title: Pages
menu_order: 10
meta_description: Every storefront and account page with its path, route name and Inertia page, and what shoppers see on the catalog, search and product pages.
---

# Pages

Storefront paths are relative to `storefront.route_prefix` (`/shop` by default) and route names to `storefront.route_name_prefix` (`artisanpack.ecommerce.storefront.`), so `product` is `artisanpack.ecommerce.storefront.product`. Account paths are relative to `account.route_prefix` (`/account`) and route names to `account.route_name_prefix` (`artisanpack.ecommerce.account.`).

Page names are relative to `EcommerceStorefront/`, so `Product/Show` is the Inertia page `EcommerceStorefront/Product/Show`. The constants for them are on `ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages`. For how the React and Vue packages resolve these names, see [Frontend pages](../frontend/pages.md). For every route, including the form posts and JSON routes behind each page, see [Routes](../reference/routes.md).

## Storefront pages

| Path | Route name | Page | What it does |
| --- | --- | --- | --- |
| `/` | `catalog` | `Catalog/Index` | Every storefront-visible product, with filters, sorting and paging. |
| `/category/{path}` | `category` | `Catalog/CategoryShow` | A category: breadcrumbs, a header with sub-category chips, and the catalog scoped to it and its sub-categories. |
| `/tag/{tag}` | `tag` | `Catalog/TagShow` | A tag's name and the catalog scoped to it. |
| `/search` | `search` | `Search/Index` | Search results for `?q=`. |
| `/products/{product}` | `product` | `Product/Show` | The product page. |
| `/cart` | `cart` | `Cart/Index` | The cart page. See [Cart](cart.md). |
| `/checkout` | `checkout` | `Checkout/Index` | The checkout. See [Checkout](../checkout.md). |
| `/checkout/return` | `checkout.return` | None (redirect) | Where a payment provider sends the shopper back. See [Checkout](../checkout.md#the-return-route). |
| `/orders/{order}/confirmation` | `confirmation` | `Order/Confirmation` | The order confirmation. See [Orders](orders.md). |
| `/order-lookup` | `lookup` | `Order/Lookup` | Guest order lookup by email and order number. |
| `/order/{token}` | `order-view` | `Account/OrderShow` | A guest's order, opened with a signed order-view token. Read only. |

`{path}` is the category's slug chain (`clothing/shirts`). A chain that isn't the category's canonical one redirects there permanently (301), keeping the query string. `{product}` and `{tag}` are slugs. An unknown or hidden one is a 404, and so is a product whose type's satellite isn't installed. `{order}` is the order id.

## Account pages

| Path | Route name | Page | What it does |
| --- | --- | --- | --- |
| `/` | `dashboard` | `Account/Dashboard` | A greeting, the latest orders, default addresses, the download count, the claim prompt and links. |
| `/orders` | `orders.index` | `Account/Orders` | Order history, filtered by `?status=`. |
| `/orders/{order}` | `orders.show` | `Account/OrderShow` | One order, with **Buy again**. |
| `/addresses` | `addresses` | `Account/Addresses` | The address book. |
| `/downloads` | `downloads` | `Account/Downloads` | Downloads and license keys. |
| `/profile` | `profile` | `Account/Profile` | Name, phone, marketing consent and notification preferences. |
| `/claim` | `claim` | `Account/Claim` | Attach guest orders to the account. |

The two file routes, `downloads.file` and `downloads.stream`, send files rather than pages. See [Customer account](customer-account.md).

## The layout around every page

Every page gets the shared `ecommerceStorefront` prop, which carries what the storefront layout draws around it: the store's name, the header and footer navigation, the header actions (currency, account and cart), the account and sign-in links, the search box settings, the cart count and the currency switcher. See [Shared props](../frontend/shared-props.md).

- **Header navigation** lists "Shop all" and then the first `storefront.nav_categories` (3) top-level categories. Change the links with the `ap.ecommerceStorefrontInertia.layout.navigation` and `layout.footerLinks` filters.
- **The footer** shows `storefront.tagline` under the store name when it is set.
- **Header actions** come from the `ap.ecommerceStorefrontInertia.header.actions` filter. Each names a component key in the `headerActions` client registry: `currency`, `account` and `cart` are built in, and a satellite adds its own (a wishlist, for example). See [Extending](../extending.md).

## Catalog

The catalog lists products from the engine's `CatalogQuery`.

- **Sort:** `newest`, `price`, `-price`, `popularity`, `rating` and `name`. The default is `catalog.default_sort`. Add or remove sorts with the `ap.ecommerceStorefrontInertia.catalog.sorts` filter.
- **Page size:** `catalog.per_page` (24), with the choices in `catalog.per_page_values`.
- **Filters** (a sidebar on wide screens, a drawer on phones): category tree, tag, price range, attribute values, in stock, on sale and minimum rating. Each option shows a facet count. A group's own counts ignore its own selection, so picking "Red" still shows how many products are blue. Options with no results are disabled, not hidden. Active filters show as removable chips with "Clear all". `catalog.filter_attributes` limits which attributes can be filtered on. Add or remove groups with the `ap.ecommerceStorefrontInertia.catalog.filters` filter.

Everything lives in the query string, with the Livewire storefront's parameter names:

| Parameter | Holds |
| --- | --- |
| `sort` | Sort key |
| `per_page` | Page size |
| `page` | Page |
| `category`, `tag` | Category and tag filters |
| `price_min`, `price_max` | Price range, in minor units (cents) of `price_currency` |
| `price_currency` | The currency code of the price range. Missing, it is the shopper's currency; when it isn't the shopper's currency, the range is dropped |
| `attr` | Attribute values |
| `in_stock`, `on_sale` | Toggles |
| `rating` | Minimum rating |
| `f[{key}]` | A filter group added through the filter hook |

A malformed value (`?per_page=abc`, `?sort[]=x`) is dropped and its default used, rather than causing an error. Products whose type's satellite isn't installed are left out of every listing, search and header suggestion.

The catalog page opens with breadcrumbs, the "All products" title and the `catalog.description` line. The page's `listing` prop carries the products, the sort and page-size choices, the filter groups, the active chips, the paging and the results count (`resultsLabel`, which the page announces politely when it changes).

**Product cards** show the image, name, price, rating and stock. Prices are the signed-in customer's (passed to the engine's `PriceDisplayResolver`), so a customer-group price shows in listings as it does in the cart. Simple products get a quick "Add to cart" button, which posts to `cart.add`. Other types need a choice made on the product page, so they get none, and quick add refuses them. With `catalog.show_stock_count` on, low-stock products say "Only 3 left" (the engine's `inventory.show_quantity` must be on too). Satellites add actions to a card (on its image) with the `ap.ecommerceStorefrontInertia.catalog.productCard` filter and the `productCardActions` client registry.

**Category and tag pages** add a header card: a "Category" or "Tag" eyebrow, the name, and for a category its description, image and sub-category chips ("All {category}" for the page itself, then each sub-category). The tag page's filters leave out the tag filter.

## Search

**The search page** sends the term (`q`) to the engine's active `SearchProvider`. Results fill the catalog grid, with a filter panel built from the provider's facets, and relevance is the default sort. Provider suggestions show as "Did you mean …?" links. An empty term invites a search; a term over 200 characters is a validation error; a failing provider shows "search is unavailable". With no results, a card lists tips and links to "Browse all products". Filter groups added with an `apply` callback are left out here.

Each search counts against the engine's `ecommerce.catalog.read` limiter. Over it, the page shows "Slow down" until the shopper can search again. Results pages are `noindex, follow`, since they are endless and repeat the catalog.

**Header search.** As the shopper types, the header box asks `search.suggest` (JSON) for up to five products (image, name and price) and five categories. It is an ARIA combobox: the arrow keys move through the results, Enter opens the highlighted one or the search page, and Escape closes it. Pressing "/" outside a text field jumps to the box, unless `search.keyboard_shortcut` is `false`. Suggestions count against `ecommerce.catalog.read` too.

## Product

- **Breadcrumbs:** the shop, the trail to the product's first category, then the product.
- **Gallery:** the featured image, gallery images and variant images, with thumbnails, zoom and a lightbox. It switches to the chosen variant's image.
- **Summary:** the category, the name, a rating summary linking to `#reviews`, the price, the short description, the stock status and the SKU, all following the chosen variant.
- **Purchase form:** the product type's form (below), or "This product can't be purchased online" when the type has none.
- **Sold out:** when the product or chosen variant is out of stock, a notice follows the form. A satellite swaps it for its own component with the `ap.ecommerceStorefrontInertia.product.soldOut` filter, which names a key in the `productSections` client registry. With the engine's `BackInStockService` (engine 1.4), the form offers a "Notify me" signup instead, posted to `product.notify` and counted against `ecommerce.backInStock.subscribe`. Turn it off with the `ap.ecommerceStorefrontInertia.product.backInStockEnabled` filter.
- **Delivery and returns:** a list under the form from the `ap.ecommerceStorefrontInertia.product.highlights` filter (`icon`, `title`, optional `description`). By default it says "Free shipping over {amount}" when `cart.free_shipping_threshold` is set.
- **Details:** the description, a specifications table, and shipping and returns content from the `ap.ecommerceStorefrontInertia.product.shippingReturns` filter.
- **Sections** below the details, from the `ap.ecommerceStorefrontInertia.product.sections` filter: reviews, upsells ("You may also like") and related products by default. Each names a component key in the `productSections` client registry.

The chosen variant is in the query string (`?variant=`). The page reloads with it as the shopper chooses, so the price, stock and SKU follow the choice. Opening the page records a view through the engine (`ap.ecommerce.product.viewed`) once per full visit. Partial reloads, prefetches and redirects back after a form post don't count as views.

### Purchase forms

The server half of each form is a class in `ProductFormRegistry`, which builds the form's props and turns a submission into cart lines. The client half is the React or Vue component registered under the same key in the `productForms` client registry; the page's `form.component` prop names it. The form posts to `product.add`, and redraws itself (a variant choice or an option change) through `product.options`.

| Key | Form |
| --- | --- |
| `simple` | Quantity and "Add to cart". Out of stock or unpriced disables the button and says why. |
| `variable` | One swatch or pill group per attribute. An option no available variant offers with the earlier choices is disabled, with the reason. A choice that rules out a later one clears it and says so. An attribute with more values than `product.variation_select_after` (8) is a select instead of swatches. Pressing "Add to cart" before every choice is made shows an error on the first group still missing one ("Choose a size to add this to your cart."). |
| `grouped` | A table of the child products, each with its price and a quantity. "Add selected to cart" adds every product with a quantity as its own line. A refused product shows the reason next to its quantity; the others are still added. |
| `bundled` | "In this set": each member marked "Included", then the total for the quantity with a "You save" badge when the members cost more on their own. The bundle is one line at its own price. |
| `digital` | License types as radio cards when the product offers them, then the files, download limit and expiry, and a license key when the product issues them. |
| `options` | The fallback for a type with no form of its own whose engine type implements `ProvidesStorefrontOptions`: a generic form built from its fields (text, swatches, choice cards, price deltas, conditional fields). With the engine's `PriceQuoteService`, the price of the chosen options is quoted as they change. |

A satellite that adds a product type registers both halves. Extra buttons beside "Add to cart" (a wishlist button) come from the `ap.ecommerceStorefrontInertia.product.addToCartActions` filter and the `addToCartActions` client registry. See [Extending](../extending.md).

### Reviews

Reviews load with the page so links to `#reviews` land on them:

- A summary with the average, the stars, the count and a 5★ to 1★ breakdown. Each breakdown row filters the list to that rating (`?review-rating=`).
- Approved reviews, newest first, `reviews.per_page` (5) a page (`?reviews-page=`).
- **Write a review** when the engine's `ReviewService::eligibility()` allows it, otherwise the reason. The form posts to `product.reviews.store` and counts against `ecommerce.review.submit`. Guests also give a name and email.

The title and text are stored as plain text. Who may review, and moderation, are engine settings.

### Related products

Related products, upsells and cart cross-sells come from the engine's `RelatedProducts`, up to `related.limit` (4). They are a deferred prop (`relatedProducts`, group `related`), so they load after the page and render nothing when there is nothing to suggest.

Recently viewed products come from the JSON `recently-viewed` route, filled by the recently-viewed satellite through the `ap.ecommerceStorefrontInertia.recentlyViewed.productIds` filter. Hidden products and products of uninstalled types are dropped.

## Currency switcher

The switcher shows only when the store sells in more than one currency. Each option names the currency, its code and symbol ("Euro (EUR, €)"). A choice posts to `currency`, which stores it through the engine's `CurrencyResolver` and its currency cookie, re-prices an open cart through `StorefrontCartService::changeCurrency()`, and reloads the page with a toast. If the cart can't be re-priced, the choice is undone and the shopper is told why.

Prices show in the open cart's currency when there is one, so a shopper whose account cart is in euros sees euro prices even if they last chose dollars. Without a cart, it's the currency the engine's `CurrencyResolver` returns.
