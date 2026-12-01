---
title: Product Page
menu_order: 40
meta_description: Add sections, highlights, shipping and returns content, buttons beside Add to cart and a sold-out notice to the storefront product page.
---

# Product Page

`ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductPagePresenter` builds the product page's props (`ProductShowProps` in `-core`). Six filters change what it sends. The purchase form itself is covered in [Product forms](product-forms.md).

| Filter | Changes |
| --- | --- |
| `ap.ecommerceStorefrontInertia.product.sections` | The sections below the product summary |
| `ap.ecommerceStorefrontInertia.product.highlights` | The highlights under the purchase form |
| `ap.ecommerceStorefrontInertia.product.shippingReturns` | The "Shipping & returns" content |
| `ap.ecommerceStorefrontInertia.product.addToCartActions` | Extra buttons beside "Add to cart" |
| `ap.ecommerceStorefrontInertia.product.soldOut` | The notice a sold-out product shows |
| `ap.ecommerceStorefrontInertia.product.backInStockEnabled` | Whether a sold-out product offers "Notify me" |

## Sections

Below the summary the page shows its sections, in position order. A section has two halves that share a component key:

- **The server half** is an entry in the `product.sections` filter: `key => [ 'component', 'position', 'params' ]`.
- **The client half** is a React or Vue component, registered under the component key in the `productSections` client registry.

The defaults:

| Key | Component | Position | Params |
| --- | --- | --- | --- |
| `reviews` | `reviews` | 10 | none |
| `upsells` | `related-products` | 20 | `type: upsell` |
| `related` | `related-products` | 30 | `type: related` |

The page sends them as `sections`, a list of `{ key, component, props }` (`StorefrontProductSection`), where `props` are the entry's `params`.

```php
use ArtisanPackUI\Ecommerce\Models\Product;

addFilter( 'ap.ecommerceStorefrontInertia.product.sections', function ( array $sections, Product $product ): array {
	$sections['size-guide'] = [
		'component' => 'size-guide',
		'position'  => 15,
		'params'    => [ 'chart' => $product->meta['size_chart'] ?? null ],
	];

	unset( $sections['upsells'] );

	return $sections;
} );
```

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceStorefrontRegistries } from '@artisanpack-ui/ecommerce-storefront-core';
import { SizeGuide } from './SizeGuide';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<ComponentType<any>>) => {
  registries.productSections.register('size-guide', SizeGuide);
});
```

- **Keys are strings and need a component.** An entry without a non-empty `component` is dropped. `position` defaults to 100.
- **`params` must be plain values.** Anything that isn't a scalar, `null` or an array of them is dropped before it reaches the browser.
- **Removing `reviews` turns review writing off.** The reviews section is the only place a shopper files a review, so a product page without a section whose component is `reviews` refuses new reviews too.
- **The reviews section's props** are filled in by the server: its `params` plus the reviews (`StorefrontProductReviews`).
- **A `related-products` section fills later.** Its suggestions come in the deferred `relatedProducts` prop (group `related`), keyed by section key, so they don't hold up the page. Its `params` may set `type` (`related`, `upsell` or `cross_sell`), `limit`, `heading` and `columns`.

The page's own content (gallery, price, stock, details, specifications, breadcrumbs) isn't a registered section.

## Highlights

Highlights are short rows under the purchase form, each with an icon, a title and an optional description. When `cart.free_shipping_threshold` is set, the default is one row, "Free shipping over {amount}", in the shopper's currency.

```php
use ArtisanPackUI\Ecommerce\Models\Product;

addFilter( 'ap.ecommerceStorefrontInertia.product.highlights', function ( array $highlights, Product $product ): array {
	$highlights[] = [
		'icon'        => 'rotate-ccw',
		'title'       => __( 'Free 30-day returns' ),
		'description' => __( 'Send it back in its original packaging.' ),
	];

	return $highlights;
} );
```

A row without a title is dropped. `icon` is an icon name of lowercase letters, digits and dashes; anything else becomes `info`. An empty description is sent as `null`.

## Shipping and returns

The product details include "Shipping & returns" when this filter returns content. It starts empty and receives the product:

```php
use ArtisanPackUI\Ecommerce\Models\Product;

addFilter( 'ap.ecommerceStorefrontInertia.product.shippingReturns', function ( string $content, Product $product ): string {
	return '<p>' . e( __( 'Ships in 2 business days. Returns are free within 30 days.' ) ) . '</p>';
} );
```

The HTML is cleaned before it's sent (`shippingReturns`), like the product's description.

## Buttons beside "Add to cart"

Add a button beside "Add to cart", such as "Add to wishlist", by naming a client component key in `product.addToCartActions`. It receives a list of keys and the product:

```php
use ArtisanPackUI\Ecommerce\Models\Product;

addFilter( 'ap.ecommerceStorefrontInertia.product.addToCartActions', function ( array $actions, Product $product ): array {
	$actions[] = 'wishlist-button';

	return $actions;
} );
```

Register the component under the key in the `addToCartActions` client registry. Each one receives the purchase form's props. Keys must contain only letters, numbers, `_`, `.`, `:` and `-`; anything else is dropped. The keys reach the page in the form's `actions` prop, so they appear wherever the form does, including the Add-to-Cart Button block.

## Sold-out notice

When the product (or the chosen variant) is out of stock, the page sends `soldOut: { component }`, a key in the `productSections` registry. The default is `sold-out`, which the React and Vue storefronts register. The `product.soldOut` filter receives the key, the product and the chosen variant (or `null`), and returns a key or `null` for no notice:

```php
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;

addFilter( 'ap.ecommerceStorefrontInertia.product.soldOut', function ( ?string $notice, Product $product, ?ProductVariant $variant ): ?string {
	return true === ( $product->meta['preorder'] ?? false ) ? 'preorder-notice' : $notice;
} );
```

A key with anything but letters, numbers, `_`, `.`, `:` and `-` counts as `null`. The default notice is left out whenever "Notify me" is enabled for the product (`product.backInStockEnabled`) and the product has a purchase form, because the signup says the product is sold out. That check doesn't ask whether this form actually offers the signup: a sold-out product with no price in the cart's currency gets no signup and no default notice. To show a notice in that case, return your own key from `product.soldOut`; only the default `sold-out` key is left out.

## "Notify me" signup

On engine 1.4 and later, a sold-out product's purchase form offers a back-in-stock signup in place of the button (`backInStock` in the form's props). Turn it off for some products with `product.backInStockEnabled`, which receives `true` and the product:

```php
use ArtisanPackUI\Ecommerce\Models\Product;

addFilter( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled', function ( bool $enabled, Product $product ): bool {
	return $enabled && 'discontinued' !== ( $product->meta['lifecycle'] ?? null );
} );
```

Only `true` keeps it on.

## Related

- [Product forms](product-forms.md): the purchase form.
- [Catalog and product cards](catalog.md): the cards in related products.
- [Client hooks](client-hooks.md): the `productSections` and `addToCartActions` registries.
- [Hooks reference](../reference/hooks.md)
