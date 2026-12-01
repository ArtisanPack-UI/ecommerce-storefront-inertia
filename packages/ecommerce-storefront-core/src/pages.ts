/**
 * Stack-neutral page names and the page-resolver convention.
 *
 * Every storefront page name is `EcommerceStorefront/` followed by the screen's path
 * (`EcommerceStorefront/Product/Show`), the names the Composer package's
 * controllers render. `@artisanpack-ui/ecommerce-storefront-react` and
 * `@artisanpack-ui/ecommerce-storefront-vue` each build their
 * `resolveEcommerceStorefrontPage()` with {@link createPageResolver}.
 *
 * @since 1.0.0
 */

/**
 * The prefix every storefront page name starts with.
 *
 * @since 1.0.0
 */
export const ECOMMERCE_STOREFRONT_PAGE_PREFIX = 'EcommerceStorefront/';

/**
 * Whether an Inertia page name belongs to the storefront.
 *
 * @since 1.0.0
 *
 * @param name - The page name Inertia asks for.
 * @returns True for `EcommerceStorefront/…` names.
 */
export function isEcommerceStorefrontPage(name: string): boolean {
  return (
    name.startsWith(ECOMMERCE_STOREFRONT_PAGE_PREFIX) &&
    name.length > ECOMMERCE_STOREFRONT_PAGE_PREFIX.length
  );
}

/**
 * A page module loader, as `import.meta.glob()` returns them.
 *
 * @since 1.0.0
 */
export type PageLoader<TPage> = () => Promise<TPage | { default: TPage }>;

/**
 * Thrown when no page is registered under a requested name.
 *
 * @since 1.0.0
 */
export class EcommerceStorefrontPageNotFoundError extends Error {
  /**
   * The page name that was asked for.
   *
   * @since 1.0.0
   */
  public readonly pageName: string;

  constructor(pageName: string) {
    super(`No ecommerce storefront page is registered as "${pageName}".`);
    this.name = 'EcommerceStorefrontPageNotFoundError';
    this.pageName = pageName;
  }
}

/**
 * Options for {@link createPageResolver}.
 *
 * @since 1.0.0
 */
export interface PageResolverOptions {
  /**
   * A path prefix to strip from the keys, such as `./pages/` for the keys
   * `import.meta.glob('./pages/**\/*.tsx')` returns.
   */
  base?: string;
}

const PAGE_EXTENSION = /\.(?:[cm]?[jt]sx?|vue)$/;

/**
 * The page name a loader key stands for.
 *
 * @param key - The key, such as `./pages/Product/Show.tsx`, `Product/Show` or `EcommerceStorefront/Product/Show`.
 * @param base - The prefix to strip.
 * @returns The full page name.
 */
function pageNameFor(key: string, base: string): string {
  let name = '' !== base && key.startsWith(base) ? key.slice(base.length) : key;

  name = name.replace(PAGE_EXTENSION, '');

  return isEcommerceStorefrontPage(name) ? name : ECOMMERCE_STOREFRONT_PAGE_PREFIX + name;
}

/**
 * Builds a resolver from a map of page names to loaders.
 *
 * Keys are page paths, with or without the `EcommerceStorefront/` prefix: the
 * `import.meta.glob()` result of a pages folder works as it is, given that
 * folder as `base` (`./pages/Product/Show.tsx` serves
 * `EcommerceStorefront/Product/Show`). The resolver unwraps a module's default
 * export.
 *
 * @since 1.0.0
 *
 * @param pages - Page keys mapped to loaders.
 * @param options - Resolver options.
 * @returns `(name) => Promise<page>`, rejecting with {@link EcommerceStorefrontPageNotFoundError} for unknown names.
 */
export function createPageResolver<TPage>(
  pages: Record<string, PageLoader<TPage>>,
  options: PageResolverOptions = {},
): (name: string) => Promise<TPage> {
  const base = options.base ?? '';
  const loaders = new Map<string, PageLoader<TPage>>();

  for (const [key, loader] of Object.entries(pages)) {
    loaders.set(pageNameFor(key, base), loader);
  }

  return async (name: string): Promise<TPage> => {
    const loader = loaders.get(name);

    if (undefined === loader) {
      throw new EcommerceStorefrontPageNotFoundError(name);
    }

    const module = await loader();

    if (null !== module && 'object' === typeof module && 'default' in module) {
      return (module as { default: TPage }).default;
    }

    return module as TPage;
  };
}
