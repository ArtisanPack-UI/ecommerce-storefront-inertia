/**
 * Prop types of the catalog, category, tag and search pages, and of the
 * header search box's suggestions (ecommerce-storefront-livewire's
 * `Catalog\*` and `Search\*` components).
 *
 * The server builds them in `Inertia\Presenters\Catalog\*`.
 *
 * @since 1.0.0
 */

import type { StorefrontImage, StorefrontPrice, StorefrontProductCard } from './components';
import type { StorefrontPageProps } from './shared';

/**
 * A breadcrumb; the current page's has no URL.
 *
 * @since 1.0.0
 */
export interface StorefrontBreadcrumb {
  label: string;
  url: string | null;
}

/**
 * Pagination meta for the design system's Inertia pagination component.
 * The URLs keep the listing's query string.
 *
 * @since 1.0.0
 */
export interface StorefrontPagination {
  currentPage: number;
  lastPage: number;
  perPage: number;
  total: number;
  /** The first item's number on this page; null when the page is empty. */
  from: number | null;
  to: number | null;
  prevUrl: string | null;
  nextUrl: string | null;
}

/**
 * A sort or page-size choice.
 *
 * @since 1.0.0
 */
export interface StorefrontListingOption {
  value: string;
  label: string;
}

/**
 * One option of a filter group, with its facet count. An option the other
 * filters rule out is `disabled` (shown, not hidden), unless it is selected.
 *
 * @since 1.0.0
 */
export interface StorefrontFilterOption {
  value: string;
  label: string;
  /** Matching products; null when a custom group gives no count. */
  count: number | null;
  selected: boolean;
  disabled: boolean;
  /** Category options: the depth in the tree, for indenting. */
  depth?: number;
  /** Attribute options: the swatch's hex colour (`#rgb` or `#rrggbb`), or null. */
  color?: string | null;
  /** Attribute options: the swatch's image URL when it isn't a colour, or null. */
  image?: string | null;
}

/**
 * Fields every filter group has. `param` is the query-string parameter the
 * group sets (`category`, `attr[colour][]`, `f[material][]`, …).
 *
 * @since 1.0.0
 */
interface StorefrontFilterGroupBase {
  key: string;
  label: string;
  param: string;
}

/**
 * A single-choice group: category (a tree), tag, or minimum rating.
 *
 * @since 1.0.0
 */
export interface StorefrontChoiceFilterGroup extends StorefrontFilterGroupBase {
  type: 'category' | 'tag' | 'rating';
  options: StorefrontFilterOption[];
}

/**
 * A multi-choice group: one product attribute, or a satellite's options.
 *
 * @since 1.0.0
 */
export interface StorefrontOptionsFilterGroup extends StorefrontFilterGroupBase {
  type: 'attribute' | 'custom-options';
  /** Attribute groups: the attribute key (the group key is `attr.{key}`). */
  attribute?: string;
  options: StorefrontFilterOption[];
}

/**
 * An on/off group: in stock, on sale, or a satellite's toggle (`f[key]=1`).
 *
 * @since 1.0.0
 */
export interface StorefrontToggleFilterGroup extends StorefrontFilterGroupBase {
  type: 'toggle' | 'custom-toggle';
  /** Matching products; null when a custom toggle gives no count. */
  count: number | null;
  selected: boolean;
  disabled: boolean;
}

/**
 * The price range group, in minor units snapped to whole currency units.
 * It sets `price_min` and `price_max`.
 *
 * @since 1.0.0
 */
export interface StorefrontPriceFilterGroup extends StorefrontFilterGroupBase {
  type: 'price';
  min: number;
  max: number;
  step: number;
  currency: string;
  from: number | null;
  to: number | null;
}

/**
 * A filter group.
 *
 * @since 1.0.0
 */
export type StorefrontFilterGroup =
  | StorefrontChoiceFilterGroup
  | StorefrontOptionsFilterGroup
  | StorefrontToggleFilterGroup
  | StorefrontPriceFilterGroup;

/**
 * An applied filter, shown as a removable chip.
 *
 * @since 1.0.0
 */
export interface StorefrontActiveFilter {
  group: string;
  /** The value removed from a multi-value group; null removes the group. */
  value: string | null;
  label: string;
  /** The listing without this filter, back on page 1. */
  removeUrl: string;
}

/**
 * A listing's normalised query-string state, defaults left out.
 *
 * @since 1.0.0
 */
export interface StorefrontListingState {
  q?: string;
  sort?: string;
  per_page?: number;
  category?: string;
  tag?: string;
  price_min?: number;
  price_max?: number;
  price_currency?: string;
  attr?: Record<string, string[]>;
  in_stock?: '1';
  on_sale?: '1';
  rating?: number;
  f?: Record<string, string[] | '1'>;
}

/**
 * A product listing (`CatalogListing`): the grid, sorting, paging and
 * filters of the catalog, category and tag pages.
 *
 * Changing the sort, page size or a filter starts over at page 1: build the
 * URL from `urls.base` and `state` without `page`.
 *
 * @since 1.0.0
 */
export interface StorefrontCatalogListing {
  heading: string | null;
  filterable: boolean;
  products: StorefrontProductCard[];
  total: number;
  pagination: StorefrontPagination;
  sort: string;
  sorts: StorefrontListingOption[];
  perPage: number;
  perPageValues: number[];
  currency: string;
  groups: StorefrontFilterGroup[];
  activeFilters: StorefrontActiveFilter[];
  /** Whether any filter is applied (for the "no match" empty state). */
  filtered: boolean;
  state: StorefrontListingState;
  urls: {
    /** The page's URL without a query string. */
    base: string;
    /** The listing without any filter. */
    clear: string;
  };
  /** Where a card's quick add posts, or null when adding to the cart isn't available. */
  addToCartUrl: string | null;
}

/**
 * Why the search page shows no results.
 *
 * @since 1.0.0
 */
export interface StorefrontSearchEmptyState {
  key: 'idle' | 'no-results' | 'throttled' | 'unavailable';
  /** A design-system icon name. */
  icon: string;
  title: string;
  description: string;
  tips: string[];
}

/**
 * The search listing (`SearchListing`): the catalog listing plus the term.
 *
 * @since 1.0.0
 */
export interface StorefrontSearchListing extends StorefrontCatalogListing {
  term: string;
  /** Whether the provider was searched (false for no term, a failure or throttling). */
  searched: boolean;
  /** "Did you mean" terms, each with the search URL for it. */
  suggestions: Array<{ term: string; url: string }>;
  /** "2 results", or empty when nothing was searched. */
  resultsLabel: string;
  emptyState: StorefrontSearchEmptyState;
  /** The term's validation error ("Search for at most 200 characters."), or null. */
  error: string | null;
  /** The catalog, for "Browse all products". */
  browseUrl: string | null;
}

/**
 * The catalog page's header.
 *
 * @since 1.0.0
 */
export interface StorefrontCatalogHeader {
  title: string;
  description: string | null;
  breadcrumbs: StorefrontBreadcrumb[];
}

/**
 * A sub-category chip.
 *
 * @since 1.0.0
 */
export interface StorefrontSubcategory {
  id: number;
  name: string;
  url: string | null;
}

/**
 * A category page's header.
 *
 * @since 1.0.0
 */
export interface StorefrontCategoryHeader {
  id: number;
  name: string;
  url: string | null;
  /** The category's description, cleaned HTML (render it as HTML), or null. */
  description: string | null;
  /** The hero image, sized for its 1200×800 slot. */
  image: (StorefrontImage & { width: number; height: number }) | null;
  breadcrumbs: StorefrontBreadcrumb[];
  subcategories: StorefrontSubcategory[];
}

/**
 * A tag page's header.
 *
 * @since 1.0.0
 */
export interface StorefrontTagHeader {
  id: number;
  name: string;
  breadcrumbs: StorefrontBreadcrumb[];
}

/**
 * A product grid block (`ProductGridPresenter`): cards without filters or
 * pagination.
 *
 * @since 1.0.0
 */
export interface StorefrontProductGrid {
  heading: string | null;
  /** Columns at the widest breakpoint, 2–6. */
  columns: number;
  currency: string;
  showPrice: boolean;
  showRating: boolean;
  showAddToCart: boolean;
  products: StorefrontProductCard[];
  addToCartUrl: string | null;
}

/**
 * A piece of text, marked when it matches the search term.
 *
 * @since 1.0.0
 */
export interface StorefrontHighlightPart {
  text: string;
  match: boolean;
}

/**
 * A product suggestion in the header search box.
 *
 * @since 1.0.0
 */
export interface StorefrontSearchProductSuggestion {
  id: number;
  name: string;
  parts: StorefrontHighlightPart[];
  category: string | null;
  url: string | null;
  image: Pick<StorefrontImage, 'url' | 'srcset' | 'alt'> | null;
  price: StorefrontPrice;
}

/**
 * A category suggestion in the header search box.
 *
 * @since 1.0.0
 */
export interface StorefrontSearchCategorySuggestion {
  id: number;
  name: string;
  parts: StorefrontHighlightPart[];
  url: string | null;
}

/**
 * What the header search box's JSON route (`search.suggest?q=`) answers.
 * A term under two characters is `idle`.
 *
 * @since 1.0.0
 */
export interface StorefrontHeaderSearchResults {
  term: string;
  state: 'idle' | 'results' | 'throttled' | 'failed';
  error: string | null;
  products: StorefrontSearchProductSuggestion[];
  categories: StorefrontSearchCategorySuggestion[];
  /** All matches, for "See all N results". */
  total: number;
  searchUrl: string | null;
  /** The search page for the term; null when there is nothing to see. */
  allUrl: string | null;
}

/**
 * The catalog page's props (`EcommerceStorefront/Catalog/Index`).
 *
 * @since 1.0.0
 */
export type CatalogIndexPageProps = StorefrontPageProps<{
  header: StorefrontCatalogHeader;
  listing: StorefrontCatalogListing;
}>;

/**
 * A category page's props (`EcommerceStorefront/Catalog/CategoryShow`).
 *
 * @since 1.0.0
 */
export type CatalogCategoryShowPageProps = StorefrontPageProps<{
  category: StorefrontCategoryHeader;
  listing: StorefrontCatalogListing;
}>;

/**
 * A tag page's props (`EcommerceStorefront/Catalog/TagShow`).
 *
 * @since 1.0.0
 */
export type CatalogTagShowPageProps = StorefrontPageProps<{
  tag: StorefrontTagHeader;
  listing: StorefrontCatalogListing;
}>;

/**
 * The search page's props (`EcommerceStorefront/Search/Index`).
 *
 * @since 1.0.0
 */
export type SearchIndexPageProps = StorefrontPageProps<{
  listing: StorefrontSearchListing;
}>;
