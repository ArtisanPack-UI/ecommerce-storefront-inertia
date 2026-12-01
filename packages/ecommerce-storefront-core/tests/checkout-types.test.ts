import { describe, expect, it } from 'vitest';
import type {
  CheckoutIndexProps,
  PaymentDriver,
  StorefrontMoney,
  StripePaymentElementDriverProps,
} from '../src';

/*
 * Type-level fixtures in the shapes `CheckoutPagePresenter` sends (`tsc`
 * checks them through `npm run type-check`), plus runtime checks that read
 * them the way a checkout screen would.
 */

const money = (amount: number, formatted: string): StorefrontMoney => ({
  amount,
  currency: 'USD',
  formatted,
  magnitude: formatted,
  negative: false,
  equivalent: null,
});

const address = {
  first_name: 'Ada',
  last_name: 'Lovelace',
  country_code: 'US',
  address1: '1 Main Street',
  city: 'Springfield',
  region_code: 'IL',
  postal_code: '62701',
};

const page: Omit<CheckoutIndexProps, 'ecommerceStorefront' | 'errors'> = {
  layout: 'multi_step',
  step: 'payment',
  progress: 6,
  steps: [
    {
      key: 'contact',
      label: 'Contact',
      component: null,
      number: 1,
      complete: true,
      current: false,
      reachable: true,
      completeUrl: null,
    },
    {
      key: 'address',
      label: 'Address',
      component: null,
      number: 2,
      complete: true,
      current: false,
      reachable: true,
      completeUrl: null,
    },
    {
      key: 'shipping',
      label: 'Shipping',
      component: null,
      number: 3,
      complete: true,
      current: false,
      reachable: true,
      completeUrl: null,
    },
    {
      key: 'age-check',
      label: 'Date of birth',
      component: 'age-check',
      number: 4,
      complete: true,
      current: false,
      reachable: true,
      completeUrl: '/shop/checkout/steps/age-check',
    },
    {
      key: 'review',
      label: 'Review order',
      component: null,
      number: 5,
      complete: true,
      current: false,
      reachable: true,
      completeUrl: null,
    },
    {
      key: 'payment',
      label: 'Payment',
      component: null,
      number: 6,
      complete: false,
      current: true,
      reachable: true,
      completeUrl: null,
    },
  ],
  status: {
    unavailable: null,
    signInRequired: false,
    needsAccount: false,
    isGuest: true,
    placedOrder: null,
    adjustments: [],
    announcement: 'Step 6 of 6: Payment',
  },
  forms: {
    email: 'ada@example.test',
    marketingConsent: false,
    shipping: address,
    billing: address,
    billingSameAsShipping: true,
    savedShipping: 'new',
    savedBilling: 'new',
    rate: '1:flat-rate',
    gateway: 'stripe',
    note: '',
    acceptTerms: true,
    createAccount: false,
  },
  address: {
    ships: true,
    savedAddresses: [],
    canSave: false,
    shippingForm: null,
    billingForm: null,
  },
  shipping: {
    rates: [
      {
        id: '1:flat-rate',
        label: 'Standard',
        amount: money(500, '$5.00'),
        estimate: '3–5 business days',
      },
    ],
    notice: null,
    chosen: { id: '1:flat-rate', label: 'Standard', amount: 500, currency: 'USD' },
  },
  review: {
    termsUrl: '/terms',
    offersAccount: true,
    noteMaxLength: 2000,
    summary: { terms: true, account: false, note: false },
  },
  payment: {
    required: true,
    methods: [{ key: 'stripe', label: 'Card', description: null, icon: 'credit-card' }],
    setup: {
      gateway: 'stripe',
      label: 'Card',
      reference: 'pi_1',
      driver: 'stripe-payment-element',
      component: 'stripe-payment-element',
      props: {
        available: true,
        publishableKey: 'pk_test_1',
        clientSecret: 'pi_1_secret',
        locale: 'auto',
        appearance: {},
        returnUrl: '/shop/checkout/return',
      } satisfies StripePaymentElementDriverProps,
    },
    token: 'nonce.1700000000.signature',
    confirmed: false,
    stranded: null,
    problem: null,
    gatewayLabel: 'Card',
  },
  placement: null,
  summary: null,
  problems: {},
  errorLabels: { email: 'Email', 'shipping.city': 'Shipping address: City' },
  urls: {
    checkout: '/shop/checkout',
    contact: '/shop/checkout/contact',
    address: '/shop/checkout/address',
    shippingRate: '/shop/checkout/shipping-rate',
    shipping: '/shop/checkout/shipping',
    review: '/shop/checkout/review',
    gateway: '/shop/checkout/gateway',
    paymentConfirmed: '/shop/checkout/payment/confirmed',
    paymentFailed: '/shop/checkout/payment/failed',
    paymentPayable: '/shop/checkout/payment/payable',
    place: '/shop/checkout/place',
    return: '/shop/checkout/return',
    addressFormat: '/shop/address-format',
    cart: '/shop/cart',
    login: null,
    register: null,
  },
};

const confirming: PaymentDriver<StripePaymentElementDriverProps> = {
  mount: () => undefined,
  confirm: async (context) =>
    (await context.stillPayable())
      ? { status: 'confirmed', reference: context.payment.reference }
      : { status: 'failed', message: 'changed' },
};

describe('checkout prop types', () => {
  it('finds the open step and the satellite steps to render', () => {
    expect(page.steps.find((step) => step.current)?.number).toBe(page.progress);
    expect(
      page.steps.filter((step) => null !== step.component).map((step) => step.completeUrl),
    ).toEqual(['/shop/checkout/steps/age-check']);
  });

  it('hands the payment driver its session and props', async () => {
    const setup = page.payment.setup;

    expect(setup?.component).toBe('stripe-payment-element');

    const result = await confirming.confirm({
      payment: setup as NonNullable<typeof setup> & { props: StripePaymentElementDriverProps },
      returnUrl: page.urls.return,
      stillPayable: async () => true,
    });

    expect(result).toEqual({ status: 'confirmed', reference: 'pi_1' });
  });
});
