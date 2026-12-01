<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ActionTokens;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Support\Carbon;

it( 'runs a write once per token and replays its result', function (): void {
    $cart  = Cart::factory()->create();
    $runs  = 0;
    $token = ActionGuard::issue( 'checkout', 'place-order', $cart );
    $write = function () use ( &$runs ): array {
        $runs++;

        return [ 'order' => 7 ];
    };

    expect( ActionGuard::run( $token, 'checkout', 'place-order', $write, $cart ) )->toBe( [ 'order' => 7 ] )
        ->and( ActionGuard::run( $token, 'checkout', 'place-order', $write, $cart ) )->toBe( [ 'order' => 7 ] )
        ->and( $runs )->toBe( 1 );
} );

it( 'refuses a token for another action, subject, or shopper, or one that expired', function (): void {
    $cart  = Cart::factory()->create();
    $other = Cart::factory()->create();
    $token = ActionGuard::issue( 'checkout', 'place-order', $cart );
    $write = static fn (): bool => true;

    expect( ActionGuard::run( $token, 'checkout', 'place-order', $write, $other ) )->toBeNull()
        ->and( ActionGuard::run( $token, 'checkout', 'cancel', $write, $cart ) )->toBeNull()
        ->and( ActionGuard::run( 'not-a-token', 'checkout', 'place-order', $write, $cart ) )->toBeNull()
        ->and( array_column( (array) session( Toasts::SESSION_KEY ), 'title' ) )->toContain( 'This page has expired.' );

    $this->actingAs( makeUser() );

    expect( ActionGuard::run( $token, 'checkout', 'place-order', $write, $cart ) )->toBeNull();

    $fresh = ActionGuard::issue( 'checkout', 'place-order', $cart );

    Carbon::setTestNow( now()->addSeconds( ActionTokens::TTL_SECONDS + 1 ) );

    expect( ActionGuard::run( $fresh, 'checkout', 'place-order', $write, $cart ) )->toBeNull();

    Carbon::setTestNow();
} );
