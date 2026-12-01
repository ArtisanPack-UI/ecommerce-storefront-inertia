import {
  ECOMMERCE_STOREFRONT_PAGE_PREFIX,
  EcommerceStorefrontPageNotFoundError,
  createPageResolver,
  isEcommerceStorefrontPage,
} from '../src';

describe('isEcommerceStorefrontPage', () => {
  it.each([
    ['EcommerceStorefront/Catalog/Index', true],
    ['EcommerceStorefront/Orders/Show', true],
    ['EcommerceStorefront/', false],
    ['CatalogIndex', false],
    ['EcommerceStorefrontX/Catalog/Index', false],
  ])('%s → %s', (name, expected) => {
    expect(isEcommerceStorefrontPage(name)).toBe(expected);
  });

  it('matches the prefix the controllers use', () => {
    expect(ECOMMERCE_STOREFRONT_PAGE_PREFIX).toBe('EcommerceStorefront/');
  });
});

describe('createPageResolver', () => {
  const CatalogIndex = { name: 'CatalogIndex' };
  const ProductShow = { name: 'ProductShow' };

  it('resolves short and full keys, unwrapping default exports', async () => {
    const resolve = createPageResolver<object>({
      'Catalog/Index': () => Promise.resolve({ default: CatalogIndex }),
      'EcommerceStorefront/Product/Show': () => Promise.resolve(ProductShow),
    });

    await expect(resolve('EcommerceStorefront/Catalog/Index')).resolves.toBe(CatalogIndex);
    await expect(resolve('EcommerceStorefront/Product/Show')).resolves.toBe(ProductShow);
  });

  it('rejects an unknown page with its name', async () => {
    const resolve = createPageResolver<object>({});

    await expect(resolve('EcommerceStorefront/Nope')).rejects.toBeInstanceOf(
      EcommerceStorefrontPageNotFoundError,
    );
    await expect(resolve('EcommerceStorefront/Nope')).rejects.toMatchObject({
      pageName: 'EcommerceStorefront/Nope',
    });
  });

  it('maps import.meta.glob keys under a base folder to page names', async () => {
    const resolve = createPageResolver<object>(
      {
        './pages/Catalog/Index.tsx': () => Promise.resolve({ default: CatalogIndex }),
        './pages/Product/Show.vue': () => Promise.resolve({ default: ProductShow }),
      },
      { base: './pages/' },
    );

    await expect(resolve('EcommerceStorefront/Catalog/Index')).resolves.toBe(CatalogIndex);
    await expect(resolve('EcommerceStorefront/Product/Show')).resolves.toBe(ProductShow);
  });
});
