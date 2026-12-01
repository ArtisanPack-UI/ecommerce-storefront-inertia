import type {
  CartIndexProps,
  StorefrontCartDrawer,
  StorefrontCartMerge,
  StorefrontMoney,
  StorefrontShippingQuote,
} from '../src';

/*
 * Type-level fixtures in the shapes the server's cart presenters send
 * (`tsc` checks them through `npm run type-check`), plus runtime checks
 * that read them the way a cart screen would.
 */

const money = (amount: number, formatted: string): StorefrontMoney => ({
  amount,
  currency: 'USD',
  formatted,
  magnitude: formatted,
  negative: false,
  equivalent: null,
});

const cart: CartIndexProps['cart'] = {
  lines: [
    {
      id: 7,
      name: 'Mug',
      url: '/shop/products/mug',
      image: { url: '/storage/mug.jpg', srcset: null, alt: 'Mug' },
      options: ['Colour: Red'],
      quantity: 2,
      maxQuantity: 10000,
      unit: money(1250, '$12.50'),
      total: money(2500, '$25.00'),
      free: false,
      unsellable: null,
      short: false,
    },
    {
      id: 8,
      name: 'Lamp',
      url: null,
      image: null,
      options: [],
      quantity: 5,
      maxQuantity: 10000,
      unit: money(3000, '$30.00'),
      total: money(15000, '$150.00'),
      free: false,
      unsellable: 'Only 2 are left in stock.',
      short: true,
    },
  ],
  count: 7,
  totals: {
    currency: 'USD',
    subtotal: money(17500, '$175.00'),
    discounts: [{ label: 'Spring sale', amount: money(1750, '$17.50'), freeShipping: false }],
    discount: money(1750, '$17.50'),
    shipping: { state: 'chosen', label: 'Express', amount: money(1500, '$15.00') },
    tax: { amount: money(0, '$0.00'), estimated: false, inclusive: false },
    total: money(17250, '$172.50'),
  },
  coupon: 'SAVE10',
  requiresShipping: true,
  checkoutBlocked: 'short',
};

const page: CartIndexProps = {
  cart,
  showTitle: true,
  showCoupon: true,
  estimate: {
    country: 'US',
    region: 'IL',
    postcode: '60601',
    selectedRate: '3:flat-rate',
    format: {
      country: 'US',
      regions: [{ value: 'IL', label: 'Illinois' }],
      regionLabel: 'State',
      postcodeLabel: 'ZIP code',
      postcodeRequired: true,
      postcodeHint: null,
    },
  },
  countries: [{ value: 'US', label: 'United States' }],
  urls: { catalog: '/shop', checkout: null },
  sections: [{ key: 'cross-sells', component: 'related-products', props: { type: 'cross_sell' } }],
  feedback: {
    announcement: 'Cart updated. Total: $172.50.',
    removedLine: null,
    restoredLineId: null,
  },
};

const drawer: StorefrontCartDrawer = {
  ...cart,
  freeShipping: { unlocked: false, remaining: '$35.00', percent: 30 },
  urls: { cart: '/shop/cart', checkout: null, catalog: '/shop' },
  feedback: {
    announcement: null,
    removedLine: { name: 'Mug', undoable: true },
    restoredLineId: null,
  },
};

const quote: StorefrontShippingQuote = {
  rates: [{ id: '3:flat-rate', label: 'Express', amount: money(1500, '$15.00') }],
  announcement: '1 shipping option found.',
};

const merge: StorefrontCartMerge = {
  guestCurrency: 'USD',
  accountCurrency: 'EUR',
  url: '/shop/cart/merge',
  choices: [
    { value: 'cancel_merge', label: "Don't merge", variant: 'ghost' },
    { value: 'switch_to_account_currency', label: 'Switch to EUR', variant: 'outline' },
    { value: 'keep_guest_currency', label: 'Keep USD', variant: 'solid' },
  ],
};

describe('cart prop types', () => {
  it('keeps a short line editable while it blocks checkout', () => {
    const editable = page.cart.lines.filter((line) => null === line.unsellable || line.short);

    expect(editable).toHaveLength(2);
    expect(page.cart.checkoutBlocked).toBe('short');
  });

  it('shares the summary between the cart page and the drawer', () => {
    expect(drawer.lines).toBe(cart.lines);
    expect(drawer.freeShipping?.percent).toBe(30);
    expect(quote.rates?.[0]?.amount.formatted).toBe('$15.00');
    expect(merge.choices[merge.choices.length - 1]?.variant).toBe('solid');
  });
});
