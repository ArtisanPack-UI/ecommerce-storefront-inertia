/**
 * Props of the checkout page (`EcommerceStorefront/Checkout/Index`) and
 * the payment-driver contract.
 *
 * Built by `Inertia\Presenters\CheckoutPagePresenter` from
 * `Support\CheckoutFlow` in the Composer package. Every step posts to its
 * route in `urls` and is redirected back to the checkout on the step to
 * show next (`?step=`), with the step's errors in the shared `errors` prop
 * (keyed as below) and the live-region message in `status.announcement`.
 *
 * @since 1.0.0
 */

import type { StorefrontAddressForm, StorefrontAddressValues, StorefrontMoney } from './components';
import type { StorefrontCartSummary } from './cart';
import type { StorefrontOrderDetails } from './order';
import type { StorefrontPageProps } from './shared';

/**
 * `multi_step` (a progress bar and one open step) or `single_page` (every
 * section, the ones after an unfinished step disabled).
 *
 * @since 1.0.0
 */
export type StorefrontCheckoutLayout = 'multi_step' | 'single_page';

/**
 * A core step key; satellites add their own (`ap.ecommerceStorefrontInertia.checkout.steps`).
 *
 * @since 1.0.0
 */
export type StorefrontCheckoutCoreStep = 'contact' | 'address' | 'shipping' | 'review' | 'payment';

/**
 * One checkout step.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutStep {
  key: StorefrontCheckoutCoreStep | (string & {});
  label: string;
  /** A satellite step's client `checkoutSteps` registry key; null for core steps. */
  component: string | null;
  /** 1-based position. */
  number: number;
  complete: boolean;
  current: boolean;
  /** Every step before it is done, so it can be opened (`?step=`). */
  reachable: boolean;
  /** Where a satellite step posts once the shopper has done it; null for core steps. */
  completeUrl: string | null;
}

/**
 * What the page says above the steps.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutStatus {
  /** Why checkout can't be shown (no cart page to send the shopper back to). */
  unavailable: string | null;
  /** Guest checkout is off: show sign in / register (`urls.login`, `urls.register`) instead of the steps. */
  signInRequired: boolean;
  /** Guests fill in checkout but must sign in or register before paying. */
  needsAccount: boolean;
  isGuest: boolean;
  /** The order number, when the order was placed and there is no confirmation page. */
  placedOrder: string | null;
  /** One message per line starting checkout had to reduce or remove. */
  adjustments: string[];
  /** For a polite live region ("Step 2 of 5: Address", "Shipping updated. Total: $35.00."). */
  announcement: string | null;
}

/**
 * What the step forms start from.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutForms {
  email: string;
  marketingConsent: boolean;
  shipping: StorefrontAddressValues;
  billing: StorefrontAddressValues;
  billingSameAsShipping: boolean;
  /** A saved address id, or `new`. */
  savedShipping: string;
  savedBilling: string;
  /** The chosen shipping rate id. */
  rate: string;
  /** The chosen gateway key. */
  gateway: string;
  note: string;
  acceptTerms: boolean;
  createAccount: boolean;
}

/**
 * A saved address the shopper can pick (signed-in shoppers); the last is
 * "Use a new address" (`id: 'new'`, `address: null`).
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutSavedAddress {
  id: string;
  name: string;
  hint: string | null;
  /** The address's fields, to fill the form with; the server reads the saved address itself. */
  address: StorefrontAddressValues | null;
}

/**
 * The address step.
 *
 * Posts `{ shipping, billing, billing_same_as_shipping, saved_shipping,
 * saved_billing, save_to_address_book }` to `urls.address`; errors are
 * keyed `shipping.city`, `billing.postal_code`, … or `address` for the
 * engine's refusal.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutAddressStep {
  /** False for carts that don't ship: the step asks only for a billing address. */
  ships: boolean;
  savedAddresses: StorefrontCheckoutSavedAddress[];
  /** A signed-in shopper may save a new address to their address book. */
  canSave: boolean;
  /** The forms for the countries in `forms`; ask `urls.addressFormat` when the country changes. */
  shippingForm: StorefrontAddressForm | null;
  billingForm: StorefrontAddressForm | null;
}

/**
 * A quoted shipping rate.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutRate {
  id: string;
  label: string;
  amount: StorefrontMoney;
  /** "3–5 business days". */
  estimate: string | null;
}

/**
 * The shipping step. Choosing a rate posts `{ rate }` to
 * `urls.shippingRate` (applied straight away, the totals update);
 * continuing posts it to `urls.shipping`. Errors are keyed `rate`.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutShippingStep {
  /** Null until quoted (the step isn't open); empty when nothing ships to the address. */
  rates: StorefrontCheckoutRate[] | null;
  /** Why the shopper has to choose a rate again. */
  notice: string | null;
  /**
   * The rate on the cart. `amount` is the rate's own price in minor units;
   * the totals show what is charged (zero under free shipping).
   */
  chosen: { id: string; label: string; amount: number; currency: string } | null;
}

/**
 * The review step. Posts `{ note, accept_terms, create_account, password }`
 * to `urls.review`; errors are keyed `note`, `accept_terms`, `password`,
 * or `review` (a step before it isn't done). The password is never sent
 * back.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutReviewStep {
  /** Show the terms checkbox, linking here; null for none. */
  termsUrl: string | null;
  /** A guest may ask for an account with the order. */
  offersAccount: boolean;
  noteMaxLength: number;
  /** What the finished review shows under its title; null before review. */
  summary: { terms: boolean; account: boolean; note: boolean } | null;
}

/**
 * A payment method card.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutPaymentMethod {
  /** The gateway key; choosing it posts `{ gateway }` to `urls.gateway`. */
  key: string;
  label: string;
  /** From `ap.ecommerceStorefrontInertia.checkout.paymentMethod`. */
  description: string | null;
  icon: string | null;
}

/**
 * The payment session the payment driver renders.
 *
 * @since 1.0.0
 */
export interface StorefrontPaymentSetup<TProps extends object = Record<string, unknown>> {
  /** The gateway key. */
  gateway: string;
  /** The gateway's name ("Pay with …"). */
  label: string;
  /** The payment session's reference: what the driver reports confirmed. */
  reference: string;
  /** The driver the gateway's client config names. */
  driver: string;
  /** The client `paymentDrivers` registry key to render. */
  component: string;
  /** The driver's props (the PHP registry's props callable, or the gateway's client config). */
  props: TProps;
}

/**
 * The payment step: the last step, where confirming the payment places
 * the order.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutPaymentStep {
  /** False for a free order: show "Place order" (POST `urls.place` with `{ token }`). */
  required: boolean;
  methods: StorefrontCheckoutPaymentMethod[];
  /** The driver to render; null until a gateway is chosen, or when the payment can't be set up. */
  setup: StorefrontPaymentSetup | null;
  /** The one-time token placing the order carries (`payment.confirmed` and `place`). */
  token: string | null;
  /** The payment is confirmed: show "Place order" instead of the driver. */
  confirmed: boolean;
  /** A payment arrived that can't place the order: tell the shopper not to pay again. */
  stranded: { title: string; message: string } | null;
  /** What happened to a placed order's payment, above the driver. */
  problem: string | null;
  gatewayLabel: string | null;
}

/**
 * An order placed whose payment isn't finished (the bank asked to confirm
 * it, or it was declined): the payment step shows its payment again.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutPlacement {
  number: string;
  order: StorefrontOrderDetails | null;
}

/**
 * Where the checkout posts, and the pages it links to (null when a route
 * isn't registered).
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutUrls {
  checkout: string | null;
  contact: string | null;
  address: string | null;
  shippingRate: string | null;
  shipping: string | null;
  review: string | null;
  gateway: string | null;
  paymentConfirmed: string | null;
  paymentFailed: string | null;
  paymentPayable: string | null;
  place: string | null;
  return: string | null;
  addressFormat: string | null;
  cart: string | null;
  login: string | null;
  register: string | null;
}

/**
 * Props of `EcommerceStorefront/Checkout/Index`.
 *
 * @since 1.0.0
 */
export type CheckoutIndexProps = StorefrontPageProps<{
  layout: StorefrontCheckoutLayout;
  /** The open step (multi-step) or the one to focus (single page). */
  step: string;
  /** The open step's number, for the progress bar. */
  progress: number;
  steps: StorefrontCheckoutStep[];
  status: StorefrontCheckoutStatus;
  /** Null when the steps aren't shown (sign-in required, placed, unavailable). */
  forms: StorefrontCheckoutForms | null;
  address: StorefrontCheckoutAddressStep;
  shipping: StorefrontCheckoutShippingStep;
  review: StorefrontCheckoutReviewStep;
  payment: StorefrontCheckoutPaymentStep;
  placement: StorefrontCheckoutPlacement | null;
  /** The order summary; null for a placed order (see `placement.order`). */
  summary: StorefrontCartSummary | null;
  /** Problems setting the open step up (rates that couldn't be quoted, a gateway that can't be shown), keyed like `errors`. */
  problems: Record<string, string>;
  /** Readable names of the error keys, for the error summary. */
  errorLabels: Record<string, string>;
  urls: StorefrontCheckoutUrls;
}>;

/**
 * What a payment driver reports when the shopper pays.
 *
 * - `confirmed`: the provider confirmed the payment session `reference`;
 *   the storefront posts it to `urls.paymentConfirmed` with the token, and
 *   the server checks it with the gateway and places the order.
 * - `redirect`: leave for the provider's page (`url`); it comes back to
 *   `urls.return`.
 * - `failed`: the payment didn't go through; `message` is shown as plain
 *   text and the storefront posts to `urls.paymentFailed`.
 *
 * @since 1.0.0
 */
export type PaymentDriverResult =
  | { status: 'confirmed'; reference: string }
  | { status: 'redirect'; url: string }
  | { status: 'failed'; message: string };

/**
 * What the storefront gives a payment driver when it mounts it.
 *
 * @since 1.0.0
 */
export interface PaymentDriverContext<TProps extends object = Record<string, unknown>> {
  /** The session to pay and the driver's props. */
  payment: StorefrontPaymentSetup<TProps>;
  /** Where Stripe-style redirects come back to (`urls.return`). */
  returnUrl: string | null;
  /**
   * Asks the server whether the session still pays for the order (POST
   * `urls.paymentPayable`), so a total changed in another tab isn't
   * charged. Resolves false when it doesn't; the storefront reloads the
   * payment step.
   */
  stillPayable(): Promise<boolean>;
}

/**
 * The contract a payment driver implements, in either stack. The React or
 * Vue component registered under the driver's key in the `paymentDrivers`
 * registry wraps it: it calls `mount()` once its element is in the page,
 * `confirm()` when the shopper presses pay, and shows `error()`'s message.
 *
 * ```ts
 * const driver: PaymentDriver<{ redirectUrl: string | null }> = {
 *   mount: () => undefined,
 *   confirm: async ({ payment }) =>
 *     payment.props.redirectUrl
 *       ? { status: 'redirect', url: payment.props.redirectUrl }
 *       : { status: 'failed', message: __("This payment method isn't available.") },
 * };
 * ```
 *
 * @since 1.0.0
 */
export interface PaymentDriver<TProps extends object = Record<string, unknown>> {
  /** Sets the provider's UI up in `element` (Stripe's Payment Element mounts here). */
  mount(element: HTMLElement | null, context: PaymentDriverContext<TProps>): void | Promise<void>;
  /** Takes the payment; resolves how it went. */
  confirm(context: PaymentDriverContext<TProps>): Promise<PaymentDriverResult>;
  /** Shows a failure the storefront learned of (a refusal from the server). */
  error?(message: string): void;
  /** Tears the provider's UI down. */
  unmount?(): void;
}

/**
 * Props of the core `redirect` driver.
 *
 * @since 1.0.0
 */
export interface RedirectPaymentDriverProps {
  /** The provider's page; null when missing or not http(s): the method isn't available. */
  redirectUrl: string | null;
}

/**
 * Props of the core `stripe-payment-element` driver: what Stripe.js
 * (`@stripe/stripe-js`'s `loadStripe()`) needs to mount the Payment
 * Element. No card data passes through the server.
 *
 * @since 1.0.0
 */
export interface StripePaymentElementDriverProps {
  /** False without a publishable key or client secret: the method isn't available. */
  available: boolean;
  publishableKey: string;
  clientSecret: string;
  /** `auto` unless the gateway names one. */
  locale: string;
  appearance: Record<string, unknown>;
  /** Stripe's `return_url` for payment methods that redirect. */
  returnUrl: string | null;
}
