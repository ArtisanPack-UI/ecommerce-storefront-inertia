<?php

declare( strict_types=1 );

namespace Tests\Concerns;

/**
 * Boots the package beside a Livewire storefront: its own path and route names.
 *
 * @since 1.0.0
 */
trait MovesStorefrontRoutes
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

        $app['config']->set( 'artisanpack.ecommerce-storefront-inertia.storefront.route_prefix', '/shop-inertia/' );
        $app['config']->set( 'artisanpack.ecommerce-storefront-inertia.storefront.route_name_prefix', 'shop.inertia' );
    }
}
