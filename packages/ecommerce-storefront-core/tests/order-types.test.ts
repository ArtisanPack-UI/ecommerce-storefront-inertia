import { describe, expect, it } from 'vitest';
import type {
  AccountOrderShowProps,
  OrderLookupProps,
  StorefrontMoney,
  StorefrontOrderDetails,
} from '../src';

/*
 * Type-level fixtures in the shapes the server's order presenters send
 * (`tsc` checks them through `npm run type-check`).
 */

const money = (amount: number, formatted: string): StorefrontMoney => ({
  amount,
  currency: 'USD',
  formatted,
  magnitude: formatted,
  negative: false,
  equivalent: null,
});

const details: StorefrontOrderDetails = {
  id: 1,
  number: 'ORD-1001',
  date: 'October 8, 2026',
  status: { key: 'processing', label: 'Processing', color: 'info', icon: 'clock' },
  email: 'ada@example.test',
  customerNote: null,
  lines: [
    {
      id: 1,
      name: 'Mug',
      variant: null,
      options: [],
      sku: 'SKU-1',
      quantity: 2,
      unit: money(2000, '$20.00'),
      total: money(4000, '$40.00'),
      free: false,
      productId: 1,
      image: null,
    },
  ],
  itemCount: 2,
  downloads: [],
  shippingAddress: { lines: ['Ada Lovelace', '1 Main Street'], phone: null },
  billingAddress: null,
  billingSameAsShipping: true,
  paymentMethod: null,
  totals: {
    currency: 'USD',
    subtotal: money(4000, '$40.00'),
    discounts: [],
    discount: money(0, '$0.00'),
    shipping: { state: 'chosen', label: 'Standard', amount: money(500, '$5.00') },
    tax: { amount: money(0, '$0.00'), estimated: false, inclusive: false },
    total: money(4500, '$45.00'),
    refunded: null,
  },
};

const show: AccountOrderShowProps = {
  order: {
    ...details,
    shipments: [
      {
        id: 1,
        carrier: 'UPS',
        status: 'In transit',
        tracking: '1Z999',
        url: null,
        shipped: null,
        steps: [{ label: 'Placed', date: null, state: 'complete' }],
      },
    ],
    refunds: [],
    notes: [],
  },
  readOnly: true,
  canBuyAgain: false,
  buyAgainUrl: null,
  downloadsUrl: null,
  ordersUrl: null,
  lookupUrl: '/shop/order-lookup',
  storeName: 'Store',
};

const lookup: OrderLookupProps = {
  findUrl: '/shop/order-lookup',
  loginUrl: null,
  failure: { message: 'Not found', notFound: true },
};

describe('order prop types', () => {
  it('describe the order pages the server sends', () => {
    expect(show.order.lines[0]?.total.formatted).toBe('$40.00');
    expect(lookup.failure?.notFound).toBe(true);
  });
});
