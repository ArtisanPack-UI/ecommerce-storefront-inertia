/**
 * Prop types shared by every storefront page.
 *
 * Each feature area adds the props of its pages in its own module as it is
 * ported. The server builds `ecommerceStorefront` in `Support\SharedProps`.
 *
 * @since 1.0.0
 */

/**
 * A toast queued on the server (`Support\Toasts`).
 *
 * @since 1.0.0
 */
export interface StorefrontToast {
  title: string;
  description: string | null;
  color: 'success' | 'warning' | 'error' | 'info';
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
 * The `ecommerceStorefront` prop shared with every storefront page.
 *
 * @since 1.0.0
 */
export interface EcommerceStorefrontSharedProps {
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
