/**
 * Props of the order pages: the confirmation (`EcommerceStorefront/Order/Confirmation`),
 * the guest order lookup (`EcommerceStorefront/Order/Lookup`) and one
 * order's details (`EcommerceStorefront/Account/OrderShow`, also the guest
 * order view a signed link opens).
 *
 * Built by `Inertia\Presenters\OrderPresenter` and
 * `Inertia\Presenters\OrderShowPresenter` in the Composer package.
 *
 * @since 1.0.0
 */

import type { StorefrontAddress, StorefrontImage, StorefrontMoney } from './components';
import type { StorefrontPageProps } from './shared';

/**
 * The design-system color of an order status's soft badge.
 *
 * @since 1.0.0
 */
export type StorefrontOrderStatusColor = 'info' | 'success' | 'warning' | 'error' | 'neutral';

/**
 * An order's status badge. The label goes through the
 * `ap.ecommerceStorefrontInertia.order.statusLabel` filter.
 *
 * @since 1.0.0
 */
export interface StorefrontOrderStatus {
  /** The engine's system status, such as `processing`. */
  key: string;
  label: string;
  color: StorefrontOrderStatusColor;
  /** The icon at the badge's start, so the status doesn't rest on color. */
  icon: string;
}

/**
 * One line of a placed order.
 *
 * @since 1.0.0
 */
export interface StorefrontOrderLine {
  id: number;
  name: string;
  variant: string | null;
  /** "Label: Value" texts recorded when the order was placed; show `variant` when empty. */
  options: string[];
  sku: string | null;
  quantity: number;
  unit: StorefrontMoney;
  /** Unit × quantity, before discounts. */
  total: StorefrontMoney;
  /** A free gift a promotion added: price it "Free". */
  free: boolean;
  /** Null once the product is gone. */
  productId: number | null;
  /** The variant's image, else the product's; null shows a placeholder. */
  image: StorefrontImage | null;
}

/**
 * A digital download an order unlocked.
 *
 * @since 1.0.0
 */
export interface StorefrontOrderDownload {
  id: number;
  name: string;
  /** Downloads left; null for unlimited. */
  remaining: number | null;
  /** "Available until" date, formatted; null when it doesn't expire. */
  expires: string | null;
}

/**
 * An order's totals. Discounts are positive amounts, printed with a minus.
 *
 * @since 1.0.0
 */
export interface StorefrontOrderTotals {
  currency: string;
  subtotal: StorefrontMoney;
  discounts: Array<{ label: string; amount: StorefrontMoney; freeShipping: boolean }>;
  discount: StorefrontMoney;
  shipping: {
    /** `none`: nothing shipped (leave the row out); `free`; `chosen`: the rate's `label` and `amount`. */
    state: 'none' | 'free' | 'chosen';
    label: string | null;
    amount: StorefrontMoney;
  };
  tax: { amount: StorefrontMoney; estimated: boolean; inclusive: boolean };
  total: StorefrontMoney;
  /** What has been refunded; null when nothing has. */
  refunded: StorefrontMoney | null;
}

/**
 * What the shared order-details block draws.
 *
 * @since 1.0.0
 */
export interface StorefrontOrderDetails {
  id: number;
  number: string;
  /** When it was placed, formatted in the shopper's locale. */
  date: string;
  status: StorefrontOrderStatus;
  email: string;
  /** The shopper's note at checkout. */
  customerNote: string | null;
  lines: StorefrontOrderLine[];
  /** Units in the order. */
  itemCount: number;
  downloads: StorefrontOrderDownload[];
  shippingAddress: StorefrontAddress | null;
  /** Null when there is none, or when it is the shipping address (`billingSameAsShipping`). */
  billingAddress: StorefrontAddress | null;
  billingSameAsShipping: boolean;
  /** The gateway's name; null: "No payment needed". */
  paymentMethod: string | null;
  totals: StorefrontOrderTotals;
}

/**
 * One step of a shipment's progress.
 *
 * @since 1.0.0
 */
export interface StorefrontShipmentStep {
  label: string;
  date: string | null;
  state: 'complete' | 'current' | 'upcoming' | 'error';
}

/**
 * A shipment of an order.
 *
 * @since 1.0.0
 */
export interface StorefrontOrderShipment {
  id: number;
  carrier: string | null;
  /** As the shopper reads it ("In transit"). */
  status: string;
  tracking: string | null;
  /** An http(s) tracking link, else null. */
  url: string | null;
  /** The ship date, formatted. */
  shipped: string | null;
  /** Placed, Shipped, In transit (or Delivery problem), Delivered. */
  steps: StorefrontShipmentStep[];
}

/**
 * A refund that went through or is on its way.
 *
 * @since 1.0.0
 */
export interface StorefrontOrderRefund {
  id: number;
  amount: StorefrontMoney;
  date: string;
  pending: boolean;
}

/**
 * A note the store shared with the shopper.
 *
 * @since 1.0.0
 */
export interface StorefrontOrderNote {
  id: number;
  body: string;
  date: string;
  /** ISO 8601, for the time element. */
  datetime: string | null;
}

/**
 * An order as a row in a list (the account dashboard and order history).
 *
 * @since 1.0.0
 */
export interface StorefrontOrderRow {
  id: number;
  number: string;
  date: string;
  status: string;
  color: StorefrontOrderStatusColor;
  total: StorefrontMoney;
  /** Units in the order. */
  items: number;
  /** The order's account page; null when the account routes aren't registered. */
  url: string | null;
}

/**
 * The confirmation page's props.
 *
 * @since 1.0.0
 */
export interface OrderConfirmationProps {
  order: StorefrontOrderDetails;
  /** The signed-in shopper owns the order (else a guest came with a signed token). */
  owner: boolean;
  /** The order in the owner's account. */
  accountUrl: string | null;
  /** The owner's downloads page. */
  downloadsUrl: string | null;
  /** "Create an account", for a guest who isn't signed in. */
  registerUrl: string | null;
  /** "Look up this order later", for a guest. */
  lookupUrl: string | null;
  catalogUrl: string | null;
}

/**
 * The confirmation page's props, with the shared ones.
 *
 * @since 1.0.0
 */
export type OrderConfirmationPageProps = StorefrontPageProps<OrderConfirmationProps>;

/**
 * The guest order lookup's props. Post `email` and `order_number` to
 * `findUrl`; validation errors land on those fields.
 *
 * @since 1.0.0
 */
export interface OrderLookupProps {
  findUrl: string;
  /** The host's sign-in page, for a guest. */
  loginUrl: string | null;
  /** Why the last lookup failed; with `notFound`, mark the order number invalid. */
  failure: { message: string; notFound: boolean } | null;
}

/**
 * The guest order lookup's props, with the shared ones.
 *
 * @since 1.0.0
 */
export type OrderLookupPageProps = StorefrontPageProps<OrderLookupProps>;

/**
 * One order's page: the account order detail, or (read only) the guest
 * order view a signed link opens.
 *
 * @since 1.0.0
 */
export interface AccountOrderShowProps {
  order: StorefrontOrderDetails & {
    shipments: StorefrontOrderShipment[];
    refunds: StorefrontOrderRefund[];
    notes: StorefrontOrderNote[];
  };
  /** A guest viewing through a signed link: no "Buy again", a link back to the lookup. */
  readOnly: boolean;
  canBuyAgain: boolean;
  /** POST here to add the order's lines to the cart again. */
  buyAgainUrl: string | null;
  downloadsUrl: string | null;
  ordersUrl: string | null;
  lookupUrl: string | null;
  storeName: string;
}

/**
 * The order page's props, with the shared ones.
 *
 * @since 1.0.0
 */
export type AccountOrderShowPageProps = StorefrontPageProps<AccountOrderShowProps>;
