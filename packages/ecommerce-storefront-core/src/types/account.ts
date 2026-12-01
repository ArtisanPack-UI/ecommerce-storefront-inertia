/**
 * Props of the customer account pages: the dashboard
 * (`EcommerceStorefront/Account/Dashboard`), order history (`Account/Orders`),
 * address book (`Account/Addresses`), downloads (`Account/Downloads`), profile
 * (`Account/Profile`) and order claim (`Account/Claim`). One order's page
 * (`Account/OrderShow`) is typed in `./order`; on the account route it also
 * carries the `shell`.
 *
 * Built by the `Http\Controllers\Account\*` controllers and
 * `Inertia\Presenters\AccountShellPresenter` in the Composer package.
 *
 * @since 1.0.0
 */

import type { StorefrontPagination } from './catalog';
import type {
  StorefrontAddress,
  StorefrontAddressForm,
  StorefrontAddressValues,
  StorefrontSelectOption,
} from './components';
import type { AccountOrderShowProps, StorefrontOrderRow } from './order';
import type { StorefrontPageProps } from './shared';

/**
 * One entry of the account navigation: a core page (`dashboard`,
 * `orders.index`, `addresses`, `downloads`, `profile`, `claim`) or one a
 * satellite registered with the engine's `AccountMenuRegistry`
 * (`satellite-{key}`).
 *
 * @since 1.0.0
 */
export interface StorefrontAccountNavEntry {
  key: string;
  label: string;
  url: string;
  icon: string | null;
  /** The current page: mark it `aria-current="page"`. */
  active: boolean;
}

/**
 * Who is signed in, for the account sidebar.
 *
 * @since 1.0.0
 */
export interface StorefrontAccountShopper {
  /** The user's name, or their email when they have none. */
  name: string;
  email: string;
  /** Up to two initials for the avatar. */
  initials: string;
}

/**
 * The frame around every account page.
 *
 * @since 1.0.0
 */
export interface StorefrontAccountShell {
  /** The page's one h1. */
  title: string;
  shopper: StorefrontAccountShopper | null;
  entries: StorefrontAccountNavEntry[];
  /** POST here (with the CSRF token) to sign out; null leaves "Sign out" out. */
  signOutUrl: string | null;
}

/**
 * The `shell` prop every account page carries.
 *
 * @since 1.0.0
 */
export interface AccountShellProps {
  shell: StorefrontAccountShell;
}

/**
 * The dashboard's props.
 *
 * @since 1.0.0
 */
export interface AccountDashboardProps extends AccountShellProps {
  /** The name to greet; the greeting itself is `shell.title`. */
  name: string | null;
  /** The three latest orders. */
  orders: StorefrontOrderRow[];
  shippingAddress: StorefrontAddress | null;
  billingAddress: StorefrontAddress | null;
  /** The default billing address is the default shipping one. */
  billingSame: boolean;
  /** How many downloads are still usable. */
  downloads: number;
  /** Some details couldn't be loaded. */
  failed: boolean;
  /** Guest orders under the account's email it may claim; prompt when above 0. */
  claimable: number;
  claimUrl: string | null;
  ordersUrl: string | null;
  addressesUrl: string | null;
  downloadsUrl: string | null;
  catalogUrl: string | null;
  /** The host's profile and password screens. */
  profileUrl: string | null;
  passwordUrl: string | null;
}

/**
 * The order history's props. Filter with `?status=` and page with `?page=`.
 *
 * @since 1.0.0
 */
export interface AccountOrdersProps extends AccountShellProps {
  orders: StorefrontOrderRow[];
  /** Null without a customer record or when loading failed. */
  pagination: StorefrontPagination | null;
  /** The status group shown; `''` for every order. */
  status: string;
  filters: StorefrontSelectOption[];
  failed: boolean;
  catalogUrl: string | null;
}

/**
 * The address form's values in the address book.
 *
 * @since 1.0.0
 */
export type StorefrontAccountAddressForm = StorefrontAddressValues & {
  label: string;
  is_default_shipping: boolean;
  is_default_billing: boolean;
};

/**
 * One saved address.
 *
 * @since 1.0.0
 */
export interface StorefrontAccountAddress {
  id: number;
  label: string | null;
  address: StorefrontAddress;
  /** Street and city: name the address in its buttons for screen readers. */
  summary: string;
  defaultShipping: boolean;
  defaultBilling: boolean;
  /** The values to edit it with. */
  form: StorefrontAccountAddressForm;
  /** PATCH the form here. */
  updateUrl: string | null;
  /** DELETE here. */
  deleteUrl: string | null;
  /** POST `{ type: 'shipping' | 'billing' }` here. */
  defaultUrl: string | null;
}

/**
 * The address book's props. Errors come back keyed by field (`city`, `label`).
 *
 * @since 1.0.0
 */
export interface AccountAddressesProps extends AccountShellProps {
  addresses: StorefrontAccountAddress[];
  failed: boolean;
  /** A new address's values, in the store's country. */
  blankForm: StorefrontAccountAddressForm;
  /** The address form for the blank form's country. */
  form: StorefrontAddressForm;
  labelMax: number;
  /** POST a new address here. */
  storeUrl: string | null;
}

/**
 * Whether a file can be downloaded now.
 *
 * @since 1.0.0
 */
export type StorefrontDownloadState = 'available' | 'expired' | 'exhausted';

/**
 * One downloadable file.
 *
 * @since 1.0.0
 */
export interface StorefrontAccountDownload {
  id: number;
  product: string;
  file: string;
  version: string | null;
  /** The order number. */
  order: string | null;
  /** Downloads left; null for unlimited. */
  remaining: number | null;
  /** The formatted expiry date; null for none. */
  expires: string | null;
  state: StorefrontDownloadState;
  /** Play it in the browser rather than download it. */
  streaming: boolean;
  /** A signed link, valid for minutes; null when not available. */
  url: string | null;
  /** POST here for a fresh signed link (a page left open past `url`'s lifetime). */
  linkUrl: string | null;
}

/**
 * Whether a licence key is usable.
 *
 * @since 1.0.0
 */
export type StorefrontLicenceState = 'active' | 'expired' | 'revoked';

/**
 * One licence key.
 *
 * @since 1.0.0
 */
export interface StorefrontAccountLicence {
  id: number;
  product: string;
  variant: string | null;
  key: string;
  activations: number;
  /** Null for unlimited. */
  limit: number | null;
  expires: string | null;
  state: StorefrontLicenceState;
}

/**
 * A paginated list on the downloads page. The pages use the `downloads` and
 * `licences` query keys.
 *
 * @since 1.0.0
 */
export interface StorefrontAccountList<TItem> {
  items: TItem[];
  pagination: StorefrontPagination | null;
}

/**
 * The downloads page's props.
 *
 * @since 1.0.0
 */
export interface AccountDownloadsProps extends AccountShellProps {
  downloads: StorefrontAccountList<StorefrontAccountDownload>;
  licences: StorefrontAccountList<StorefrontAccountLicence>;
  failed: boolean;
  catalogUrl: string | null;
}

/**
 * The profile form's values.
 *
 * @since 1.0.0
 */
export interface StorefrontAccountProfile {
  first_name: string;
  last_name: string;
  phone: string;
  accepts_marketing: boolean;
}

/**
 * A notification category's label; `locked` ones are always sent.
 *
 * @since 1.0.0
 */
export interface StorefrontNotificationCategory {
  label: string;
  description: string | null;
  locked: boolean;
}

/**
 * The profile page's props.
 *
 * @since 1.0.0
 */
export interface AccountProfileProps extends AccountShellProps {
  profile: StorefrontAccountProfile;
  /** Channel => category => on, for the categories a shopper can switch. */
  preferences: Record<string, Record<string, boolean>>;
  /** The email the shopper signs in with. */
  email: string | null;
  /** Marketing can only be switched on with consent. */
  consented: boolean;
  /** Channel => label. */
  channels: Record<string, string>;
  /** Every category, including the locked transactional one. */
  categories: Record<string, StorefrontNotificationCategory>;
  profileUrl: string | null;
  passwordUrl: string | null;
  /** PATCH the profile here. */
  updateUrl: string | null;
  /** PATCH `{ preferences }` here. */
  preferencesUrl: string | null;
}

/**
 * The claim page's props. The form posts `order_number` and `postal_code`.
 *
 * @since 1.0.0
 */
export interface AccountClaimProps extends AccountShellProps {
  claimUrl: string | null;
  ordersUrl: string | null;
  /** The last claim's result. */
  claimed: { count: number; number: string } | null;
  failure: string | null;
}

/**
 * The account pages' props, with the shared ones.
 *
 * @since 1.0.0
 */
export type AccountDashboardPageProps = StorefrontPageProps<AccountDashboardProps>;
export type AccountOrdersPageProps = StorefrontPageProps<AccountOrdersProps>;
export type AccountAddressesPageProps = StorefrontPageProps<AccountAddressesProps>;
export type AccountDownloadsPageProps = StorefrontPageProps<AccountDownloadsProps>;
export type AccountProfilePageProps = StorefrontPageProps<AccountProfileProps>;
export type AccountClaimPageProps = StorefrontPageProps<AccountClaimProps>;

/**
 * One order's page on the account route: the order props plus the shell
 * (the guest order view has no shell).
 *
 * @since 1.0.0
 */
export type AccountOrderPageProps = StorefrontPageProps<
  AccountOrderShowProps & Partial<AccountShellProps>
>;
