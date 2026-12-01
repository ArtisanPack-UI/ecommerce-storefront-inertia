/**
 * Props of the product page (`EcommerceStorefront/Product/Show`) and its
 * purchase forms, reviews, related products and recently viewed row.
 *
 * Built by `Inertia\Presenters\ProductPagePresenter` and the `Forms\*`
 * purchase forms in the Composer package.
 *
 * @since 1.0.0
 */

import type {
  StorefrontGallery,
  StorefrontImage,
  StorefrontMoney,
  StorefrontPrice,
  StorefrontProductCard,
  StorefrontRatingSummary,
  StorefrontStockStatus,
} from './components';
import type { StorefrontPageProps } from './shared';

/**
 * The "Notify me" signup a sold-out product offers in place of the button.
 *
 * @since 1.0.0
 */
export interface StorefrontBackInStock {
  /** "This product is sold out" or "This option is sold out". */
  title: string;
  /** The signed-in shopper's email, or empty. */
  email: string;
  /** True when the email is the signed-in shopper's own (read-only). */
  emailLocked: boolean;
  /** POST `{ email, variant_id?, selected? }` here. */
  url: string;
  /** The sold-out variant the signup is for. */
  variantId: number | null;
}

/**
 * The props every purchase form receives.
 *
 * @since 1.0.0
 */
export interface StorefrontPurchaseFormBase {
  productId: number;
  /** POST the form's fields here (`quantity`, plus the form's own). */
  addUrl: string;
  /**
   * POST the form's state here to redraw (the options form's `options`; the
   * variable form's `selected` and the `changed` group): returns
   * `StorefrontPurchaseFormRedraw`.
   */
  optionsUrl: string;
  /** False for the grouped form, which has a quantity per row. */
  showQuantity: boolean;
  /** The starting quantity. */
  quantity: number;
  /** The most one line may hold. */
  maxQuantity: number;
  canAdd: boolean;
  /** Why the button is disabled, shown beside it. */
  blockedReason: string | null;
  /** One unit's price; the button shows it times the quantity. Null hides the line price. */
  unitPrice: StorefrontMoney | null;
  /** Client component keys from the `addToCartActions` registry. */
  actions: string[];
  /** The signup that replaces the quantity and button, or null. */
  backInStock: StorefrontBackInStock | null;
}

/**
 * The simple form: no props of its own.
 *
 * @since 1.0.0
 */
export type StorefrontSimpleFormProps = StorefrontPurchaseFormBase;

/**
 * One choice of a variation group.
 *
 * @since 1.0.0
 */
export interface StorefrontVariationOption {
  /** The attribute value id, as a string. */
  value: string;
  label: string;
  /** A colour or image for the swatch. */
  swatch: string | null;
  selected: boolean;
  disabled: boolean;
  /** Sold out but priced: struck through. */
  soldOut: boolean;
  /** Why it isn't available ("Out of stock", "Not available with your other choices"). */
  reason: string | null;
}

/**
 * One variation group (an attribute).
 *
 * @since 1.0.0
 */
export interface StorefrontVariationGroup {
  /** The attribute id. */
  id: number;
  label: string;
  options: StorefrontVariationOption[];
  /** Swatches, or a select past `product.variation_select_after` values. */
  control: 'swatches' | 'select';
  /** "Select a size". */
  placeholder: string;
}

/**
 * One variant in the matrix the client derives availability from.
 *
 * @since 1.0.0
 */
export interface StorefrontVariantRow {
  variantId: number;
  attributeValueIds: number[];
  /** In stock and priced. */
  available: boolean;
  priced: boolean;
}

/**
 * The variable form. Submit `selected` (attribute id => value id) and
 * `variant_id`; a missing choice fails on `selected.{attribute id}`, a
 * blocked variant on `variant`. Post `selected` and the `changed` group to
 * `optionsUrl` to redraw.
 *
 * @since 1.0.0
 */
export interface StorefrontVariableFormProps extends StorefrontPurchaseFormBase {
  groups: StorefrontVariationGroup[];
  /** Attribute id => value id. */
  selected: Record<string, number>;
  /** The variant the selection matches; put it in the URL as `?variant=`. */
  variantId: number | null;
  matrix: StorefrontVariantRow[];
  /** Sold-out choices stay selectable so the shopper can reach "Notify me". */
  soldOutSelectable: boolean;
  /** Attribute id => "Choose a size to add this to your cart." */
  missingChoice: Record<string, string>;
  /** "Size cleared: not available with Blue.", after a redraw that cleared a choice. */
  selectionNotice: string | null;
}

/**
 * One row of the grouped form.
 *
 * @since 1.0.0
 */
export interface StorefrontGroupedRow {
  /** The row id; submit `quantities[{id}]`. */
  id: number;
  name: string;
  price: StorefrontPrice;
  /** For the running total; null for a range price. */
  unitPrice: StorefrontMoney | null;
  stock: StorefrontStockStatus;
  /** In stock and priced; otherwise show a dash for the quantity. */
  buyable: boolean;
}

/**
 * The grouped form. Submit `quantities` (row id => quantity); errors land
 * on `quantities` or `quantities.{id}`.
 *
 * @since 1.0.0
 */
export interface StorefrontGroupedFormProps extends StorefrontPurchaseFormBase {
  rows: StorefrontGroupedRow[];
}

/**
 * The bundled form. `total` and `saving` are for one set; multiply by the
 * quantity.
 *
 * @since 1.0.0
 */
export interface StorefrontBundledFormProps extends StorefrontPurchaseFormBase {
  items: Array<{ id: number; name: string; quantity: number }>;
  total: StorefrontMoney | null;
  saving: StorefrontMoney | null;
}

/**
 * The digital form. Submit `license_type` when `licenseTypes` isn't empty.
 *
 * @since 1.0.0
 */
export interface StorefrontDigitalFormProps extends StorefrontPurchaseFormBase {
  notes: string[];
  licenseTypes: Array<{ value: string; label: string }>;
  /** Preselected when there is only one. */
  licenseType: string;
}

/**
 * A choice of an options-form field.
 *
 * @since 1.0.0
 */
export interface StorefrontOptionChoice {
  value: string;
  label: string;
  hint: string | null;
  /** "+$15.00", in the shopper's currency only. */
  delta: string | null;
  image: Pick<StorefrontImage, 'url' | 'srcset' | 'alt'> | null;
  /** A hex colour or an image URL. */
  swatch: string | null;
  disabled: boolean;
  /** Why another choice rules it out. */
  reason: string | null;
}

/**
 * The kinds of options-form field.
 *
 * @since 1.0.0
 */
export type StorefrontOptionFieldType =
  'text' | 'textarea' | 'number' | 'quantity' | 'select' | 'radio' | 'swatch' | 'checkbox' | 'info';

/**
 * One visible options-form field.
 *
 * @since 1.0.0
 */
export interface StorefrontOptionField {
  type: StorefrontOptionFieldType;
  /** Dot notation; submit it as `options.{name}`. */
  name: string;
  id: string;
  label: string;
  options: StorefrontOptionChoice[];
  required: boolean;
  default: unknown;
  help: string | null;
  meta: Record<string, unknown>;
  /** The character limit of a text field (counted in code points). */
  maxLength: number | null;
  visibleWhen: Array<{ field: string; in: string[] }>;
  /** Chosen value => field => values it disables. */
  disables: Record<string, Record<string, string[]>>;
  /** A radio drawn as choice cards. */
  cards: boolean;
}

/**
 * The options form (a product type's storefront options). When `reactive`,
 * post `{ options }` to `optionsUrl` on change and redraw from the returned
 * `props`.
 *
 * @since 1.0.0
 */
export interface StorefrontOptionsFormProps extends StorefrontPurchaseFormBase {
  /** The visible fields. */
  fields: StorefrontOptionField[];
  /** The current values (defaults first), keyed like the field names. */
  values: Record<string, unknown>;
  /** Every quantity field adds its own line; there is no shared quantity. */
  separately: boolean;
  reactive: boolean;
  showsQuote: boolean;
  /** The engine's quote for one unit with these options. */
  quotedPrice: string | null;
}

/**
 * Any core purchase form's props.
 *
 * @since 1.0.0
 */
export type StorefrontPurchaseFormProps =
  | StorefrontSimpleFormProps
  | StorefrontVariableFormProps
  | StorefrontGroupedFormProps
  | StorefrontBundledFormProps
  | StorefrontDigitalFormProps
  | StorefrontOptionsFormProps;

/**
 * The purchase form to render: the `productForms` registry key and its props.
 *
 * @since 1.0.0
 */
export interface StorefrontPurchaseForm<TProps = StorefrontPurchaseFormProps> {
  component: string;
  props: TProps;
}

/**
 * The JSON the purchase form's options route (`product.options`) returns.
 *
 * @since 1.0.0
 */
export type StorefrontPurchaseFormRedraw = StorefrontPurchaseForm;

/**
 * One review.
 *
 * @since 1.0.0
 */
export interface StorefrontReview {
  id: number;
  rating: number;
  title: string | null;
  body: string | null;
  author: string;
  verifiedPurchase: boolean;
  /** ISO 8601. */
  date: string | null;
  /** The date in the shopper's locale. */
  dateLabel: string | null;
}

/**
 * The reviews section's props. Filter with `?review-rating=`, page with
 * `?reviews-page=`; post the form (`rating`, `title`, `body`, and for guests
 * `author_name`, `author_email`, plus the empty honeypot field) to
 * `submitUrl`. A refusal lands on `review`.
 *
 * @since 1.0.0
 */
export interface StorefrontProductReviews {
  /** 5 stars first. */
  histogram: Array<{ stars: number; count: number; percent: number }>;
  total: number;
  average: number;
  summary: StorefrontRatingSummary;
  ratingFilter: number | null;
  reviews: StorefrontReview[];
  pagination: {
    currentPage: number;
    lastPage: number;
    perPage: number;
    total: number;
    pageName: string;
  };
  canReview: boolean;
  /** Why the shopper can't review. */
  reason: string | null;
  /** The host's sign-in page, for guests. */
  loginUrl: string | null;
  guest: boolean;
  /** The name of the hidden field that must stay empty. */
  honeypotName: string;
  submitUrl: string;
}

/**
 * One kind of related-product suggestion.
 *
 * @since 1.0.0
 */
export interface StorefrontRelatedProducts {
  type: 'upsell' | 'related' | 'cross_sell';
  title: string;
  columns: number;
  products: StorefrontProductCard[];
}

/**
 * The recently viewed row (GET `recently-viewed`).
 *
 * @since 1.0.0
 */
export interface StorefrontRecentlyViewed {
  title: string;
  columns: number;
  products: Array<Pick<StorefrontProductCard, 'id' | 'name' | 'url' | 'image' | 'price'>>;
}

/**
 * A section below the summary: a `productSections` registry key and its
 * props. The `reviews` section's props are `StorefrontProductReviews`; a
 * `related-products` section fills from `relatedProducts[key]`.
 *
 * @since 1.0.0
 */
export interface StorefrontProductSection {
  key: string;
  component: string;
  props: Record<string, unknown>;
}

/**
 * The product page's props.
 *
 * @since 1.0.0
 */
export interface ProductShowProps {
  product: {
    id: number;
    name: string;
    slug: string;
    url: string;
    sku: string | null;
    rating: StorefrontRatingSummary;
  };
  /** The variant from `?variant=`; reload with it to follow the choice. */
  variantId: number | null;
  gallery: StorefrontGallery;
  price: StorefrontPrice;
  stock: StorefrontStockStatus;
  /** Safe HTML. */
  shortDescription: string | null;
  /** Safe HTML. */
  description: string | null;
  specifications: Array<{ label: string; value: string }>;
  /** Safe HTML. */
  shippingReturns: string | null;
  category: { id: number; name: string; url: string | null } | null;
  breadcrumbs: Array<{ label: string; url: string | null }>;
  highlights: Array<{ icon: string; title: string; description: string | null }>;
  /** Null: "This product can't be purchased online". */
  form: StorefrontPurchaseForm | null;
  /** The sold-out notice's `productSections` key, or null. */
  soldOut: { component: string } | null;
  sections: StorefrontProductSection[];
  /** Deferred (group `related`): suggestions by section key. */
  relatedProducts?: Record<string, StorefrontRelatedProducts>;
  /** What the previous request did. */
  feedback: {
    /** Open the cart drawer (`cart.after_add` is `drawer`). */
    openCart: boolean;
    /** "Added to your cart.", for a live region. */
    announcement: string | null;
    notifySubscribed: boolean;
    reviewSubmitted: { published: boolean } | null;
  };
}

/**
 * The product page's props, with the shared ones.
 *
 * @since 1.0.0
 */
export type ProductShowPageProps = StorefrontPageProps<ProductShowProps>;
