<?php

/**
 * The fixed demo store.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Testing;

use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Seeds the same small demo store every time.
 *
 * Runs the engine's `ecommerce:seed-demo` with a fixed size and random seed,
 * the store ecommerce-storefront-livewire's browser suite uses (12 products,
 * 5 orders, seed 44). The feature tests here, the stories in
 * ecommerce-storefront-react and ecommerce-storefront-vue, and the
 * `@artisanpack-ui/testing` parity gates all seed it, so a page shows the
 * same products in every stack and screenshots compare.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class DemoStore
{
    /**
     * The `ecommerce:seed-demo` options.
     *
     * @since 1.0.0
     *
     * @var array<string, bool|int>
     */
    public const OPTIONS = [
        '--products' => 12,
        '--orders'   => 5,
        '--seed'     => 44,
        '--force'    => true,
    ];

    /**
     * Seeds the demo store into an empty store.
     *
     * @since 1.0.0
     *
     * @param  bool  $fresh  Empty the engine's tables first.
     *
     * @throws RuntimeException When the seeder fails.
     *
     * @return void
     */
    public static function seed( bool $fresh = false ): void
    {
        $options = self::OPTIONS + ( $fresh ? [ '--fresh' => true ] : [] );

        if ( 0 !== Artisan::call( 'ecommerce:seed-demo', $options ) ) {
            throw new RuntimeException( 'ecommerce:seed-demo failed: ' . trim( Artisan::output() ) );
        }
    }
}
