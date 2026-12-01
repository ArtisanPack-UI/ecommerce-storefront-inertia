import { describe, expect, it } from 'vitest';
import type {
  AccountAddressesProps,
  AccountClaimProps,
  AccountDashboardProps,
  AccountDownloadsProps,
  AccountOrdersProps,
  AccountProfileProps,
  StorefrontAccountShell,
  StorefrontMoney,
} from '../src';

/*
 * Type-level fixtures in the shapes the server's account controllers send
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

const shell: StorefrontAccountShell = {
  title: 'Orders',
  shopper: { name: 'Dana Reyes', email: 'dana@example.test', initials: 'DR' },
  entries: [
    { key: 'dashboard', label: 'Dashboard', url: '/account', icon: 'layout-grid', active: false },
    { key: 'orders.index', label: 'Orders', url: '/account/orders', icon: 'package', active: true },
    {
      key: 'satellite-wishlist',
      label: 'Wishlist',
      url: '/account/wishlist',
      icon: null,
      active: false,
    },
  ],
  signOutUrl: '/logout',
};

const row = {
  id: 1,
  number: 'ORD-1001',
  date: 'October 8, 2026',
  status: 'Processing',
  color: 'info' as const,
  total: money(4500, '$45.00'),
  items: 2,
  url: '/account/orders/1',
};

const dashboard: AccountDashboardProps = {
  shell: { ...shell, title: 'Welcome back, Ada.' },
  name: 'Ada',
  orders: [row],
  shippingAddress: { lines: ['Ada Lovelace', '1 Main Street'], phone: null },
  billingAddress: null,
  billingSame: true,
  downloads: 2,
  failed: false,
  claimable: 0,
  claimUrl: null,
  ordersUrl: '/account/orders',
  addressesUrl: '/account/addresses',
  downloadsUrl: '/account/downloads',
  catalogUrl: '/shop',
  profileUrl: null,
  passwordUrl: null,
};

const orders: AccountOrdersProps = {
  shell,
  orders: [row],
  pagination: {
    currentPage: 1,
    lastPage: 1,
    perPage: 10,
    total: 1,
    from: 1,
    to: 1,
    prevUrl: null,
    nextUrl: null,
  },
  status: '',
  filters: [
    { value: '', label: 'All orders' },
    { value: 'open', label: 'Open' },
  ],
  failed: false,
  catalogUrl: '/shop',
};

const form = {
  first_name: 'Ada',
  last_name: 'Lovelace',
  country_code: 'US',
  address1: '1 Main Street',
  city: 'Springfield',
  region_code: 'IL',
  postal_code: '62701',
  label: 'Home',
  is_default_shipping: true,
  is_default_billing: false,
};

const addresses: AccountAddressesProps = {
  shell,
  addresses: [
    {
      id: 1,
      label: 'Home',
      address: { lines: ['Ada Lovelace', '1 Main Street'], phone: null },
      summary: '1 Main Street, Springfield',
      defaultShipping: true,
      defaultBilling: false,
      form,
      updateUrl: '/account/addresses/1',
      deleteUrl: '/account/addresses/1',
      defaultUrl: '/account/addresses/1/default',
    },
  ],
  failed: false,
  blankForm: { ...form, label: '', is_default_shipping: false },
  form: { countries: [], fields: [], format: {} as AccountAddressesProps['form']['format'] },
  labelMax: 120,
  storeUrl: '/account/addresses',
};

const downloads: AccountDownloadsProps = {
  shell,
  downloads: {
    items: [
      {
        id: 1,
        product: 'Field guide',
        file: 'Field guide PDF',
        version: '2.1',
        order: 'ORD-1001',
        remaining: 3,
        expires: null,
        state: 'available',
        streaming: false,
        url: '/account/downloads/1?signature=x',
        linkUrl: '/account/downloads/1/link',
      },
    ],
    pagination: null,
  },
  licences: {
    items: [
      {
        id: 1,
        product: 'Photo app',
        variant: null,
        key: 'ABCDE',
        activations: 2,
        limit: 5,
        expires: null,
        state: 'active',
      },
    ],
    pagination: null,
  },
  failed: false,
  catalogUrl: null,
};

const profile: AccountProfileProps = {
  shell,
  profile: { first_name: 'Ada', last_name: 'Lovelace', phone: '', accepts_marketing: false },
  preferences: { mail: { 'shipping-updates': true, marketing: false } },
  email: 'ada@example.test',
  consented: false,
  channels: { mail: 'Email' },
  categories: { transactional: { label: 'Orders and account', description: null, locked: true } },
  profileUrl: null,
  passwordUrl: null,
  updateUrl: '/account/profile',
  preferencesUrl: '/account/profile/preferences',
};

const claim: AccountClaimProps = {
  shell,
  claimUrl: '/account/claim',
  ordersUrl: '/account/orders',
  claimed: { count: 2, number: 'ORD-1001' },
  failure: null,
};

describe('account prop types', () => {
  it('describe the account pages the server sends', () => {
    expect(dashboard.orders[0]?.total.formatted).toBe('$45.00');
    expect(orders.shell.entries.find((entry) => entry.active)?.key).toBe('orders.index');
    expect(addresses.addresses[0]?.form.label).toBe('Home');
    expect(downloads.downloads.items[0]?.state).toBe('available');
    expect(profile.categories.transactional?.locked).toBe(true);
    expect(claim.claimed?.count).toBe(2);
  });
});
