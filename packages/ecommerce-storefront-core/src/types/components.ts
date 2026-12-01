/**
 * Prop types of the storefront's shared components: the data the server
 * presenters (`Inertia\Presenters\*`) build for the React and Vue versions of
 * ecommerce-storefront-livewire's `<x-artisanpack-ec-*>` components.
 *
 * Components with no server data (EmptyState, Quantity, RatingInput,
 * SearchBox, Skeleton, Toaster, Field) have their options typed here too, so
 * both stacks take the same props.
 *
 * @since 1.0.0
 */

/**
 * A design-system status color.
 *
 * @since 1.0.0
 */
export type StorefrontStatusColor = 'success' | 'warning' | 'error' | 'info';

/**
 * An amount (`MoneyPresenter`). A null `formatted` is "no amount": a dash
 * read as "No amount". A negative amount shows a true minus sign "−" before
 * `magnitude`, with a visually hidden "Minus".
 *
 * @since 1.0.0
 */
export interface StorefrontMoney {
  /** Minor units. */
  amount: number | null;
  currency: string;
  /** With the minus sign for a negative amount. */
  formatted: string | null;
  /** Without its sign. */
  magnitude: string | null;
  negative: boolean;
  /** The same amount in another currency ("≈ $28.00"), formatted, signed. */
  equivalent: string | null;
}

/**
 * Which state a price is drawn in.
 *
 * @since 1.0.0
 */
export type StorefrontPriceKind = 'unavailable' | 'range' | 'sale' | 'free' | 'regular';

/**
 * A price (`PricePresenter`), formatted on the server.
 *
 * @since 1.0.0
 */
export interface StorefrontPrice {
  kind: StorefrontPriceKind;
  /** The price (for `range`, the lowest variant price). */
  amount: string | null;
  /** The struck-through compare-at price, for `sale`. */
  was: string | null;
  /** The range's bounds, for `range`. */
  min: string | null;
  max: string | null;
  onSale: boolean;
  /** ":percent% off", for `sale`, when it rounds to at least 1. */
  percentOff: number | null;
  /** "incl. VAT" / "excl. VAT", when the price has a tax label. */
  taxNote: string | null;
  currency: string | null;
}

/**
 * The engine's stock statuses.
 *
 * @since 1.0.0
 */
export type StorefrontStockStatusKey = 'in_stock' | 'low_stock' | 'backorder' | 'out_of_stock';

/**
 * A stock status (`StockStatusPresenter`).
 *
 * @since 1.0.0
 */
export interface StorefrontStockStatus {
  status: StorefrontStockStatusKey;
  quantity: number | null;
  /** "In stock", "Low stock" / "Only 3 left", "Available on backorder", "Out of stock". */
  label: string;
  icon: string;
  color: StorefrontStatusColor;
  /** Whether it can be added to the cart. */
  purchasable: boolean;
}

/**
 * A rating summary (`RatingSummaryPresenter`). With `count` 0 the page shows
 * "No reviews yet", or nothing when it hides an empty summary.
 *
 * @since 1.0.0
 */
export interface StorefrontRatingSummary {
  /** 0–5. */
  rating: number;
  /** The rating to one decimal in the app locale. */
  formatted: string;
  /** Whole stars to fill. */
  stars: number;
  /** Stars to the nearest half. */
  starValue: number;
  count: number;
  /** ":count reviews". */
  countText: string;
  /** "(:count)", for the compact summary. */
  compactCount: string;
  /** "Rated 4.5 out of 5, 12 reviews". */
  spokenLabel: string;
  /** Where the summary links (the reviews), when safe. */
  href: string | null;
}

/**
 * An image with its responsive sources.
 *
 * @since 1.0.0
 */
export interface StorefrontImage {
  url: string;
  srcset: string | null;
  alt: string;
  /** The intrinsic size, when known; reserve the card's default otherwise. */
  width: number | null;
  height: number | null;
}

/**
 * A product card's call to action.
 *
 * @since 1.0.0
 */
export type StorefrontProductCardCta = 'add' | 'options' | 'sold_out' | null;

/**
 * A product card (`ProductCardPresenter`).
 *
 * @since 1.0.0
 */
export interface StorefrontProductCard {
  id: number;
  name: string;
  url: string | null;
  image: StorefrontImage | null;
  category: string | null;
  price: StorefrontPrice;
  /** Shows the "Sale" badge. */
  onSale: boolean;
  stock: StorefrontStockStatus;
  soldOut: boolean;
  rating: StorefrontRatingSummary;
  cta: StorefrontProductCardCta;
  /** Extra labels on the image. */
  badges: string[];
  /** Client component keys from the `productCardActions` registry. */
  actions: string[];
  headingLevel: 2 | 3 | 4 | 5 | 6;
}

/**
 * A category grid tile.
 *
 * @since 1.0.0
 */
export interface StorefrontCategoryTile {
  id: number;
  name: string;
  url: string | null;
  image: (StorefrontImage & { full: string }) | null;
  /** Visible products in the category and every category under it. */
  count: number;
}

/**
 * A category grid (`CategoryGridPresenter`).
 *
 * @since 1.0.0
 */
export interface StorefrontCategoryGrid {
  tiles: StorefrontCategoryTile[];
  /** Columns from the large breakpoint. */
  columns: number;
  showCounts: boolean;
  showImages: boolean;
  heading: string | null;
}

/**
 * A gallery image.
 *
 * @since 1.0.0
 */
export interface StorefrontGalleryItem extends StorefrontImage {
  key: string;
  mediaId: number | null;
  /** The full-size image for the lightbox. */
  full: string;
}

/**
 * A product gallery (`GalleryPresenter`).
 *
 * @since 1.0.0
 */
export interface StorefrontGallery {
  /** The product name: the default alt text and the lightbox caption. */
  name: string;
  items: StorefrontGalleryItem[];
  active: number;
  thumbnails: 'bottom' | 'start' | 'end' | 'none';
  zoom: boolean;
}

/**
 * A swatch option (`OptionsPresenter::swatches()`).
 *
 * @since 1.0.0
 */
export interface StorefrontSwatchOption {
  value: string;
  label: string;
  /** A hex color swatch. */
  color: string | null;
  /** An image swatch's URL. */
  image: string | null;
  count: number | null;
  meta: string | null;
  selected: boolean;
  disabled: boolean;
  soldOut: boolean;
  /** Why it is disabled. */
  reason: string | null;
}

/**
 * A choice card option (`OptionsPresenter::choiceCards()`).
 *
 * @since 1.0.0
 */
export interface StorefrontChoiceCardOption {
  value: string;
  label: string;
  hint: string | null;
  meta: string | null;
  image: { url: string; srcset: string | null; alt: string } | null;
  selected: boolean;
  disabled: boolean;
  reason: string | null;
}

/**
 * A select option (`OptionsPresenter::selectOptions()`).
 *
 * @since 1.0.0
 */
export interface StorefrontSelectOption {
  value: string;
  label: string;
  disabled?: true;
}

/**
 * An address as display lines (`AddressPresenter`).
 *
 * @since 1.0.0
 */
export interface StorefrontAddress {
  lines: string[];
  phone: string | null;
}

/**
 * The address fields a form edits.
 *
 * @since 1.0.0
 */
export type StorefrontAddressFieldName =
  | 'first_name'
  | 'last_name'
  | 'company'
  | 'phone'
  | 'country_code'
  | 'address1'
  | 'address2'
  | 'city'
  | 'region'
  | 'region_code'
  | 'postal_code';

/**
 * An address as the form edits it.
 *
 * @since 1.0.0
 */
export type StorefrontAddressValues = Partial<Record<StorefrontAddressFieldName, string>>;

/**
 * One of the address form's shared fields.
 *
 * @since 1.0.0
 */
export interface StorefrontAddressFormField {
  name: StorefrontAddressFieldName;
  label: string;
  autocomplete: string;
  required: boolean;
  /** Full width; else half. */
  wide: boolean;
}

/**
 * A country's address parts (`AddressFormPresenter::format()`, also the
 * `address-format` JSON route's response).
 *
 * @since 1.0.0
 */
export interface StorefrontAddressFormat {
  country: string | null;
  /** Regions to pick from; empty for a free-text, optional region field. */
  regions: StorefrontSelectOption[];
  regionLabel: string;
  postcodeLabel: string;
  postcodeRequired: boolean;
  postcodeHint: string | null;
}

/**
 * An address form (`AddressFormPresenter`).
 *
 * @since 1.0.0
 */
export interface StorefrontAddressForm {
  countries: StorefrontSelectOption[];
  fields: StorefrontAddressFormField[];
  format: StorefrontAddressFormat;
}

/**
 * A price range filter (`PriceRangePresenter`), in minor units.
 *
 * @since 1.0.0
 */
export interface StorefrontPriceRange {
  min: number;
  max: number;
  step: number;
  from: number | null;
  to: number | null;
  currency: string;
  decimals: number;
  divisor: number;
  symbol: string;
}

/**
 * A currency switcher menu item.
 *
 * @since 1.0.0
 */
export interface StorefrontCurrencyItem {
  type: 'radio';
  value: string;
  /** The currency's name in the shopper's language. */
  label: string;
  /** The currency code. */
  shortcut: string;
  checked: boolean;
}

/**
 * The currency switcher (`CurrencySwitcherPresenter`). Post
 * `{ currency }` to `url` to switch; the server goes back with a toast.
 *
 * @since 1.0.0
 */
export interface StorefrontCurrencySwitcher {
  current: string;
  /** Only when the store sells in more than one currency. */
  show: boolean;
  items: StorefrontCurrencyItem[];
  url: string | null;
}

/**
 * EmptyState's options.
 *
 * @since 1.0.0
 */
export interface StorefrontEmptyStateProps {
  title: string;
  description?: string | null;
  /** Defaults to `inbox`. */
  icon?: string;
  size?: 'md' | 'sm';
  headingLevel?: number;
  card?: boolean;
  /** Announce it (a polite live region). */
  live?: boolean;
}

/**
 * Quantity's options.
 *
 * @since 1.0.0
 */
export interface StorefrontQuantityProps {
  id: string;
  label?: string | null;
  min?: number;
  max?: number | null;
  error?: string | null;
  /** Names the steppers ("Increase quantity of Oxbow mug"). */
  itemName?: string | null;
  size?: 'lg' | 'md' | 'sm' | 'xs';
}

/**
 * RatingInput's options.
 *
 * @since 1.0.0
 */
export interface StorefrontRatingInputProps {
  id: string;
  label?: string | null;
  error?: string | null;
  required?: boolean;
}

/**
 * SearchBox's options.
 *
 * @since 1.0.0
 */
export interface StorefrontSearchBoxProps {
  /** Defaults to `ecommerce-header-search`. */
  inputId?: string;
}

/**
 * Skeleton's options.
 *
 * @since 1.0.0
 */
export interface StorefrontSkeletonProps {
  variant?: 'text' | 'card' | 'image';
  /** 1–24. */
  count?: number;
  /** Defaults to "Loading…". */
  label?: string;
}

/**
 * Field's controls.
 *
 * @since 1.0.0
 */
export type StorefrontFieldControl = 'input' | 'select' | 'textarea' | 'password' | 'checkbox';

/**
 * Field's options.
 *
 * @since 1.0.0
 */
export interface StorefrontFieldProps {
  id: string;
  control?: StorefrontFieldControl;
  label?: string | null;
  hint?: string | null;
  error?: string | null;
  options?: StorefrontSelectOption[];
  placeholder?: string | null;
  /** Adds "(optional)" to the label. */
  optional?: boolean;
  maxLength?: number | null;
  leadingIcon?: string | null;
}

/**
 * The toaster's placements: top end from 768px, along the bottom on a phone.
 *
 * @since 1.0.0
 */
export const TOASTER_PLACEMENTS = {
  desktop: 'top-end',
  mobile: 'bottom',
  /** The media query that picks `desktop`. */
  desktopQuery: '(min-width: 48rem)',
} as const;
