/**
 * Client registry contracts.
 *
 * The Livewire storefront lets satellites add product purchase forms and
 * checkout payment drivers by registering Livewire components in PHP
 * registries (`ProductFormRegistry`, `PaymentDriverRegistry`), and header
 * and product card actions through filters. The React
 * and Vue storefronts render components from these client-side
 * counterparts instead: a satellite registers its React or Vue component
 * under the same key its PHP side uses, and the server's props say which
 * key applies to the page.
 *
 * The registries hold any component type, so one contract serves both stacks.
 *
 * @since 1.0.0
 */

/**
 * One registered entry.
 *
 * @since 1.0.0
 */
export interface RegistryEntry<TComponent> {
  /** The entry's key, unique within its registry. */
  key: string;
  /** The React or Vue component that renders it. */
  component: TComponent;
  /** Sort order; lower first. Built-in entries use 10, 20, 30, …; the default is 100. */
  position: number;
}

/**
 * The options an entry is registered with.
 *
 * @since 1.0.0
 */
export interface RegisterOptions {
  /** Sort order; lower first. Defaults to 100. */
  position?: number;
}

/**
 * A keyed, ordered set of components.
 *
 * @since 1.0.0
 */
export interface ClientRegistry<
  TComponent,
  TEntry extends RegistryEntry<TComponent> = RegistryEntry<TComponent>,
  TOptions extends RegisterOptions = RegisterOptions,
> {
  /** Adds an entry, or replaces the one with the same key. */
  register(key: string, component: TComponent, options?: TOptions): void;
  /** Removes an entry. */
  unregister(key: string): void;
  /** Whether an entry is registered. */
  has(key: string): boolean;
  /** One entry, or undefined. */
  get(key: string): TEntry | undefined;
  /** Every entry, by position then key. */
  all(): TEntry[];
}

/**
 * The registries the storefront hands to the `ap.ecommerceStorefront.register` action.
 *
 * @since 1.0.0
 */
export interface EcommerceStorefrontRegistries<TComponent> {
  /**
   * Product page purchase forms, keyed by product type (`ProductFormRegistry`
   * in PHP). A satellite that adds a product type registers its form here
   * under the same key; the product page's props name the key to render.
   */
  productForms: ClientRegistry<TComponent>;
  /**
   * Checkout payment drivers, keyed by the `driver` a gateway's client
   * config names (`PaymentDriverRegistry` in PHP).
   */
  paymentDrivers: ClientRegistry<TComponent>;
  /**
   * The header's action slots, keyed by the `component` the server names
   * (`ap.ecommerceStorefrontInertia.header.actions`): `currency`, `account`
   * and `cart` are built in; a satellite adds its own (a wishlist).
   */
  headerActions: ClientRegistry<TComponent>;
  /**
   * Product card actions (on the image), keyed by the keys a card's
   * `actions` names (`ap.ecommerceStorefrontInertia.catalog.productCard`).
   * Each gets the card.
   */
  productCardActions: ClientRegistry<TComponent>;
  /**
   * Extra buttons beside a product page's "Add to cart" (a wishlist
   * button), keyed by the keys a form's `actions` names
   * (`ap.ecommerceStorefrontInertia.product.addToCartActions`). Each gets
   * the form's props.
   */
  addToCartActions: ClientRegistry<TComponent>;
  /**
   * Product page sections and notices, keyed by the `component` a section
   * or the sold-out notice names (`ap.ecommerceStorefrontInertia.product.sections`,
   * `product.soldOut`): `reviews`, `related-products` and `sold-out` are
   * built in, and the React storefront adds `recently-viewed`. Each gets its
   * `props`.
   */
  productSections: ClientRegistry<TComponent>;
  /**
   * Cart page sections, keyed by the `component` a section names
   * (`ap.ecommerceStorefrontInertia.cart.sections`): `related-products`
   * (the cart's cross-sells) is built in. Each gets its `props`.
   */
  cartSections: ClientRegistry<TComponent>;
  /**
   * Checkout steps a satellite adds, keyed by the `component` a step names
   * (`ap.ecommerceStorefrontInertia.checkout.steps`). Each gets the step;
   * once the shopper has done it, it posts to the step's `completeUrl`.
   */
  checkoutSteps: ClientRegistry<TComponent>;
}

/**
 * Thrown for a registration the registry cannot accept.
 *
 * @since 1.0.0
 */
export class RegistryError extends Error {
  constructor(message: string) {
    super(message);
    this.name = 'RegistryError';
  }
}

const DEFAULT_POSITION = 100;

/**
 * Sorts entries by position, then key, as the PHP registries do.
 *
 * @param a - One entry.
 * @param b - Another entry.
 * @returns The comparison.
 */
function byPosition(a: RegistryEntry<unknown>, b: RegistryEntry<unknown>): number {
  if (a.position !== b.position) {
    return a.position - b.position;
  }

  return a.key < b.key ? -1 : a.key > b.key ? 1 : 0;
}

/**
 * Creates an empty registry.
 *
 * @since 1.0.0
 *
 * @returns The registry.
 */
export function createClientRegistry<TComponent>(): ClientRegistry<TComponent> {
  const entries = new Map<string, RegistryEntry<TComponent>>();

  return {
    register(key, component, options = {}) {
      if ('' === key.trim() || null === component || undefined === component) {
        throw new RegistryError('A registry entry needs a key and a component.');
      }

      entries.set(key, { key, component, position: options.position ?? DEFAULT_POSITION });
    },
    unregister(key) {
      entries.delete(key);
    },
    has(key) {
      return entries.has(key);
    },
    get(key) {
      return entries.get(key);
    },
    all() {
      return [...entries.values()].sort(byPosition);
    },
  };
}

/**
 * Creates the set of registries the storefront hands to `ap.ecommerceStorefront.register`.
 *
 * @since 1.0.0
 *
 * @returns Empty registries.
 */
export function createRegistries<TComponent>(): EcommerceStorefrontRegistries<TComponent> {
  return {
    productForms: createClientRegistry<TComponent>(),
    paymentDrivers: createClientRegistry<TComponent>(),
    headerActions: createClientRegistry<TComponent>(),
    productCardActions: createClientRegistry<TComponent>(),
    addToCartActions: createClientRegistry<TComponent>(),
    productSections: createClientRegistry<TComponent>(),
    cartSections: createClientRegistry<TComponent>(),
    checkoutSteps: createClientRegistry<TComponent>(),
  };
}
