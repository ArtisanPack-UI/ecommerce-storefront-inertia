<?php

/**
 * Ecommerce storefront (Inertia) service provider.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @author     Jacob Martella <me@jacobmartella.com>
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia;

use ArtisanPackUI\Ecommerce\Models\Product as ProductModel;
use ArtisanPackUI\Ecommerce\Registries\ProductTypeRegistry;
use ArtisanPackUI\Ecommerce\Registries\SatelliteRegistry;
use ArtisanPackUI\Ecommerce\Registries\SettingsRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlocks;
use ArtisanPackUI\EcommerceStorefrontInertia\Console\Commands\InstallCommand;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\BundledForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\DigitalForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\GroupedForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\OptionsForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\PurchaseForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\SimpleForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\VariableForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\HandleStorefrontInertiaRequests;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CategoryPaths;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutLayout;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutMarketingConsent;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PaymentDriverProps;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCache;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Bootstraps the Inertia storefront satellite.
 *
 * Registers the package with the engine's `SatelliteRegistry` first. When the
 * satellite has been uninstalled (`register()` returns false) nothing else is
 * wired: no views, routes, commands or hooks.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class EcommerceStorefrontInertiaServiceProvider extends ServiceProvider
{
    /**
     * The package version reported to the engine's `SatelliteRegistry`.
     *
     * The Composer package and the `@artisanpack-ui/ecommerce-storefront-core`,
     * `-react` and `-vue` npm packages share this version.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const VERSION = '1.0.0';

    /**
     * The Composer package name.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PACKAGE_NAME = 'artisanpack-ui/ecommerce-storefront-inertia';

    /**
     * The config key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CONFIG_KEY = 'artisanpack.ecommerce-storefront-inertia';

    /**
     * The view namespace.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const VIEW_NAMESPACE = 'ecommerce-storefront-inertia';

    /**
     * The folder under `lang/vendor` a host's translation overrides live in.
     *
     * Shared with ecommerce-storefront-livewire, whose strings these are, so
     * one set of overrides serves both storefronts.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LANG_NAMESPACE = 'ecommerce-storefront';

    /**
     * The core purchase forms, by product type (#5).
     *
     * @since 1.0.0
     *
     * @var array<string, class-string<PurchaseForm>>
     */
    public const PRODUCT_FORMS = [
        'simple'                                => SimpleForm::class,
        'variable'                              => VariableForm::class,
        'grouped'                               => GroupedForm::class,
        'bundled'                               => BundledForm::class,
        'digital'                               => DigitalForm::class,
        ProductFormRegistry::OPTIONS_FORM       => OptionsForm::class,
    ];

    /**
     * Registers the package configuration, the per-request storefront
     * services (the shopper's cart, the category paths, the page context
     * and its SEO tags) and the translations.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/artisanpack/ecommerce-storefront-inertia.php',
            self::CONFIG_KEY,
        );

        $this->app->scoped( StorefrontCart::class );
        $this->app->scoped( CategoryPaths::class );
        $this->app->scoped( StorefrontContext::class );
        $this->app->scoped( StorefrontSeo::class );
        $this->app->singleton( ProductFormRegistry::class );
        $this->app->singleton( PaymentDriverRegistry::class );

        $this->registerTranslations();
    }

    /**
     * Registers the satellite and, when it is active, wires the storefront.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function boot(): void
    {
        if ( ! $this->registerSatellite() ) {
            return;
        }

        $this->registerPublishing();
        $this->registerViews();
        $this->registerCommands();
        $this->registerRoutes();
        $this->registerCacheInvalidation();
        $this->registerListingFilter();
        $this->registerProductForms();
        $this->registerPaymentDrivers();
        $this->registerSettings();
        $this->registerMarketingConsent();
        $this->registerOrderViewUrl();
        $this->registerVisualEditorBlocks();
    }

    /**
     * The descriptor this package registers with the engine (spec §14).
     *
     * The storefront owns no tables, columns, migrations, meta namespaces, or
     * product types, so it ships no uninstaller.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public static function satelliteDescriptor(): array
    {
        return [
            'package_name'    => self::PACKAGE_NAME,
            'version'         => self::VERSION,
            'label'           => __( 'Storefront (Inertia)' ),
            'migration_paths' => [],
            'config_keys'     => [ self::CONFIG_KEY ],
            'meta_namespaces' => [],
            'tables'          => [],
            'columns'         => [],
            'product_types'   => [],
        ];
    }

    /**
     * Registers the package with the engine's `SatelliteRegistry`.
     *
     * @since 1.0.0
     *
     * @return bool True when the satellite is active.
     */
    protected function registerSatellite(): bool
    {
        return $this->app->make( SatelliteRegistry::class )->register( self::satelliteDescriptor() );
    }

    /**
     * Registers the config, views, and translations publish tags.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerPublishing(): void
    {
        $this->publishes(
            [
                __DIR__ . '/../config/artisanpack/ecommerce-storefront-inertia.php' => config_path( 'artisanpack/ecommerce-storefront-inertia.php' ),
            ],
            'ecommerce-storefront-inertia-config',
        );

        $this->publishes(
            [
                __DIR__ . '/../resources/views' => resource_path( 'views/vendor/' . self::VIEW_NAMESPACE ),
            ],
            'ecommerce-storefront-inertia-views',
        );

        $this->publishes(
            [
                __DIR__ . '/../lang' => $this->app->langPath( 'vendor/' . self::LANG_NAMESPACE ),
            ],
            'ecommerce-storefront-inertia-lang',
        );
    }

    /**
     * Loads the package views (the root view) under `ecommerce-storefront-inertia`.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerViews(): void
    {
        $this->loadViewsFrom( __DIR__ . '/../resources/views', self::VIEW_NAMESPACE );
    }

    /**
     * Loads the JSON translation catalogues.
     *
     * Published catalogues in `lang/vendor/ecommerce-storefront` are loaded
     * too so a host can override individual strings.
     *
     * Runs from register(), not boot(): the translator loads a locale's JSON
     * lines once and caches them, so a provider that calls `__()` while it
     * boots ahead of this one would otherwise cache the locale without the
     * storefront's catalogue, and every storefront string would stay in
     * English.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerTranslations(): void
    {
        $this->loadJsonTranslationsFrom( __DIR__ . '/../lang' );
        $this->loadJsonTranslationsFrom( $this->app->langPath( 'vendor/' . self::LANG_NAMESPACE ) );
    }

    /**
     * Registers the Artisan commands.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerCommands(): void
    {
        if ( ! $this->app->runningInConsole() ) {
            return;
        }

        $this->commands( [
            InstallCommand::class,
        ] );
    }

    /**
     * Registers the storefront and account routes and the Inertia
     * middleware alias.
     *
     * Skipped when the routes are cached (the cache already holds them) or
     * when `storefront.routes_enabled` is false, for hosts that route the
     * pages themselves.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerRoutes(): void
    {
        Route::aliasMiddleware( HandleStorefrontInertiaRequests::ALIAS, HandleStorefrontInertiaRequests::class );

        if ( $this->app->routesAreCached() ) {
            return;
        }

        if ( ! (bool) config( self::CONFIG_KEY . '.storefront.routes_enabled', true ) ) {
            return;
        }

        $this->loadRoutesFrom( __DIR__ . '/../routes/storefront.php' );
        $this->loadRoutesFrom( __DIR__ . '/../routes/account.php' );
    }

    /**
     * Clears the storefront cache (category tree, facet and category
     * counts) whenever the catalog changes ({@see StorefrontCache}).
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerCacheInvalidation(): void
    {
        StorefrontCache::boot();
    }

    /**
     * Leaves products whose type package is uninstalled out of every
     * catalog listing (`ap.ecommerce.product.listQuery`), since their pages
     * 404. Covers the catalog, product grids, and database search.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerListingFilter(): void
    {
        addFilter( 'ap.ecommerce.product.listQuery', static function ( mixed $query ): mixed {
            return $query instanceof Builder
                ? $query->whereIn( ( new ProductModel() )->qualifyColumn( 'type' ), app( ProductTypeRegistry::class )->keys() )
                : $query;
        } );
    }

    /**
     * Registers the core purchase forms, leaving any a satellite
     * registered first in place (#5).
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerProductForms(): void
    {
        $registry = $this->app->make( ProductFormRegistry::class );

        foreach ( self::PRODUCT_FORMS as $type => $form ) {
            if ( ! $registry->has( $type ) ) {
                $registry->register( $type, $form );
            }
        }
    }

    /**
     * Registers the commerce blocks, patterns and templates when
     * visual-editor is installed and `visual_editor.blocks` is on
     * (spec §11, #10). Does nothing otherwise.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerVisualEditorBlocks(): void
    {
        StorefrontBlocks::boot( $this->app );
    }

    /**
     * Registers the core payment drivers and the ones listed in
     * `payments.drivers` (`driver => client component key`), leaving any a
     * satellite registered first in place. Configured drivers win over
     * core ones.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerPaymentDrivers(): void
    {
        $registry = $this->app->make( PaymentDriverRegistry::class );

        if ( ! $registry->has( 'redirect' ) ) {
            $registry->register( 'redirect', 'redirect', static fn ( array $config ): array => PaymentDriverProps::redirect( $config ) );
        }

        if ( ! $registry->has( 'stripe-payment-element' ) ) {
            $registry->register( 'stripe-payment-element', 'stripe-payment-element', static fn ( array $config ): array => PaymentDriverProps::stripe( $config ) );
        }

        foreach ( (array) config( self::CONFIG_KEY . '.payments.drivers', [] ) as $driver => $component ) {
            if ( is_string( $driver ) && '' !== trim( $driver ) && is_string( $component ) && '' !== trim( $component ) ) {
                $registry->register( $driver, $component );
            }
        }
    }

    /**
     * Adds the store owner's checkout choices (layout, terms page) to the
     * engine's settings, so the admin's settings screen can change them.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerSettings(): void
    {
        CheckoutLayout::registerSettings( $this->app->make( SettingsRegistry::class ) );
    }

    /**
     * Keeps the marketing consent given at checkout on the placed order
     * and the customer, including for orders the provider's webhook
     * places ({@see CheckoutMarketingConsent}).
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerMarketingConsent(): void
    {
        CheckoutMarketingConsent::boot();
    }

    /**
     * Points the engine's guest order links (confirmation emails,
     * `checkout.order_view_url`) at the storefront's signed order page
     * (spec §7.6), unless the host set its own. Skipped when the storefront
     * doesn't register its routes. The base is `app.url` (the current
     * request's only when that's empty).
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerOrderViewUrl(): void
    {
        $current = config( 'artisanpack.ecommerce.checkout.order_view_url' );

        if ( ( is_string( $current ) && '' !== trim( $current ) ) || ! (bool) config( self::CONFIG_KEY . '.storefront.routes_enabled', true ) ) {
            return;
        }

        $prefix = StorefrontRoutes::pathPrefix();
        $path   = ( '' === $prefix ? '' : $prefix . '/' ) . 'order/{token}';
        $base   = rtrim( trim( (string) config( 'app.url', '' ) ), '/' );

        // Built from `app.url`, not the booting request: the engine bakes
        // this into queued emails, and a webhook can boot the app on an
        // internal host or plain http.
        config( [ 'artisanpack.ecommerce.checkout.order_view_url' => '' === $base ? url( $path ) : $base . '/' . $path ] );
    }
}
