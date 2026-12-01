---
title: SEO
menu_order: 55
meta_description: How the Inertia storefront prints titles, meta tags, canonical URLs, Open Graph and JSON-LD with or without SSR, and how to change them.
---

# SEO

Every storefront page describes itself for search engines: a title, a description, a canonical URL, robots rules, Open Graph tags and structured data (JSON-LD). The page's controller fills a request-scoped `ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo`, and the tags reach the browser two ways:

- **On a full page load,** the root view prints them in `<head>`, from the `ecommerce-storefront-inertia::partials.seo` partial. They are in the HTML the server sends, so crawlers and link previews read them without running JavaScript and without SSR.
- **On every visit,** the shared `ecommerceStorefront.seo` prop carries the same tags (`StorefrontSeo` in `-core`). The React and Vue layouts render it with Inertia's `<Head>`, so the tags follow the shopper as they move between pages. The one exception is JSON-LD with `artisanpack-ui/seo` installed: the prop's `schemas` is then empty, and only a full page load prints the JSON-LD, so an Inertia visit to a product page doesn't add it. See [With `artisanpack-ui/seo`](#with-artisanpack-uiseo).

Every tag the root view prints carries both `inertia` (Inertia 2) and `data-inertia` (Inertia 3), so Inertia's head manager replaces them with the `<Head>` tags rather than adding a second set. When the SSR server rendered the page, the root view skips the partial and the server-rendered `<Head>` prints the tags instead.

## Do I need SSR for SEO?

No. The title, description, canonical URL, robots rules, Open Graph tags and JSON-LD are in the first HTML response whether SSR is on or off, because the root view prints them on the server. Search engines see the product's name, price, availability and rating in the JSON-LD, and social sites build link previews from the Open Graph tags, without running any JavaScript.

What SSR adds is the page body. Without it the server sends the `<head>` and an empty app element, and the React or Vue page draws the content in the browser. Google runs JavaScript and indexes the drawn page, but other crawlers may read only the HTML. With SSR, the product names, descriptions and links are in the HTML too, and the first paint is faster.

Turn SSR on if you want the page text in the HTML for every crawler, or the faster first paint. See [Server-side rendering](installation/server-side-rendering.md).

## Titles and descriptions

| Page | Title | Description |
| --- | --- | --- |
| Product | The product name | The short description, else the description, as plain text |
| Category | The category name | The category description, else "Shop {name}." |
| Tag | The tag name | "Shop products tagged {name}." |
| Catalog | "Shop" | "Browse every product at {app name}." |
| Search | "Search results for "{term}"", or "Search" | None |

From page 2 on, catalog, category and tag titles add "– Page N". Descriptions are plain text cut to 160 characters. The document title is `{title} · {app name}`; a page with no title uses "Shop". `seoDocumentTitle()` in `-core` builds the same title on the client.

## Canonical URLs

| Page | Canonical |
| --- | --- |
| Product | The product URL |
| Category | The category URL, keeping `page` when it is above 1 |
| Tag | The tag URL, keeping `page` when it is above 1 |
| Catalog | The catalog URL, keeping `page` when it is above 1. With a known `category` filter, the category's own page instead, which lists the same products. |

Every other query parameter (sort, page size, price, attributes and the other filters) is left out, so each listing page is indexed once. A page whose route isn't registered gets no canonical URL.

## Pages that are not indexed

| Page | Robots | Headers |
| --- | --- | --- |
| Search | `noindex, follow` | `X-Robots-Tag: noindex, follow` |
| Cart, checkout, order confirmation, order lookup, signed order page, and every account page | `noindex, nofollow` | `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store, private` and `Referrer-Policy: same-origin` |

The `blocks.props` JSON route sends the private headers too. The search suggestions route sends `X-Robots-Tag: noindex` and `Cache-Control: no-store, private`.

`ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages` renders the private pages. Besides the robots tag and headers, it encrypts the page in the browser's history. Inertia restores Back and Forward visits from history without asking the server, so without encryption a guest's order, addresses and email could come back for the next person on a shared computer. `Referrer-Policy` keeps the URL of a guest's order page, which carries a signed token, from reaching other sites.

> **Note:** Clear the encrypted history when a shopper signs out. Call `Inertia::clearHistory()` in your logout action, before the redirect.

## Open Graph

Pages that can be indexed and have a title also get `og:title`, `og:type` (`product` on product pages, otherwise `website`), `og:site_name`, `og:description` and `og:url` (the canonical URL). Product pages with an image add `og:image` and `twitter:card` (`summary_large_image`). The `seo` prop's `openGraph` flag says whether these apply.

## Structured data

| Page | JSON-LD |
| --- | --- |
| Product | `Product` (name, description, SKU, image, URL), with an `Offer` (price, currency, availability) or, for a price range, an `AggregateOffer` (`lowPrice`, `highPrice`), and an `AggregateRating` once the product has reviews |
| Product | `BreadcrumbList`: Shop, the product's first category and its ancestors, then the product |
| Category | `BreadcrumbList`: Shop, then the category and its ancestors |

Availability maps the engine's stock status to `InStock` (in stock or low stock), `BackOrder` or `OutOfStock`. Prices are in the shopper's currency. On the client, `jsonLdText()` in `-core` escapes an entry for a `<script type="application/ld+json">`, and `seoHeadTags()` returns every tag in the root view's order.

## With `artisanpack-ui/seo`

When `artisanpack-ui/seo` (1.4 or later) is installed and its schema collector is bound, the storefront hands its JSON-LD to that package's collector instead of printing it. The root view prints the collected schema with `<x-seo:schema />` on a full page load, and the `seo` prop's `schemas` is empty. If you use your own root view, add `<x-seo:schema />` to its `<head>`.

The meta tags are still printed by the storefront, because the SEO package builds its tags from a model with SEO meta, and listing pages have none.

## Changing the tags

Two filters change what is printed. Both receive the page name and the subject: the product, category or tag model, or `null`. The page name is `product`, `category`, `tag`, `catalog`, `search`, `cart`, `checkout`, `confirmation`, `lookup`, `order-view` or `account`.

| Filter | Value | Notes |
| --- | --- | --- |
| `ap.ecommerceStorefrontInertia.seo.meta` | `array $meta` with `title`, `description`, `canonical`, `robots`, `image` and `type` | Keys you leave out keep their value; set one to `null` to drop it. Unsafe URLs are dropped, and descriptions are cut to 160 characters. |
| `ap.ecommerceStorefrontInertia.seo.schema` | `array $schemas`, the JSON-LD entries | Entries that aren't non-empty arrays are dropped |

```php
use Illuminate\Database\Eloquent\Model;

addFilter( 'ap.ecommerceStorefrontInertia.seo.meta', function ( array $meta, ?string $page, ?Model $subject ): array {
	if ( 'catalog' === $page ) {
		$meta['description'] = __( 'Handmade ceramics, shipped worldwide.' );
	}

	return $meta;
} );
```

```php
use ArtisanPackUI\Ecommerce\Models\Product;
use Illuminate\Database\Eloquent\Model;

addFilter( 'ap.ecommerceStorefrontInertia.seo.schema', function ( array $schemas, ?string $page, ?Model $subject ): array {
	if ( 'product' !== $page || ! $subject instanceof Product ) {
		return $schemas;
	}

	foreach ( $schemas as $index => $schema ) {
		if ( 'Product' === ( $schema['@type'] ?? null ) ) {
			$schemas[ $index ]['brand'] = [ '@type' => 'Brand', 'name' => config( 'app.name' ) ];
		}
	}

	return $schemas;
} );
```

The root view and the `seo` prop print the same filtered tags. See the [hooks reference](reference/hooks.md).

## Your own root view

If you set `inertia.root_view` to your own view, keep the storefront's tags in its `<head>`, after `@inertiaHead`, for pages the SSR server didn't render:

```blade
@inertiaHead
@if ( empty( $__inertiaSsrResponse ) )
    <title inertia data-inertia>{{ app( \ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo::class )->documentTitle() }}</title>
    @include( 'ecommerce-storefront-inertia::partials.seo' )
@endif
```

See [Root view](frontend/root-view.md).

## Describing a page of your own

A page you render on your own route, through the storefront's middleware, can describe itself before it renders. `StorefrontSeo` is request-scoped, so resolve it from the container:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo;

app( StorefrontSeo::class )->catalog( $request );
app( StorefrontSeo::class )->noindex( 'wishlist', __( 'Your wishlist' ) );
```

`StorefrontSeo` also has `product( $product, $currency )`, `category( $category, $request )`, `tag( $tag, $request )` and `search( $term )`. Canonical URLs and breadcrumbs link only to storefront routes that exist. For a private page, use `PrivatePages::render()`, which calls `noindex()` and sends the private headers for you. See [Account menu](extending/account-menu.md) for an account page.

## Related

- [Server-side rendering](installation/server-side-rendering.md)
- [Shared props](frontend/shared-props.md): the `seo` prop.
- [Hooks reference](reference/hooks.md)
- [TypeScript reference](reference/typescript.md): `seoHeadTags()`, `seoDocumentTitle()`, `jsonLdText()` and the `StorefrontSeo` type.
