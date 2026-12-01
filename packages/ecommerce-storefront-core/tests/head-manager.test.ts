/**
 * The root view prints the page's title and SEO tags on the first load
 * (`resources/views/partials/seo.blade.php`), and the React or Vue layout
 * then renders the `ecommerceStorefront.seo` prop with Inertia's `<Head>`.
 * These tests replay that hand-over with Inertia's real head manager, for
 * Inertia 2 (`inertia` attribute, or `data-inertia` behind its future flag)
 * and Inertia 3 (`data-inertia`), and check that the server's tags are
 * replaced instead of staying beside the client's.
 *
 * `fixtures/seo-head.html` is exactly what the root view prints for a
 * product page; `tests/Feature/Seo/SeoTest.php` in the Composer package
 * fails when it drifts (rerun it with UPDATE_FIXTURES=1).
 */
import * as inertiaV3 from '@inertiajs/core';
import * as inertiaV2 from 'inertia-core-v2';
import { seoDocumentTitle, seoHeadTags } from '../src';
import type { SeoHeadTag, StorefrontSeo } from '../src';
import serverHead from './fixtures/seo-head.html?raw';

/** The next page's `seo` prop: another product, after a client visit. */
const nextSeo: StorefrontSeo = {
  title: 'Wool scarf',
  description: 'A warm scarf.',
  canonical: 'http://localhost/shop/products/wool-scarf',
  robots: null,
  image: null,
  type: 'product',
  siteName: 'Acme',
  openGraph: true,
  schemas: [{ '@context': 'https://schema.org', '@type': 'Product', name: 'Wool scarf' }],
};

interface HeadManager {
  createProvider: () => { update: (elements: string[]) => void };
}

type CreateHeadManager = (
  isServer: boolean,
  titleCallback: (title: string) => string,
  onUpdate: (elements: string[]) => void,
) => HeadManager;

const escape = (value: string): string =>
  value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

/** One tag as the `<Head>` component hands it to the head manager. */
function headElement(tag: SeoHeadTag, attribute: string): string {
  const attributes = Object.entries(tag.attributes)
    .map(([name, value]) => ` ${name}="${escape(value)}"`)
    .join('');
  const open = `<${tag.tag} ${attribute}="${tag.key}"${attributes}>`;

  return 'meta' === tag.tag || 'link' === tag.tag
    ? open
    : `${open}${tag.content ?? ''}</${tag.tag}>`;
}

/** Runs one client render of `seo` through a head manager and waits for its debounced write. */
async function renderClientHead(
  createHeadManager: CreateHeadManager,
  attribute: string,
  seo: StorefrontSeo,
): Promise<void> {
  const provider = createHeadManager(
    false,
    (title) => title,
    () => undefined,
  ).createProvider();

  provider.update([
    `<title ${attribute}="">${escape(seoDocumentTitle(seo))}</title>`,
    ...seoHeadTags(seo).map((tag) => headElement(tag, attribute)),
  ]);

  await new Promise((resolve) => setTimeout(resolve, 20));
}

const cases: Array<[string, CreateHeadManager, string, () => void]> = [
  [
    'Inertia 3',
    inertiaV3.createHeadManager as unknown as CreateHeadManager,
    'data-inertia',
    () => undefined,
  ],
  [
    'Inertia 2',
    inertiaV2.createHeadManager as unknown as CreateHeadManager,
    'inertia',
    () => undefined,
  ],
  [
    'Inertia 2 with future.useDataInertiaHeadAttribute',
    inertiaV2.createHeadManager as unknown as CreateHeadManager,
    'data-inertia',
    () => inertiaV2.config.set('future.useDataInertiaHeadAttribute', true),
  ],
];

describe.each(cases)(
  'the root view hands its head tags over to %s',
  (_name, createHeadManager, attribute, setUp) => {
    beforeEach(() => {
      setUp();
      document.head.innerHTML = serverHead;
    });

    afterEach(() => {
      inertiaV2.config.set('future.useDataInertiaHeadAttribute', false);
      document.head.innerHTML = '';
    });

    it('starts from the tags the root view printed', () => {
      expect(document.title).toBe('Linen shirt · Acme');
      expect(document.head.querySelectorAll('script[type="application/ld+json"]')).toHaveLength(2);
    });

    it("replaces every server tag with the client's, leaving no stale copy", async () => {
      await renderClientHead(createHeadManager, attribute, nextSeo);

      const head = document.head;

      expect(head.querySelectorAll('title')).toHaveLength(1);
      expect(document.title).toBe('Wool scarf · Acme');
      expect(head.querySelectorAll('meta[name="description"]')).toHaveLength(1);
      expect(head.querySelector('meta[name="description"]')?.getAttribute('content')).toBe(
        'A warm scarf.',
      );
      expect(head.querySelectorAll('link[rel="canonical"]')).toHaveLength(1);
      expect(head.querySelector('link[rel="canonical"]')?.getAttribute('href')).toBe(
        'http://localhost/shop/products/wool-scarf',
      );
      expect(head.querySelectorAll('meta[property="og:title"]')).toHaveLength(1);
      expect(head.querySelector('meta[property="og:title"]')?.getAttribute('content')).toBe(
        'Wool scarf',
      );

      const schemas = [...head.querySelectorAll('script[type="application/ld+json"]')].map(
        (script) => JSON.parse(script.textContent ?? ''),
      );

      expect(schemas).toEqual([
        { '@context': 'https://schema.org', '@type': 'Product', name: 'Wool scarf' },
      ]);
      expect(head.innerHTML).not.toContain('Linen shirt');
    });
  },
);
