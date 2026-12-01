<?php

/**
 * Base test case.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace Tests;

use ArtisanPackUI\Core\CoreServiceProvider;
use ArtisanPackUI\Ecommerce\Providers\EcommerceServiceProvider;
use ArtisanPackUI\EcommerceStorefrontInertia\EcommerceStorefrontInertiaServiceProvider;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Translations;
use ArtisanPackUI\Hooks\Providers\HooksServiceProvider;
use ArtisanPackUI\Security\SecurityServiceProvider;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;
use Laravel\Scout\ScoutServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

/**
 * Boots the engine, Inertia and the storefront in Testbench.
 *
 * Vite is replaced with a stub (no manifest is built here), and Inertia's
 * page-file check is off: the pages live in ecommerce-storefront-react and
 * ecommerce-storefront-vue.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
abstract class TestCase extends BaseTestCase
{
    /**
     * Sets up the test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * Resets static state between tests.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Translations::flush();

        parent::tearDown();
    }

    /**
     * The package providers.
     *
     * @since 1.0.0
     *
     * @param  mixed  $app  The application.
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders( $app ): array
    {
        return [
            CoreServiceProvider::class,
            HooksServiceProvider::class,
            SecurityServiceProvider::class,
            SanctumServiceProvider::class,
            ScoutServiceProvider::class,
            EcommerceServiceProvider::class,
            InertiaServiceProvider::class,
            EcommerceStorefrontInertiaServiceProvider::class,
        ];
    }

    /**
     * Loads the users table.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom( __DIR__ . '/Fixtures/migrations' );
    }

    /**
     * Configures the environment.
     *
     * @since 1.0.0
     *
     * @param  mixed  $app  The application.
     *
     * @return void
     */
    protected function defineEnvironment( $app ): void
    {
        $app['config']->set( 'app.key', 'base64:' . base64_encode( random_bytes( 32 ) ) );

        $app['config']->set( 'database.default', 'testbench' );
        $app['config']->set( 'database.connections.testbench', [
            'driver'                  => 'sqlite',
            'database'                => ':memory:',
            'prefix'                  => '',
            'foreign_key_constraints' => true,
        ] );

        $app['config']->set( 'inertia.testing.ensure_pages_exist', false );
    }
}
