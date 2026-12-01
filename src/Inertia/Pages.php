<?php

/**
 * Storefront page names.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia;

/**
 * The stack-neutral names of the storefront's Inertia pages.
 *
 * Every page name is `EcommerceStorefront/` followed by the screen's path, which
 * mirrors the ecommerce-storefront-livewire component it ports
 * (`Livewire\Catalog\Index` becomes `EcommerceStorefront/Catalog/Index`). The
 * names carry no file extension or stack, so the same controller serves
 * `@artisanpack-ui/ecommerce-storefront-react` and
 * `@artisanpack-ui/ecommerce-storefront-vue`: each exports a resolver that maps
 * these names to its own page components.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class Pages
{
    /**
     * The prefix every storefront page name starts with.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PREFIX = 'EcommerceStorefront/';

    /**
     * The catalog (all products).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CATALOG_INDEX = self::PREFIX . 'Catalog/Index';

    /**
     * A category page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CATALOG_CATEGORY_SHOW = self::PREFIX . 'Catalog/CategoryShow';

    /**
     * A tag page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CATALOG_TAG_SHOW = self::PREFIX . 'Catalog/TagShow';

    /**
     * The search page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SEARCH_INDEX = self::PREFIX . 'Search/Index';

    /**
     * A product's page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PRODUCT_SHOW = self::PREFIX . 'Product/Show';

    /**
     * The cart page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CART_INDEX = self::PREFIX . 'Cart/Index';

    /**
     * The checkout (both layouts).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CHECKOUT_INDEX = self::PREFIX . 'Checkout/Index';

    /**
     * The order confirmation page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ORDER_CONFIRMATION = self::PREFIX . 'Order/Confirmation';

    /**
     * The guest order lookup.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ORDER_LOOKUP = self::PREFIX . 'Order/Lookup';

    /**
     * One order's details: the account order page, and the guest order
     * view a signed link opens (read-only).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACCOUNT_ORDER_SHOW = self::PREFIX . 'Account/OrderShow';

    /**
     * The account dashboard.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACCOUNT_DASHBOARD = self::PREFIX . 'Account/Dashboard';

    /**
     * The shopper's order history.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACCOUNT_ORDERS = self::PREFIX . 'Account/Orders';

    /**
     * The shopper's address book.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACCOUNT_ADDRESSES = self::PREFIX . 'Account/Addresses';

    /**
     * The shopper's downloads and licence keys.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACCOUNT_DOWNLOADS = self::PREFIX . 'Account/Downloads';

    /**
     * The shopper's profile and notification preferences.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACCOUNT_PROFILE = self::PREFIX . 'Account/Profile';

    /**
     * Claiming guest orders.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACCOUNT_CLAIM = self::PREFIX . 'Account/Claim';

    /**
     * Whether a page name belongs to the storefront.
     *
     * @since 1.0.0
     *
     * @param  string  $name  The page name.
     *
     * @return bool
     */
    public static function isStorefrontPage( string $name ): bool
    {
        return str_starts_with( $name, self::PREFIX ) && strlen( $name ) > strlen( self::PREFIX );
    }
}
