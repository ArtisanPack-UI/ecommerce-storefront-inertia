---
title: Templates and Patterns
menu_order: 20
meta_description: The Inertia storefront's default visual-editor templates, the template chains, the ecommerceStorefrontTemplate prop and the commerce block patterns.
---

# Templates and Patterns

With templates on, the storefront's product, catalog, category, tag, cart, checkout and search pages can render through site-editor templates, so a store owner can design them in the site editor. The storefront also offers three block patterns. Both are built from the commerce [blocks](blocks.md).

## Turning templates on

Templates are off by default, so installing visual-editor doesn't change an existing store:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'visual_editor' => [
	'blocks'    => true,
	'templates' => true,
],
```

A page renders through a template only when all of these hold:

- `visual_editor.templates` is `true`;
- the blocks are available (see [Visual editor](../visual-editor.md));
- `artisanpack-ui/cms-framework`'s site editor is installed (`ArtisanPackUI\CMSFramework\Modules\SiteEditor\Resolution\TemplateResolver` exists);
- a template in the page's chain resolves to one with blocks.

Otherwise the page renders as it does without templates. If the resolver throws, the error is reported and the page falls back the same way.

## Default templates

With templates on, the storefront offers these templates to the site editor through the `ap.visualEditor.templates` filter. A template you already have with the same slug is kept; the storefront's is only a default. Each is attributed to the active theme (or `storefront` when cms-framework's theme manager isn't available).

| Slug | Title | Content |
| --- | --- | --- |
| `single-product` | Single Product | The Single Product block |
| `product-archive` | Product Catalog | A "Shop" heading and the Product Catalog block |
| `product-category` | Product Category | The Product Catalog block |
| `product-tag` | Product Tag | The Product Catalog block |
| `cart` | Cart | A "Cart" heading and the Cart Contents block |
| `checkout` | Checkout | A "Checkout" heading and the Checkout Steps block |
| `search-results` | Product Search Results | A "Search" heading and the Product Catalog block |

Apart from `single-product`, each template wraps its blocks in a group block with the class `ec-template`, spaced by the editor's block spacing. Their headings are level 1 with the class `ec-template__title`, at the page header's heading-xl type. Each default renders like the page does without a template.

## Which template a page uses

The page tries each slug in its chain, in order, and uses the first one the site editor resolves to a template with blocks: one customized in the site editor, or a theme file.

| Page | Chain |
| --- | --- |
| Product | `single-product-{product slug}` → `single-product-{product type}` → `single-product` |
| Category | `product-category-{category slug}` → `product-category` → `product-archive` |
| Tag | `product-tag-{tag slug}` → `product-tag` → `product-archive` |
| Catalog | `product-archive` |
| Search | `search-results` |
| Cart | `cart` |
| Checkout | `checkout` |

So, to give one product its own layout, create a `single-product-blue-mug` template; to change every variable product, create `single-product-variable`. Slugs are lowercased. A product, category or tag slug that isn't made of letters, numbers, `-` and `_` (starting with a letter or number) skips its entry and moves on to the next one in the chain.

Order confirmation, order lookup, the signed order page and the account pages don't use templates.

`StorefrontTemplates::chain( $page, $subject )` returns a page's chain, and `StorefrontTemplates::for( $page, $subject )` the slug that resolves, or `null`.

## The `ecommerceStorefrontTemplate` prop

When a page renders through a template, its shared props include `ecommerceStorefrontTemplate` (`StorefrontTemplate` in `-core`). Without one, it's `null`.

| Key | Meaning |
| --- | --- |
| `slug` | The template that resolved, such as `single-product-variable` |
| `theme` | The template's theme, or the active theme |
| `blocks` | The template's block tree: `name`, `attributes`, `innerBlocks` and `clientId` |
| `blockProps` | Each commerce block's presentation, keyed by its `clientId` (`StorefrontBlockPresentation`, or `null` when the block has nothing to show) |

The page still sends its own props. The React or Vue page draws the template's block tree with visual-editor's renderer in place of its own content, and each commerce block draws from its entry in `blockProps`. A commerce block without a `clientId` is given one (`ec-block-1`, `ec-block-2`, …). At most 50 commerce blocks per template get props; a block past that has no entry, and its component can fetch its props from the [`blocks.props` route](blocks.md#the-blocksprops-route).

Inside a template, the Product Catalog block draws the page's own `header` and `listing` props, and on a category or tag page that fell back to `product-archive` it drops its heading to level 2, below the template's "Shop" heading.

## Patterns

The storefront offers these patterns through `ap.visualEditor.patterns` whenever the blocks are available, with templates on or off. They are in the `commerce` pattern category and unsynced.

| Slug | Title | Content |
| --- | --- | --- |
| `artisanpack-commerce/featured-products` | Featured products | A heading row (the title, and a "Shop all" link to the catalog at the row's end) above a 4-column Product Grid of 4 featured products |
| `artisanpack-commerce/shop-by-category` | Shop by category | A heading above a 3-column Category Grid of 6 top-level categories |
| `artisanpack-commerce/sale-banner-grid` | Sale banner + grid | A banner on the accent fill (a "Sale" badge, "On sale now", a line of text and a "Shop the sale" button to the on-sale catalog) beside an image you pick, above a 4-column Product Grid of 4 products on sale |

A pattern you already have with the same slug is kept.

The Featured products and Shop by category headings carry the `ec-pattern__title` class, which sets them at the design system's heading-xl type. It's in the storefront's stylesheet (`@artisanpack-ui/ecommerce-storefront-core/storefront.css`), so the page needs it, as the commerce blocks do. The Featured products heading row is a flex group, and the space between a pattern's blocks is the editor's block spacing. The "Shop all" link, "Sale" badge and "Shop the sale" button are design-system markup (`apui-link`, `apui-badge`, `apui-button`). The link and the button are left out when the storefront routes aren't registered.

The sale banner is a wrapping flex group with the class `ec-sale-banner`: the copy on the start half and an image block on the end half. The image block starts empty; until you pick an image, the copy spans the banner.

## Changing the defaults

Two filters change what the storefront offers. Each receives an array keyed by slug, with `title`, `description` and `content` (block markup). Entries with an invalid slug (lowercase letters, numbers, `_`, `-` and `/`, starting with a letter or number), or without a title or content, are dropped.

| Filter | Changes |
| --- | --- |
| `ap.ecommerceStorefrontInertia.templates` | The default templates (used only with `visual_editor.templates` on) |
| `ap.ecommerceStorefrontInertia.patterns` | The patterns |

`StorefrontTemplates::block( $slug, $attrs )` builds a commerce block's markup for you:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontTemplates;

addFilter( 'ap.ecommerceStorefrontInertia.patterns', function ( array $patterns ): array {
	$patterns['artisanpack-commerce/new-arrivals'] = [
		'title'       => __( 'New arrivals' ),
		'description' => __( 'The eight newest products.' ),
		'content'     => StorefrontTemplates::block( 'product-grid', [ 'source' => 'newest', 'limit' => 8 ] ),
	];

	unset( $patterns['artisanpack-commerce/sale-banner-grid'] );

	return $patterns;
} );
```

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontTemplates;

addFilter( 'ap.ecommerceStorefrontInertia.templates', function ( array $templates ): array {
	$templates['single-product']['content'] = StorefrontTemplates::block( 'single-product' )
		. "\n\n" . StorefrontTemplates::block( 'recently-viewed', [ 'limit' => 4 ] );

	return $templates;
} );
```

These only change the defaults offered to the site editor. A template a store owner has saved keeps its own content.

## Related

- [Blocks](blocks.md)
- [Visual editor](../visual-editor.md)
- [Hooks reference](../reference/hooks.md)
- [TypeScript reference](../reference/typescript.md): `StorefrontTemplate` and the block types.
