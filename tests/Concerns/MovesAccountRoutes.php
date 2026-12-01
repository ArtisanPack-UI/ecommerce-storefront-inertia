<?php

declare( strict_types=1 );

namespace Tests\Concerns;

/**
 * Moves the account routes to another path and name prefix, as a host
 * running the storefront beside ecommerce-storefront-livewire would.
 */
trait MovesAccountRoutes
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

        $app['config']->set( 'artisanpack.ecommerce-storefront-inertia.account.route_prefix', '/my-account/' );
        $app['config']->set( 'artisanpack.ecommerce-storefront-inertia.account.route_name_prefix', 'account.inertia' );
    }
}
