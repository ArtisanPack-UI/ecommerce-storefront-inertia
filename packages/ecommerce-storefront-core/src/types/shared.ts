/**
 * Prop types shared by every storefront page.
 *
 * Each feature area adds the props of its pages in its own module as it is
 * ported. The server builds `ecommerceStorefront` in `Support\SharedProps`.
 *
 * @since 1.0.0
 */

import type { StorefrontLayout } from './layout';
import type { StorefrontSeo } from './seo';

/**
 * A toast queued on the server (`Support\Toasts`, built by `ToastPayload`),
 * the same toast the Livewire storefront's toaster shows.
 *
 * @since 1.0.0
 */
export interface StorefrontToast {
  title: string;
  description: string | null;
  color: 'success' | 'warning' | 'error' | 'info';
  /** `inverse`: the dark toast for a removal with Undo. Absent for the default. */
  variant?: 'inverse';
  /** A toast with the id of one still showing replaces it. */
  id?: string;
  /** An icon in place of the color's status icon. */
  icon?: string;
  /**
   * One button; a toast with an action stays until dismissed. Without
   * `method` it opens `url`; with `method: 'post'` it sends an Inertia POST
   * visit to `url` (a path on this site), as the cart's "Undo" does.
   */
  action?: { label: string; url: string; method?: 'post' };
}

/**
 * One route group's naming.
 *
 * @since 1.0.0
 */
export interface StorefrontRouteGroup {
  /** The route-name prefix, such as `artisanpack.ecommerce.storefront.`. */
  namePrefix: string;
  /** The group's home URL (the catalog, or the account dashboard); null when that route is not registered. */
  base: string | null;
}

/**
 * The `ecommerceStorefront` prop shared with every storefront page: the
 * locale, the route naming and the queued toasts, plus the layout's keys
 * ({@link StorefrontLayout}).
 *
 * @since 1.0.0
 */
export interface EcommerceStorefrontSharedProps extends StorefrontLayout {
  /** The app locale, such as `pt_BR`. */
  locale: string;
  /** The locale's text direction. */
  direction: 'ltr' | 'rtl';
  /** The route naming of the storefront and customer account groups. */
  routes: {
    storefront: StorefrontRouteGroup;
    account: StorefrontRouteGroup;
  };
  /** Toasts to show once, queued by the previous request. */
  toasts: StorefrontToast[];
  /** The page's search-engine tags, for the layout's `<Head>`. */
  seo: StorefrontSeo;
  /**
   * The locale's translations, only on a full page load the SSR server may
   * render (it can't read the root view's translations element); see
   * {@link loadPageTranslations}.
   */
  translations?: Record<string, string>;
  /** Keys added by the `ap.ecommerceStorefrontInertia.sharedProps` filter. */
  [key: string]: unknown;
}

/**
 * The props of a storefront page: its own props plus the shared ones.
 *
 * @since 1.0.0
 */
export type StorefrontPageProps<TProps extends object = Record<string, never>> = TProps & {
  ecommerceStorefront: EcommerceStorefrontSharedProps;
  errors: Record<string, string>;
};
