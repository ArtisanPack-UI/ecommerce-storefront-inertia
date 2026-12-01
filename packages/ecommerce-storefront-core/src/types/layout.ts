/**
 * The storefront layout's props: the keys of the `ecommerceStorefront`
 * shared prop the header and footer draw (`Inertia\Presenters\LayoutPresenter`).
 *
 * @since 1.0.0
 */

import type { StorefrontCartMerge } from './cart';
import type { StorefrontCurrencySwitcher } from './components';

/**
 * A header navigation link.
 *
 * @since 1.0.0
 */
export interface StorefrontNavLink {
  label: string;
  url: string;
  /** Whether it is the page the shopper is on (or a category under it). */
  current: boolean;
}

/**
 * A footer link.
 *
 * @since 1.0.0
 */
export interface StorefrontFooterLink {
  label: string;
  url: string;
}

/**
 * A footer link column (`shop`, `help`, `account`, or one a filter added).
 *
 * @since 1.0.0
 */
export interface StorefrontFooterColumn {
  key: string;
  title: string;
  links: StorefrontFooterLink[];
}

/**
 * A header action slot, rendered from the `headerActions` client registry
 * under `component`.
 *
 * @since 1.0.0
 */
export interface StorefrontHeaderAction {
  key: string;
  component: string;
}

/**
 * The layout keys of the `ecommerceStorefront` shared prop.
 *
 * @since 1.0.0
 */
export interface StorefrontLayout {
  /** The store's name, two-letter mark, home URL and tagline. */
  store: {
    name: string;
    mark: string;
    url: string;
    tagline: string | null;
  };
  /** The header's store navigation ("Shop all" and the top-level categories). */
  navigation: StorefrontNavLink[];
  /** The footer's link columns. */
  footer: StorefrontFooterColumn[];
  /** The header's action slots, in order (`currency`, `account`, `cart` by default). */
  headerActions: StorefrontHeaderAction[];
  /** The header's account link: "Account" when signed in, else "Sign in"; null without the route. */
  account: { url: string; label: string; signedIn: boolean } | null;
  /** The host's auth routes (`auth.*`); null when a route isn't registered. */
  auth: {
    login: string | null;
    register: string | null;
    logout: string | null;
    profile: string | null;
    password: string | null;
  };
  /** The search page and whether "/" focuses the header search. */
  search: { url: string | null; shortcut: boolean };
  /**
   * The cart page and the number of units in the cart. The drawer's lines
   * are the separate `ecommerceStorefrontCart` prop (`StorefrontCartDrawer`).
   */
  cart: {
    url: string | null;
    count: number;
    /** True right after an add when `cart.after_add` is `drawer`: open the cart drawer. */
    open: boolean;
  };
  /** The cart merge prompt, while a signed-in shopper's carts wait to be combined. */
  cartMerge: StorefrontCartMerge | null;
  /** The currency switcher. */
  currency: StorefrontCurrencySwitcher;
}
