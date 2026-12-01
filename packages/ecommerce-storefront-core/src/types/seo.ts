/**
 * Prop types for the storefront's search-engine tags.
 *
 * The server builds them in `Support\StorefrontSeo::props()` and shares them
 * with every page as `ecommerceStorefront.seo`.
 *
 * @since 1.0.0
 */

/**
 * A JSON-LD entry (`Product`, `BreadcrumbList`, ...).
 *
 * @since 1.0.0
 */
export type StorefrontJsonLd = Record<string, unknown>;

/**
 * The current page's search-engine tags, after the
 * `ap.ecommerceStorefrontInertia.seo.meta` and `.seo.schema` filters.
 *
 * The root view prints the same tags on a full page load (with Inertia's
 * `inertia` attribute), so a layout that renders these with Inertia's
 * `<Head>` replaces them rather than adding a second set. Use
 * {@link seoHeadTags} to get them as a list of tags.
 *
 * @since 1.0.0
 */
export interface StorefrontSeo {
  /** The page title, without the store name; null for the page's own title. */
  title: string | null;
  /** The meta description (plain text, at most 160 characters). */
  description: string | null;
  /** The canonical URL. */
  canonical: string | null;
  /** The robots directive: `noindex, nofollow` on private pages, `noindex, follow` on search results. */
  robots: string | null;
  /** The social image URL. */
  image: string | null;
  /** The Open Graph type: `website` or `product`. */
  type: string;
  /** The store name (`app.name`), for the document title and `og:site_name`. */
  siteName: string;
  /** Whether the Open Graph tags apply: an indexable page with a title. */
  openGraph: boolean;
  /** JSON-LD entries to print; empty when artisanpack-ui/seo prints them in its schema graph. */
  schemas: StorefrontJsonLd[];
}
