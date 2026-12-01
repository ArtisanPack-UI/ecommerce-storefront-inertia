<?php

declare( strict_types=1 );

namespace Tests\Concerns;

/**
 * Boots the package with `storefront.routes_enabled` off.
 *
 * @since 1.0.0
 */
trait DisablesStorefrontRoutes
{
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
        parent::defineEnvironment( $app );

        $app['config']->set( 'artisanpack.ecommerce-storefront-inertia.storefront.routes_enabled', false );
    }
}
