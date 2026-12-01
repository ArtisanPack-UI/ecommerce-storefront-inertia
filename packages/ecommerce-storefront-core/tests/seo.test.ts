import {
  __,
  getLocale,
  jsonLdText,
  loadPageTranslations,
  seoDocumentTitle,
  seoHeadTags,
  setTranslations,
} from '../src';
import type { StorefrontSeo } from '../src';

const productSeo: StorefrontSeo = {
  title: 'Linen shirt',
  description: 'A breezy shirt.',
  canonical: 'https://shop.test/shop/products/linen-shirt',
  robots: null,
  image: 'https://shop.test/linen.jpg',
  type: 'product',
  siteName: 'Acme',
  openGraph: true,
  schemas: [{ '@context': 'https://schema.org', '@type': 'Product', name: 'Linen shirt' }],
};

afterEach(() => {
  setTranslations({}, 'en');
});

describe('seoDocumentTitle', () => {
  it('puts the store name after the page title', () => {
    expect(seoDocumentTitle(productSeo)).toBe('Linen shirt · Acme');
  });

  it('falls back to the page title, then "Shop"', () => {
    expect(seoDocumentTitle({ ...productSeo, title: null }, 'Your cart')).toBe('Your cart · Acme');
    expect(seoDocumentTitle({ ...productSeo, title: null })).toBe('Shop · Acme');
  });

  it('translates the "Shop" fallback', () => {
    setTranslations({ Shop: 'Laden' }, 'de');

    expect(seoDocumentTitle({ ...productSeo, title: null })).toBe('Laden · Acme');
  });
});

describe('seoHeadTags', () => {
  it("lists the tags in the root view's order", () => {
    expect(seoHeadTags(productSeo).map((tag) => tag.key)).toEqual([
      'description',
      'canonical',
      'og:title',
      'og:type',
      'og:site_name',
      'og:description',
      'og:url',
      'og:image',
      'twitter:card',
      'schema-0',
    ]);
  });

  it('gives a private page robots and no Open Graph tags', () => {
    const tags = seoHeadTags({
      ...productSeo,
      title: null,
      description: null,
      canonical: null,
      image: null,
      robots: 'noindex, nofollow',
      openGraph: false,
      schemas: [],
    });

    expect(tags).toEqual([
      { key: 'robots', tag: 'meta', attributes: { name: 'robots', content: 'noindex, nofollow' } },
    ]);
  });

  it('prints JSON-LD as a script', () => {
    const script = seoHeadTags(productSeo).find((tag) => 'script' === tag.tag);

    expect(script?.attributes).toEqual({ type: 'application/ld+json' });
    expect(JSON.parse(script?.content ?? '')).toEqual(productSeo.schemas[0]);
  });
});

describe('jsonLdText', () => {
  it("can't close its script element", () => {
    const text = jsonLdText({ name: 'Mug </script><script>alert(1)</script> & co' });

    expect(text).not.toContain('</script>');
    expect(text).not.toContain('&');
    expect(JSON.parse(text)).toEqual({ name: 'Mug </script><script>alert(1)</script> & co' });
  });
});

describe('loadPageTranslations', () => {
  it('reads the translations and locale from the page props', () => {
    const loaded = loadPageTranslations({
      props: { ecommerceStorefront: { locale: 'fr', translations: { Shop: 'Boutique', Bad: 3 } } },
    });

    expect(loaded).toBe(true);
    expect(__('Shop')).toBe('Boutique');
    expect(__('Bad')).toBe('Bad');
    expect(getLocale()).toBe('fr');
  });

  it("clears the previous page's translations when the page carries none", () => {
    setTranslations({ Shop: 'Tienda' }, 'es');

    expect(loadPageTranslations({ props: { ecommerceStorefront: { locale: 'fr' } } })).toBe(false);
    expect(__('Shop')).toBe('Shop');
    expect(getLocale()).toBe('fr');

    setTranslations({ Shop: 'Tienda' }, 'es');

    expect(loadPageTranslations({ props: {} })).toBe(false);
    expect(__('Shop')).toBe('Shop');
    expect(getLocale()).toBe('en');
  });
});
