/**
 * The storefront's search-engine tags as head elements.
 *
 * The React and Vue layouts render the `ecommerceStorefront.seo` prop with
 * Inertia's `<Head>` from these helpers, so their tags match the ones the
 * root view prints on a full page load (`partials/seo.blade.php`): the
 * same tags in the same order, which Inertia's head manager then replaces
 * on every visit.
 *
 * @since 1.0.0
 */

import { __ } from './i18n';
import type { StorefrontJsonLd, StorefrontSeo } from './types/seo';

/**
 * One element for `<head>`.
 *
 * @since 1.0.0
 */
export interface SeoHeadTag {
  /** A stable key for the element (`description`, `og:title`, `schema-0`, ...). */
  key: string;
  /** The element. */
  tag: 'meta' | 'link' | 'script';
  /** Its attributes. */
  attributes: Record<string, string>;
  /** A script's text (JSON-LD, escaped so it can't close the element). */
  content?: string;
}

/**
 * The document title: the page's title (or `fallback`, else the translated "Shop"), then
 * the store name, as `Linen shirt · Acme`. Matches
 * `StorefrontSeo::documentTitle()`.
 *
 * @since 1.0.0
 *
 * @param seo - The `ecommerceStorefront.seo` prop.
 * @param fallback - The page's own title, used when the tags have none.
 * @returns The title.
 */
export function seoDocumentTitle(seo: StorefrontSeo, fallback?: string): string {
  return `${seo.title ?? fallback ?? __('Shop')} · ${seo.siteName}`;
}

/**
 * JSON-LD as text for a `<script type="application/ld+json">`: `<`, `>` and
 * `&` escaped, so a value can't close the script.
 *
 * @since 1.0.0
 *
 * @param schema - A JSON-LD entry.
 * @returns The script text.
 */
export function jsonLdText(schema: StorefrontJsonLd): string {
  return JSON.stringify(schema)
    .replace(/</g, '\\u003C')
    .replace(/>/g, '\\u003E')
    .replace(/&/g, '\\u0026');
}

/**
 * The description, robots, canonical, Open Graph and JSON-LD elements for
 * the `ecommerceStorefront.seo` prop (the title is separate:
 * {@link seoDocumentTitle}).
 *
 * @since 1.0.0
 *
 * @param seo - The `ecommerceStorefront.seo` prop.
 * @returns The elements, in the root view's order.
 */
export function seoHeadTags(seo: StorefrontSeo): SeoHeadTag[] {
  const tags: SeoHeadTag[] = [];
  const meta = (key: string, attributes: Record<string, string>): void => {
    tags.push({ key, tag: 'meta', attributes });
  };

  if (null !== seo.description) {
    meta('description', { name: 'description', content: seo.description });
  }

  if (null !== seo.robots) {
    meta('robots', { name: 'robots', content: seo.robots });
  }

  if (null !== seo.canonical) {
    tags.push({
      key: 'canonical',
      tag: 'link',
      attributes: { rel: 'canonical', href: seo.canonical },
    });
  }

  if (seo.openGraph && null !== seo.title) {
    meta('og:title', { property: 'og:title', content: seo.title });
    meta('og:type', { property: 'og:type', content: seo.type });
    meta('og:site_name', { property: 'og:site_name', content: seo.siteName });

    if (null !== seo.description) {
      meta('og:description', { property: 'og:description', content: seo.description });
    }

    if (null !== seo.canonical) {
      meta('og:url', { property: 'og:url', content: seo.canonical });
    }

    if (null !== seo.image) {
      meta('og:image', { property: 'og:image', content: seo.image });
      meta('twitter:card', { name: 'twitter:card', content: 'summary_large_image' });
    }
  }

  seo.schemas.forEach((schema, index) => {
    tags.push({
      key: `schema-${index}`,
      tag: 'script',
      attributes: { type: 'application/ld+json' },
      content: jsonLdText(schema),
    });
  });

  return tags;
}
