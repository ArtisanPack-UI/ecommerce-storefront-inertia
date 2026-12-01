<?php

/**
 * Ecommerce storefront (Inertia) configuration.
 *
 * Read under the `artisanpack.ecommerce-storefront-inertia` key. The keys
 * match ecommerce-storefront-livewire's
 * `artisanpack.ecommerce-storefront-livewire` config, except that
 * `storefront.layout` (a Blade layout) is replaced by the `inertia` block,
 * and the storefront and account groups each take a `route_name_prefix`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Storefront routes
    |--------------------------------------------------------------------------
    |
    | The public catalog, cart, and checkout routes. Set `routes_enabled` to
    | false to register your own routes (the account routes too).
    |
    | `route_name_prefix` is the prefix of every route name. Keep the default
    | unless the storefront runs beside ecommerce-storefront-livewire in one
    | app (for a migration, or to compare the two), where both would
    | otherwise register the same names. Give each its own `route_prefix`
    | too, and the account group as well.
    |
    | `rtl_locales` lists the languages written right to left: the root view
    | sets `<html dir="rtl">` for them (see Support\TextDirection).
    |
    | `tagline` is the line under the store name in the standalone layout's
    | footer (null leaves it out). `nav_categories` is how many top-level
    | categories the header and footer list after "Shop all" (0 for none);
    | change the links with the `ap.ecommerceStorefrontInertia.layout.*`
    | filters (see Support\StorefrontNavigation).
    |
    */
    'storefront' => [
        'routes_enabled'    => true,
        'route_prefix'      => 'shop',
        'route_name_prefix' => 'artisanpack.ecommerce.storefront.',
        'middleware'        => [ 'web' ],
        'rtl_locales'       => [ 'ar', 'he', 'fa', 'ur' ],
        'tagline'           => null,
        'nav_categories'    => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Inertia
    |--------------------------------------------------------------------------
    |
    | `stack` is the front end the storefront pages are written in: `react`
    | (@artisanpack-ui/ecommerce-storefront-react) or `vue`
    | (@artisanpack-ui/ecommerce-storefront-vue).
    | `ecommerce-storefront-inertia:install` sets it. `root_view` is the
    | Blade view every storefront page renders into, and `entry` the Vite
    | entry that view loads (it boots Inertia with the storefront's page
    | resolver). Publish the view with
    | `--tag=ecommerce-storefront-inertia-views` to change it.
    |
    | `ssr` lets Inertia's SSR server render the storefront pages when
    | `inertia.ssr.enabled` is on (`ecommerce-storefront-inertia:install
    | --ssr` prints the setup). Set it to false to keep the storefront
    | client-rendered while the rest of the app uses SSR. Either way the
    | first page load carries the page's title, meta tags and JSON-LD.
    |
    */

    'inertia' => [
        'stack'     => 'react',
        'root_view' => 'ecommerce-storefront-inertia::app',
        'entry'     => 'resources/js/ecommerce-storefront.tsx',
        'ssr'       => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Customer account routes
    |--------------------------------------------------------------------------
    |
    | Order history, addresses, downloads, and preferences. These routes always
    | require an authenticated user; add `verified` here when needed.
    | `route_name_prefix` works as the storefront group's does.
    |
    | Claiming guest orders attaches every unclaimed guest order placed with
    | the account's email, so with `claim_requires_verified_email` only users
    | that implement `MustVerifyEmail` and have verified may claim. Turn it off
    | only when your user model doesn't verify emails and you accept that any
    | account can claim orders placed with its address.
    |
    */
    'account' => [
        'route_prefix'                  => 'account',
        'route_name_prefix'             => 'artisanpack.ecommerce.account.',
        'middleware'                    => [ 'web', 'auth' ],
        'claim_requires_verified_email' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Customer authentication
    |--------------------------------------------------------------------------
    |
    | The host owns sign-in, registration, sign-out, and the profile and
    | password screens. The storefront links to these route names (a missing
    | route hides its link; the account's "Sign out" posts to
    | `logout_route`) and creates accounts at checkout through the action
    | class, which implements Contracts\CreatesCustomerAccounts.
    |
    */
    'auth' => [
        'login_route'           => 'login',
        'register_route'        => 'register',
        'logout_route'          => 'logout',
        'profile_route'         => 'settings.profile',
        'password_route'        => 'settings.password',
        'create_account_action' => 'ArtisanPackUI\\EcommerceStorefrontInertia\\Actions\\CreateCustomerAccount',
    ],

    /*
    |--------------------------------------------------------------------------
    | Catalog
    |--------------------------------------------------------------------------
    |
    | Page sizes and the default sort for product listings. With
    | `show_stock_count`, low-stock products say "Only 3 left" (the engine's
    | `inventory.show_quantity` must be on for the count to be known).
    |
    | `filter_attributes` lists the attribute keys shoppers can filter by
    | (e.g. [ 'colour', 'size' ]); null offers every attribute.
    |
    | `description` is the line under the catalog page's "All products"
    | title (null leaves it out).
    |
    */
    'catalog' => [
        'per_page'          => 24,
        'per_page_values'   => [ 12, 24, 48 ],
        'default_sort'      => 'newest',
        'show_stock_count'  => false,
        'filter_attributes' => null,
        'description'       => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    |
    | `keyboard_shortcut` lets shoppers press "/" to jump to the header
    | search box (only when focus isn't in a text field or another
    | widget). It is a single-character shortcut, so WCAG 2.1.4 requires a
    | way to turn it off: set it to false to drop the shortcut, its
    | `aria-keyshortcuts` and the "/" hint.
    |
    */
    'search' => [
        'keyboard_shortcut' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Reviews
    |--------------------------------------------------------------------------
    |
    | Approved reviews shown per page on the product page. Who may review,
    | and moderation, are engine settings (`artisanpack.ecommerce.reviews`).
    |
    */
    'reviews' => [
        'per_page' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Related products
    |--------------------------------------------------------------------------
    |
    | How many related products, upsells, and cart cross-sells to suggest
    | (1–12).
    |
    */
    'related' => [
        'limit' => 4,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cart
    |--------------------------------------------------------------------------
    |
    | What happens after "Add to cart" (product page or a product card's
    | quick add): `drawer` opens the cart drawer, `toast` shows a toast,
    | `none` only updates the cart count.
    |
    | `free_shipping_threshold` is the order amount, after discounts, from
    | which shipping is free, for the cart drawer's progress meter: minor
    | units in the store's base currency (15000) or a map of per-currency
    | amounts (['USD' => 15000, 'EUR' => 14000]), as the engine's
    | free-shipping method takes it. Null shows the meter only when a
    | promotion has made shipping free.
    |
    */
    'cart' => [
        'after_add'               => 'drawer',
        'free_shipping_threshold' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Product page
    |--------------------------------------------------------------------------
    |
    | `variation_select_after` is how many values a variation attribute can
    | have and still be drawn as swatches on the variable product form;
    | longer lists use a Select. 0 always uses swatches.
    |
    */
    'product' => [
        'variation_select_after' => 8,
    ],

    /*
    |--------------------------------------------------------------------------
    | Checkout
    |--------------------------------------------------------------------------
    |
    | `layout` is `multi_step` or `single_page`. `terms_url` is the terms
    | and conditions page shoppers must accept before placing an order (an
    | http(s) URL or a path on this site; null shows no checkbox). The
    | engine settings `storefront.checkout_layout` and `storefront.terms_url`
    | (the admin's Checkout settings) override these when set.
    |
    */
    'checkout' => [
        'layout'    => 'multi_step',
        'terms_url' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Guest order lookup
    |--------------------------------------------------------------------------
    |
    | `link_ttl_minutes` is how long the order link a successful lookup
    | opens keeps working. Links in guest confirmation emails follow the
    | engine's `checkout.order_view_ttl_days` instead.
    |
    */
    'order_lookup' => [
        'link_ttl_minutes' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment drivers
    |--------------------------------------------------------------------------
    |
    | Extra payment drivers, keyed by the `driver` a gateway's client config
    | names. The React and Vue storefronts render a driver's component from
    | the client `paymentDrivers` registry under the same key. The core
    | `redirect` and `stripe-payment-element` drivers are always registered;
    | an entry here with the same key replaces one.
    |
    */
    'payments' => [
        'drivers' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Performance
    |--------------------------------------------------------------------------
    |
    | `cache_ttl` is how long, in seconds, the category tree and catalog
    | filter counts stay cached. They are also cleared whenever a product,
    | category, tag, or stock level changes. 0 turns the cache off (do this
    | when the `ap.ecommerce.product.listQuery` filter shows different
    | shoppers different products).
    |
    */
    'performance' => [
        'cache_ttl' => 600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Visual editor
    |--------------------------------------------------------------------------
    |
    | Used only when artisanpack-ui/visual-editor is installed. `templates`
    | renders storefront pages through visual-editor templates; it is off by
    | default so installing the editor doesn't change an existing store.
    |
    */
    'visual_editor' => [
        'blocks'    => true,
        'templates' => false,
    ],
];
