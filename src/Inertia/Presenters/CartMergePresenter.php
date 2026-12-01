<?php

/**
 * Cart merge prompt presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Services\CurrentCart;
use ArtisanPackUI\Ecommerce\ValueObjects\CartMergeResolution;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Contracts\Auth\Authenticatable;
use Throwable;

/**
 * Builds the layout's `cartMerge` prop (typed as `StorefrontCartMerge` in
 * -core): the prompt shown on any page while a signed-in shopper's guest
 * cart and account cart wait to be combined in different currencies.
 *
 * Ported from ecommerce-storefront-livewire's `Cart\MergePrompt`. The
 * choices come in the order the buttons are drawn: "Don't merge" (ghost),
 * switch to the account's currency (outline), keep the guest cart's
 * currency (solid, the primary action). Each posts its `value` as
 * `resolution` to `url`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CartMergePresenter
{
    /**
     * The prompt, or null when no merge is waiting (or for a guest).
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The signed-in user.
     *
     * @return array{guestCurrency: string, accountCurrency: string, url: string, choices: array<int, array{value: string, label: string, variant: 'ghost'|'outline'|'solid'}>}|null
     */
    public static function present( ?Authenticatable $user ): ?array
    {
        if ( null === $user || ! app()->bound( 'session' ) || ! StorefrontRoutes::has( 'cart.merge' ) ) {
            return null;
        }

        try {
            $pending = app( CurrentCart::class )->pendingMerge( app( 'session' )->driver() );
        } catch ( Throwable $exception ) {
            report( $exception );

            return null;
        }

        if ( null === $pending ) {
            return null;
        }

        return [
            'guestCurrency'   => $pending->guestCurrency,
            'accountCurrency' => $pending->accountCurrency,
            'url'             => StorefrontRoutes::url( 'cart.merge', [], false ),
            'choices'         => [
                [ 'value' => CartMergeResolution::CancelMerge->value, 'label' => __( "Don't merge" ), 'variant' => 'ghost' ],
                [ 'value' => CartMergeResolution::SwitchToAccountCurrency->value, 'label' => __( 'Switch to :currency', [ 'currency' => $pending->accountCurrency ] ), 'variant' => 'outline' ],
                [ 'value' => CartMergeResolution::KeepGuestCurrency->value, 'label' => __( 'Keep :currency', [ 'currency' => $pending->guestCurrency ] ), 'variant' => 'solid' ],
            ],
        ];
    }
}
