/**
 * Props of the cart page (`EcommerceStorefront/Cart/Index`), the cart
 * drawer and the cart merge prompt.
 *
 * Built by `Inertia\Presenters\CartPresenter`, `CartPagePresenter`,
 * `CartDrawerPresenter` and `CartMergePresenter` in the Composer package.
 * The checkout's order summary and the Cart Contents block reuse
 * `StorefrontCartSummary`.
 *
 * @since 1.0.0
 */

import type {
  StorefrontAddressFormat,
  StorefrontMoney,
  StorefrontSelectOption,
} from './components';
import type { StorefrontRelatedProducts } from './product';
import type { StorefrontPageProps, StorefrontToast } from './shared';

/**
 * A cart line's thumbnail.
 *
 * @since 1.0.0
 */
export interface StorefrontCartLineImage {
  url: string;
  srcset: string | null;
  alt: string;
}

/**
 * A cart line.
 *
 * Its quantity is changed with PATCH `cart.lines.update` (`{ quantity }`,
 * 0 removes it) and it is removed with DELETE `cart.lines.destroy`; a
 * refusal comes back as the `quantities.{id}` error.
 *
 * @since 1.0.0
 */
export interface StorefrontCartLine {
  id: number;
  name: string;
  /** The product page; null once the product is no longer shown. */
  url: string | null;
  image: StorefrontCartLineImage | null;
  /** "Label: Value" texts summarizing the line's options, joined with " · ". */
  options: string[];
  quantity: number;
  /** The most one line may hold. */
  maxQuantity: number;
  unit: StorefrontMoney;
  total: StorefrontMoney;
  /** A free gift from a promotion: "Free", no stepper. */
  free: boolean;
  /** Why the line can't be bought, or null when it can. */
  unsellable: string | null;
  /** The line only asks for more than the stock left: keep the stepper so it can be lowered. */
  short: boolean;
}

/**
 * How shipping shows in the totals: `none` when nothing ships, `free` from
 * a promotion, `chosen` for an estimate the shopper picked, else
 * `checkout` ("Calculated at checkout").
 *
 * @since 1.0.0
 */
export type StorefrontCartShippingState = 'none' | 'free' | 'chosen' | 'checkout';

/**
 * A cart's totals.
 *
 * @since 1.0.0
 */
export interface StorefrontCartTotals {
  currency: string;
  subtotal: StorefrontMoney;
  /** Each promotion's discount. */
  discounts: Array<{ label: string; amount: StorefrontMoney; freeShipping: boolean }>;
  discount: StorefrontMoney;
  shipping: {
    state: StorefrontCartShippingState;
    /** The chosen rate's label. */
    label: string | null;
    amount: StorefrontMoney;
  };
  tax: {
    amount: StorefrontMoney;
    /** "Tax (estimated)" until the engine knows a destination. */
    estimated: boolean;
    /** Prices include tax. */
    inclusive: boolean;
  };
  total: StorefrontMoney;
}

/**
 * Why checkout is blocked: `short` ("Lower the quantities marked to check
 * out.") or `unsellable` ("Remove the items that can't be bought to check
 * out."); null when it isn't.
 *
 * @since 1.0.0
 */
export type StorefrontCheckoutBlocked = 'short' | 'unsellable' | null;

/**
 * A cart's lines and totals (`CartPresenter::summary()`).
 *
 * @since 1.0.0
 */
export interface StorefrontCartSummary {
  lines: StorefrontCartLine[];
  /** Units, not lines. */
  count: number;
  /** Null for an empty cart. */
  totals: StorefrontCartTotals | null;
  /** The applied coupon code. */
  coupon: string | null;
  requiresShipping: boolean;
  checkoutBlocked: StorefrontCheckoutBlocked;
}

/**
 * What the previous cart change did, for the live region and focus.
 *
 * @since 1.0.0
 */
export interface StorefrontCartFeedback {
  /** "Cart updated. Total: $30.00.", for a polite live region. */
  announcement: string | null;
  /** The line just removed; `undoable` offers "Undo" (POST `cart.undo`). */
  removedLine: { name: string; undoable: boolean } | null;
  /** The line "Undo" brought back, to move focus to. */
  restoredLineId: number | null;
}

/**
 * The cart drawer's free-shipping meter.
 *
 * @since 1.0.0
 */
export interface StorefrontFreeShipping {
  unlocked: boolean;
  /** "Add :amount more for free shipping", formatted; null once unlocked. */
  remaining: string | null;
  /** 0–100. */
  percent: number;
}

/**
 * The cart drawer's contents: the top-level `ecommerceStorefrontCart`
 * prop. It is optional: ask for it with a partial reload,
 * `only: ['ecommerceStorefront', 'ecommerceStorefrontCart']`, when the
 * drawer opens and with every change made in it. It comes with the page
 * right after an add when `ecommerceStorefront.cart.open` is true.
 *
 * @since 1.0.0
 */
export interface StorefrontCartDrawer extends StorefrontCartSummary {
  freeShipping: StorefrontFreeShipping | null;
  urls: { cart: string | null; checkout: string | null; catalog: string | null };
  feedback: StorefrontCartFeedback;
}

/**
 * A shipping rate quoted by POST `cart.shipping-rates` (JSON).
 *
 * @since 1.0.0
 */
export interface StorefrontShippingRate {
  id: string;
  label: string;
  amount: StorefrontMoney;
}

/**
 * POST `cart.shipping-rates`'s answer (`{ country, region?, postcode? }`;
 * 422 with `errors.country|region|rate`, 429 when throttled with
 * `rates: null` and the throttle `toasts`). Choose a rate with POST
 * `cart.shipping` (the destination plus `rate`).
 *
 * @since 1.0.0
 */
export interface StorefrontShippingQuote {
  rates: StorefrontShippingRate[] | null;
  announcement: string;
  /** The throttle toast, on a 429 answer only. */
  toasts?: StorefrontToast[];
}

/**
 * The cart page's shipping estimate: the destination and rate chosen
 * earlier, and the country's address format.
 *
 * @since 1.0.0
 */
export interface StorefrontCartEstimate {
  country: string;
  region: string;
  postcode: string;
  selectedRate: string | null;
  format: StorefrontAddressFormat;
}

/**
 * A section below the cart: a `cartSections` registry key and its props.
 * A `related-products` section fills from `relatedProducts[key]`.
 *
 * @since 1.0.0
 */
export interface StorefrontCartSection {
  key: string;
  component: string;
  props: Record<string, unknown>;
}

/**
 * The cart page's props. Coupons: POST `cart.coupon` / DELETE
 * `cart.coupon.destroy` with `{ code }` (error `code`).
 *
 * @since 1.0.0
 */
export interface CartIndexProps {
  cart: StorefrontCartSummary;
  /** Show "Your cart" with the item count. */
  showTitle: boolean;
  showCoupon: boolean;
  /** Null when nothing in the cart ships. */
  estimate: StorefrontCartEstimate | null;
  countries: StorefrontSelectOption[];
  urls: { catalog: string | null; checkout: string | null };
  sections: StorefrontCartSection[];
  /** Deferred (group `related`): suggestions by section key. */
  relatedProducts?: Record<string, StorefrontRelatedProducts>;
  feedback: StorefrontCartFeedback;
}

/**
 * The cart page's props, with the shared ones.
 *
 * @since 1.0.0
 */
export type CartIndexPageProps = StorefrontPageProps<CartIndexProps> & {
  ecommerceStorefrontCart?: StorefrontCartDrawer;
};

/**
 * The cart merge prompt (`ecommerceStorefront.cartMerge`): an alertdialog
 * Escape and the backdrop can't dismiss. Each choice posts its `value` as
 * `resolution` to `url`; the primary (`solid`) choice is last and focused
 * first.
 *
 * @since 1.0.0
 */
export interface StorefrontCartMerge {
  guestCurrency: string;
  accountCurrency: string;
  url: string;
  choices: Array<{
    value: 'cancel_merge' | 'switch_to_account_currency' | 'keep_guest_currency';
    label: string;
    variant: 'ghost' | 'outline' | 'solid';
  }>;
}
