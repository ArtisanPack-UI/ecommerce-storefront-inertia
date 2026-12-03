/**
 * Visual-editor commerce block prop types (`Blocks\StorefrontBlock` and
 * `Blocks\StorefrontTemplates` in ecommerce-storefront-inertia).
 *
 * A commerce block's props reach the client three ways: a server-rendered
 * island (`[data-ec-block]` carrying `data-ec-block-props`, which the React
 * storefront ignores in favor of the `blocks.props` route), a templated
 * page's `ecommerceStorefrontTemplate.blockProps`, or the `blocks.props`
 * JSON route (`{ block }`). The React and Vue storefronts register a
 * component per block name with visual-editor's renderer.
 *
 * @since 1.0.0
 */

import type {
  StorefrontCatalogHeader,
  StorefrontCatalogListing,
  StorefrontProductGrid,
} from './catalog';
import type { CartIndexProps } from './cart';
import type {
  StorefrontCategoryGrid,
  StorefrontGallery,
  StorefrontImage,
  StorefrontMoney,
  StorefrontPrice,
} from './components';
import type {
  ProductShowProps,
  StorefrontProductReviews,
  StorefrontPurchaseForm,
  StorefrontRecentlyViewed,
  StorefrontRelatedProducts,
} from './product';

/**
 * The commerce block names (`artisanpack-commerce/{slug}`).
 *
 * @since 1.0.0
 */
export type StorefrontBlockName =
  | 'artisanpack-commerce/product-grid'
  | 'artisanpack-commerce/category-grid'
  | 'artisanpack-commerce/related-products'
  | 'artisanpack-commerce/recently-viewed'
  | 'artisanpack-commerce/single-product'
  | 'artisanpack-commerce/product-gallery'
  | 'artisanpack-commerce/product-price'
  | 'artisanpack-commerce/add-to-cart'
  | 'artisanpack-commerce/product-reviews'
  | 'artisanpack-commerce/product-catalog'
  | 'artisanpack-commerce/cart-contents'
  | 'artisanpack-commerce/checkout-steps';

/**
 * The Product Price block's props.
 *
 * @since 1.0.0
 */
export interface StorefrontProductPriceBlockProps {
  price: StorefrontPrice;
  size: 'lg';
}

/**
 * The Add-to-Cart block's props. `form` is null (with `unavailable` set)
 * for a product that can't be bought online.
 *
 * @since 1.0.0
 */
export interface StorefrontAddToCartBlockProps {
  product: { id: number; name: string; url: string | null };
  form: StorefrontPurchaseForm | null;
  showQuantity: boolean;
  /** Null for "Add to cart". */
  buttonText: string | null;
  unavailable: string | null;
}

/**
 * The Reviews block's props.
 *
 * @since 1.0.0
 */
export interface StorefrontProductReviewsBlockProps {
  product: { id: number; name: string };
  reviews: StorefrontProductReviews;
  showForm: boolean;
}

/**
 * The Product Catalog block's props. On a listing page `header` and
 * `listing` are null: the block shows the page's own props. Elsewhere
 * they carry the whole catalog.
 *
 * @since 1.0.0
 */
export interface StorefrontProductCatalogBlockProps {
  page: 'catalog' | 'category' | 'tag' | 'search';
  /** 2 on a category or tag page that fell back to the shop template. */
  headingLevel: 1 | 2;
  header: StorefrontCatalogHeader | null;
  listing: StorefrontCatalogListing | null;
}

/**
 * A line of the Cart Contents block's editor preview.
 *
 * @since 1.0.0
 */
export interface StorefrontCartPreviewLine {
  name: string;
  image: StorefrontImage | null;
  unit: StorefrontMoney;
  total: StorefrontMoney;
}

/**
 * The Cart Contents block's props: the cart page's without its title, or
 * in an editor preview a sample (`preview` set, `cart` null).
 *
 * @since 1.0.0
 */
export type StorefrontCartContentsBlockProps =
  | (CartIndexProps & { preview: null })
  | {
      cart: null;
      showTitle: false;
      showCoupon: boolean;
      preview: {
        lines: StorefrontCartPreviewLine[];
        subtotal: StorefrontMoney;
        showCrossSells: boolean;
      };
    };

/**
 * The Checkout Steps block's props.
 *
 * @since 1.0.0
 */
export interface StorefrontCheckoutStepsBlockProps {
  layout: 'multi_step' | 'single_page';
  /** The block's own layout, or null to follow the store's. */
  layoutOverride: 'multi_step' | 'single_page' | null;
  steps: Array<{ key: string; label: string }>;
}

/**
 * Each block's props, by name.
 *
 * @since 1.0.0
 */
export interface StorefrontBlockPropsMap {
  'artisanpack-commerce/product-grid': StorefrontProductGrid;
  'artisanpack-commerce/category-grid': StorefrontCategoryGrid;
  'artisanpack-commerce/related-products': StorefrontRelatedProducts;
  'artisanpack-commerce/recently-viewed': StorefrontRecentlyViewed;
  'artisanpack-commerce/single-product': ProductShowProps;
  'artisanpack-commerce/product-gallery': StorefrontGallery;
  'artisanpack-commerce/product-price': StorefrontProductPriceBlockProps;
  'artisanpack-commerce/add-to-cart': StorefrontAddToCartBlockProps;
  'artisanpack-commerce/product-reviews': StorefrontProductReviewsBlockProps;
  'artisanpack-commerce/product-catalog': StorefrontProductCatalogBlockProps;
  'artisanpack-commerce/cart-contents': StorefrontCartContentsBlockProps;
  'artisanpack-commerce/checkout-steps': StorefrontCheckoutStepsBlockProps;
}

/**
 * A block's presentation (`StorefrontBlock::present()`).
 *
 * @since 1.0.0
 */
export interface StorefrontBlockPresentation<
  TName extends StorefrontBlockName = StorefrontBlockName,
> {
  name: TName;
  /** The block's attributes, clamped to its schema. */
  attributes: Record<string, unknown>;
  /** Whether an editor preview fell back to the newest product. */
  sample: boolean;
  /** Whether the block takes input (hydrated as an island). */
  interactive: boolean;
  props: StorefrontBlockPropsMap[TName];
}

/**
 * The `blocks.props` JSON route's answer.
 *
 * @since 1.0.0
 */
export interface StorefrontBlockPropsResponse {
  block: StorefrontBlockPresentation | null;
}

/**
 * A block in a visual-editor block tree.
 *
 * @since 1.0.0
 */
export interface StorefrontTemplateBlock {
  clientId?: string;
  name: string;
  attributes?: Record<string, unknown>;
  innerBlocks?: StorefrontTemplateBlock[];
}

/**
 * The shared `ecommerceStorefrontTemplate` prop: the saved template a
 * page renders through, or null. Commerce blocks in `blocks` carry a
 * `clientId` keying their presentation in `blockProps` (null when a
 * block has nothing to show).
 *
 * @since 1.0.0
 */
export interface StorefrontTemplate {
  slug: string;
  theme: string;
  blocks: StorefrontTemplateBlock[];
  blockProps: Record<string, StorefrontBlockPresentation | null>;
}
