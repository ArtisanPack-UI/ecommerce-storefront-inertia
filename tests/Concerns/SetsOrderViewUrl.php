<?php

declare( strict_types=1 );

namespace Tests\Concerns;

/**
 * Boots the storefront in an app that set the engine's
 * `checkout.order_view_url` itself.
 */
trait SetsOrderViewUrl
{
    /**
     * Sets the host's order link before the storefront boots.
     *
     * @param  \Illuminate\Foundation\Application  $app  The application.
     */
    protected function defineEnvironment( $app ): void
    {
        parent::defineEnvironment( $app );

        $app['config']->set( 'artisanpack.ecommerce.checkout.order_view_url', 'https://orders.example.test/{token}' );
    }
}
