---
title: Blocks
menu_order: 10
meta_description: Every commerce block the Inertia storefront registers with visual-editor, its attributes and props, the island markup and the blocks.props route.
---

# Blocks

The storefront registers twelve blocks with visual-editor, named `artisanpack-commerce/{slug}`. Each block sends the same props the matching storefront page or component gets, and the React or Vue storefront draws it with the same component, so a block and a page look and behave the same. See [Visual editor](../visual-editor.md) for when they are registered.

## The blocks at a glance

| Block | Name | Island | Props (`-core` type) |
| --- | --- | --- | --- |
| Product Grid | `artisanpack-commerce/product-grid` | Interactive | `StorefrontProductGrid` |
| Category Grid | `artisanpack-commerce/category-grid` | Display | `StorefrontCategoryGrid` |
| Related Products | `artisanpack-commerce/related-products` | Display | `StorefrontRelatedProducts` |
| Recently Viewed | `artisanpack-commerce/recently-viewed` | Display | `StorefrontRecentlyViewed` |
| Single Product | `artisanpack-commerce/single-product` | Interactive | `ProductShowProps` |
| Product Gallery | `artisanpack-commerce/product-gallery` | Display | `StorefrontGallery` |
| Price | `artisanpack-commerce/product-price` | Display | `StorefrontProductPriceBlockProps` |
| Add-to-Cart Button | `artisanpack-commerce/add-to-cart` | Interactive | `StorefrontAddToCartBlockProps` |
| Reviews | `artisanpack-commerce/product-reviews` | Interactive | `StorefrontProductReviewsBlockProps` |
| Product Catalog | `artisanpack-commerce/product-catalog` | Interactive | `StorefrontProductCatalogBlockProps` |
| Cart Contents | `artisanpack-commerce/cart-contents` | Interactive | `StorefrontCartContentsBlockProps` |
| Checkout Steps | `artisanpack-commerce/checkout-steps` | Interactive | `StorefrontCheckoutStepsBlockProps` |

**Interactive** blocks take the shopper's input: they add to the cart, filter a listing, file a review or check out. **Display** blocks only show something. Every block renders as an island; the difference is the `data-ec-block-interactive` flag and the `interactive` field of its presentation. `StorefrontBlockPropsMap` in `-core` maps each name to its props type.

## How every block behaves

- **Attributes are clamped.** Before a block builds its props, it checks its attributes against its schema: booleans, integers kept within the control's `min` and `max`, enums (an unknown value falls back to the default), and strings trimmed, stripped of control characters and cut to 200 characters. Unknown attributes are dropped.
- **Output is escaped.** The island and its fallback are Blade views, and the props JSON is HTML-escaped.
- **Previews need a signed-in user.** The block's `authorize` callback lets any signed-in user preview it. The products shown are always storefront-visible ones.
- **A block never breaks the page.** If the engine throws while a block builds its props, the error is reported and the block shows nothing on the site, or a notice ("This block couldn't be shown. Check the logs for the error.") in an editor preview.
- **Nothing to show.** When a block has nothing to show (no product, no categories), it renders nothing on the site and a notice explaining why in an editor preview. Its presentation is `null`.

## How product blocks find their product

Single Product, Product Gallery, Price, Add-to-Cart Button, Reviews and Related Products show one product. They pick it in this order:

1. the `productId` attribute, when it names a storefront-visible product whose type is still installed;
2. the page's product, from the request's `StorefrontContext` (the product page sets it before rendering);
3. in an editor preview only, the product being edited, when the preview request names the `products` resource and its id;
4. in an editor preview only, the newest storefront-visible product, shown under a "Sample product" notice that explains a product page shows its own product.

On the site, a product block with no product renders nothing. The one exception is Related Products with `type` set to `cross_sell`, which shows cross-sells for the shopper's cart instead. Leave `productId` at `0` to follow the page.

`ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext` is request-scoped. The storefront's controllers set the page name and, where there is one, the product, category, tag or order before rendering. If you render blocks on your own routes, set it yourself:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;

app( StorefrontContext::class )->setPage( 'product' )->setProduct( $product );
```

## Catalog blocks

### Product Grid

`artisanpack-commerce/product-grid`: a grid of product cards under an optional heading.

| Attribute | Type | Default | Notes |
| --- | --- | --- | --- |
| `source` | string | `newest` | `newest`, `featured`, `on_sale`, `category`, `tag` or `hand_picked` |
| `category` | string | `''` | Category slug, for `category`. Sub-categories are included. |
| `tag` | string | `''` | Tag slug, for `tag` |
| `ids` | string | `''` | For `hand_picked`: product IDs separated by commas, in the order to show them. Anything that isn't a number is ignored. |
| `sort` | string | `newest` | `newest`, `price`, `-price`, `popularity`, `rating` or `name`. Not used for `newest` or `hand_picked`. |
| `limit` | number | `8` | 1 to 24 |
| `columns` | number | `4` | 1 to 6: the most cards to a row at the widest breakpoint |
| `showPrice` | boolean | `true` | |
| `showRating` | boolean | `true` | |
| `showAddToCart` | boolean | `true` | Quick add on cards that offer it |
| `heading` | string | `''` | Empty shows no heading |

Props: `heading`, `columns`, `currency`, `showPrice`, `showRating`, `showAddToCart`, `products` (product cards) and `addToCartUrl` (the `cart.add` quick-add route). It's interactive because of quick add.

### Category Grid

`artisanpack-commerce/category-grid`: category tiles with images and product counts.

| Attribute | Type | Default | Notes |
| --- | --- | --- | --- |
| `parent` | string | `''` | Parent category slug; shows its sub-categories. Empty shows the top-level categories. |
| `limit` | number | `6` | 1 to 24 |
| `columns` | number | `3` | 1 to 6 |
| `showCounts` | boolean | `true` | |
| `showImages` | boolean | `true` | |
| `heading` | string | `''` | |

Props: `tiles` (`id`, `name`, `url`, `image`, `count`), `columns`, `showCounts`, `showImages` and `heading`. With no categories to show, the block has nothing to show, and the editor preview says to check the parent category slug.

### Related Products

`artisanpack-commerce/related-products`: related products, upsells or cross-sells.

| Attribute | Type | Default | Notes |
| --- | --- | --- | --- |
| `type` | string | `related` | `related`, `upsell` or `cross_sell` |
| `limit` | number | `4` | 1 to 12 |
| `columns` | number | `4` | 1 to 6 |
| `productId` | number | `0` | See above |
| `heading` | string | `''` | Empty uses the type's own heading |

Props: `type`, `title`, `columns` and `products`. With no product, `related` and `upsell` have nothing to show; `cross_sell` without a product shows cross-sells for the shopper's cart instead. With no suggestions the block has nothing to show.

### Recently Viewed

`artisanpack-commerce/recently-viewed`: the products the shopper looked at last, leaving out the page's product.

| Attribute | Type | Default | Notes |
| --- | --- | --- | --- |
| `limit` | number | `4` | 1 to 12 |
| `columns` | number | `4` | 1 to 6 |
| `heading` | string | `''` | Empty shows "Recently viewed" |

Props: `title`, `columns` and `products` (each with `id`, `name`, `url`, `image` and `price`).

This block is registered only when the `artisanpack-ui/ecommerce-recently-viewed` satellite is registered and active with the engine. The storefront keeps no history itself; the satellite supplies the product IDs through the `ap.ecommerceStorefrontInertia.recentlyViewed.productIds` filter. See the [hooks reference](../reference/hooks.md).

### Product Catalog

`artisanpack-commerce/product-catalog`: the products of the page the block is on, with filters, sorting and pages. It has no attributes. The default archive, category, tag and search templates are built on it.

| Prop | Meaning |
| --- | --- |
| `page` | `catalog`, `category`, `tag` or `search` |
| `headingLevel` | 1, or 2 on a category or tag page that fell back to the `product-archive` template (whose own heading is the page's h1) |
| `header`, `listing` | On a listing page, `null`: the block draws the page's own `header` and `listing` props. On any other page, the whole catalog, read from the query string. |

So on the catalog, a category, a tag or the search page, the block stands in for the page's listing exactly. Anywhere else it shows the full catalog.

## Product blocks

All of these take `productId` (number, default `0`, minimum `0`) and find their product as described above. With no product to show, the editor preview says "There are no products to show yet. Add a product, or set a product ID in the block settings."

### Single Product

`artisanpack-commerce/single-product`: the whole product page (images, price, add to cart, details and reviews). No other attributes.

Props: the product page's own props (`ProductShowProps`), with `relatedProducts` filled in straight away rather than deferred.

### Product Gallery

`artisanpack-commerce/product-gallery`: the product's images with thumbnails and zoom, including variant images.

| Attribute | Type | Default | Notes |
| --- | --- | --- | --- |
| `thumbnails` | string | `bottom` | `bottom`, `start`, `end` or `none` |
| `zoom` | boolean | `true` | Zoom on click |

Props: `name`, `items`, `active`, `thumbnails` and `zoom`.

### Price

`artisanpack-commerce/product-price`: the product's price, with any sale price, in the shopper's cart currency. No other attributes.

Props: `price` (`StorefrontPrice`) and `size`, always `lg`, the size the product page uses.

### Add-to-Cart Button

`artisanpack-commerce/add-to-cart`: the product's purchase form (the one registered for its type in `ProductFormRegistry`), with its options.

| Attribute | Type | Default | Notes |
| --- | --- | --- | --- |
| `showQuantity` | boolean | `true` | |
| `buttonText` | string | `''` | Empty shows "Add to cart". Cut to 60 characters. |

| Prop | Meaning |
| --- | --- |
| `product` | `id`, `name` and `url` |
| `form` | `{ component, props }`, as on the product page, with `showQuantity` turned off when the attribute is off (a form that never shows the stepper, such as `grouped`, keeps `false`); `null` when the product's type has no purchase form |
| `showQuantity` | The attribute |
| `buttonText` | The button's text, or `null` for "Add to cart" |
| `unavailable` | "This product can't be purchased online" when `form` is `null`, else `null` |

See [Product forms](../extending/product-forms.md).

### Reviews

`artisanpack-commerce/product-reviews`: the product's ratings and reviews, and the form to write one.

| Attribute | Type | Default | Notes |
| --- | --- | --- | --- |
| `perPage` | number | `5` | 1 to 50 |
| `showForm` | boolean | `true` | Show the review form |

Props: `product` (`id` and `name`), `reviews` (`StorefrontProductReviews`, built by `ReviewsPresenter::present()` with `perPage` as its `$perPage` argument) and `showForm`.

## Cart and checkout blocks

### Cart Contents

`artisanpack-commerce/cart-contents`: the shopper's cart (items, coupon, shipping estimate, totals and cross-sells).

| Attribute | Type | Default |
| --- | --- | --- |
| `showCrossSells` | boolean | `true` |
| `showCoupon` | boolean | `true` |

On the site, the props are the cart page's own (`CartIndexProps`) without its title, plus `preview: null`. With `showCrossSells` off, the `cross-sells` section is left out.

In an editor preview the block shows a sample instead of the editor's own cart: `cart` is `null` and `preview` holds up to two lines built from the newest products that have a price (`name`, `image`, `unit`, `total`), their `subtotal`, and `showCrossSells`. Nothing in it is saved. With no such product, the preview says to add one.

### Checkout Steps

`artisanpack-commerce/checkout-steps`: the checkout.

| Attribute | Type | Default | Notes |
| --- | --- | --- | --- |
| `layout` | string | `store` | `store` (the store's checkout layout setting), `multi_step` or `single_page` |

| Prop | Meaning |
| --- | --- |
| `layout` | The layout to draw: the attribute's, or the store's when it's `store` |
| `layoutOverride` | The attribute's layout, or `null` when it follows the store |
| `steps` | The core steps for a cart that ships, as `key` and `label` |

See [Checkout layouts](../checkout/layouts.md).

## The island markup

When visual-editor renders a commerce block on the server (its block preview, or a renderer's dynamic-block fallback), the block prints an island:

```html
<div
    class="ec-commerce-block ec-commerce-block--product-grid"
    data-commerce-block="product-grid"
    data-ec-block="artisanpack-commerce/product-grid"
    data-ec-block-attributes="{&quot;source&quot;:&quot;featured&quot;, …}"
    data-ec-block-props="{&quot;heading&quot;:null, …}"
    data-ec-block-interactive
>
    <div class="ec-commerce-block__fallback" data-ec-block-fallback>
        <h2 class="ec-commerce-block__heading">Featured</h2>
        <ul class="ec-commerce-block__items">
            <li><a href="/shop/products/linen-shirt">Linen shirt</a> <span class="ec-commerce-block__detail">$48.00</span></li>
        </ul>
    </div>
</div>
```

| Part | Contract |
| --- | --- |
| `data-ec-block` | The block's full name. The client mounts the component it registered for this name. |
| `data-ec-block-attributes` | The clamped attributes, as JSON |
| `data-ec-block-props` | The props, as JSON (the props type for the name). The React storefront doesn't read them: see the note below. |
| `data-ec-block-interactive` | Present on interactive blocks only |
| `data-commerce-block` | The slug, matching the Livewire storefront's wrapper |
| `[data-ec-block-fallback]` | Plain HTML (a heading and a list of linked items) shown until the client hydrates the island, and in the editor canvas, which runs no storefront code. The client replaces it. |
| `[data-commerce-sample]` | In an editor preview that fell back to the newest product, the "Sample product" notice above the fallback |

The JSON is HTML-escaped (`JSON.parse( element.dataset.ecBlockProps )` reads it), but see the note below before trusting it. An editor preview with nothing to show, or a block that failed, prints a notice in place of the island, never a `data-ec-block` element.

> **Note:** The React storefront ignores `data-ec-block-props` and fetches each island's props from the [`blocks.props` route](#the-blocksprops-route), reading only the name, the attributes and the interactive flag from the markup. Anything that can put markup on a page, such as a content author's rich text, could print an island of its own, and some blocks' props hold HTML and the URLs the block posts to. Until islands are signed ([#24](https://github.com/ArtisanPack-UI/ecommerce-storefront-inertia/issues/24)), a client of your own should do the same.

## The `blocks.props` route

A block the client draws from saved content, with neither a template's props nor a server-rendered island, fetches its props as JSON:

```text
GET /shop/blocks/props?name=artisanpack-commerce/product-grid&attributes={"source":"featured","limit":4}&product=42
```

The route is named `blocks.props` (`artisanpack.ecommerce.storefront.blocks.props` with the default name prefix).

| Query | Meaning |
| --- | --- |
| `name` | The block name. It must match `artisanpack-commerce/{slug}`. |
| `attributes` | The block's attributes as a JSON object, at most 4,096 bytes. They are clamped like the editor's. Anything else counts as no attributes. |
| `product` | Optional: the id of the product the page is about, for product blocks left at `productId` 0. A hidden product, or one whose type is uninstalled, is ignored. |

The answer is `{ block }` (`StorefrontBlockPropsResponse` in `-core`): the block's presentation, or `null` when it has nothing to show.

```json
{
  "block": {
    "name": "artisanpack-commerce/product-grid",
    "attributes": { "source": "featured", "category": "", "tag": "", "ids": "", "sort": "newest", "limit": 4, "columns": 4, "showPrice": true, "showRating": true, "showAddToCart": true, "heading": "" },
    "sample": false,
    "interactive": true,
    "props": { "heading": null, "columns": 4, "currency": "USD", "showPrice": true, "showRating": true, "showAddToCart": true, "products": [], "addToCartUrl": "https://example.com/shop/cart/add" }
  }
}
```

An unknown or unavailable block is a 404, and so is every request when blocks are off (visual-editor missing, or `visual_editor.blocks` off). The answer carries the private-page headers (`Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: same-origin`), because some blocks show the shopper's own cart.

In PHP, `StorefrontBlocks::present( $name, $attrs )` returns the same presentation.

## Removing or adding blocks

The block list runs through the `ap.ecommerceStorefrontInertia.blocks` filter: a list of `StorefrontBlock` class names, in inserter order. Entries that aren't subclasses of `ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlock` are ignored. The default list is `StorefrontBlocks::BLOCKS`.

```php
use App\Blocks\GiftCardBalanceBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\CheckoutStepsBlock;

addFilter( 'ap.ecommerceStorefrontInertia.blocks', function ( array $blocks ): array {
	$blocks   = array_values( array_diff( $blocks, [ CheckoutStepsBlock::class ] ) );
	$blocks[] = GiftCardBalanceBlock::class;

	return $blocks;
} );
```

Register the filter in a service provider's `boot()`. Blocks are resolved after every provider has booted, so the order of providers doesn't matter.

A block of your own extends `StorefrontBlock` (or `ProductBlock` for one that shows a product) and implements:

| Method | Returns |
| --- | --- |
| `slug()` | The name after `artisanpack-commerce/` |
| `title()`, `description()` | Inserter text (translate them) |
| `attributes()` | The block.json `attributes`, with `apControl` inspector hints (`control`, `label`, `help`, `min`, `max`, `options`) |
| `props( array $attrs )` | The props its component draws, for clamped attributes, or `null` when there is nothing to show |

Override `interactive()` to return `true` for a block that takes input, `available()` to register the block only when a dependency is present, `fallback( array $props )` for the island's plain-HTML fallback (`heading` and `items` of `label`, `url` and `detail`), `icon()` for a dashicon name, `keywords()` for extra inserter keywords, and `emptyMessage()` for the preview notice. Product blocks implement `productAttributes()` and `productProps( Product $product, array $attrs )` instead of `attributes()` and `props()`.

The React and Vue storefronts draw blocks by name with visual-editor's React or Vue renderer. Register your block's component with that renderer under the block's name; see the [visual-editor renderers docs](https://docs.artisanpackui.dev/visual-editor/renderers).

## Related

- [Templates and patterns](templates.md)
- [Visual editor](../visual-editor.md)
- [TypeScript reference](../reference/typescript.md): the block types.
- [Hooks reference](../reference/hooks.md)
