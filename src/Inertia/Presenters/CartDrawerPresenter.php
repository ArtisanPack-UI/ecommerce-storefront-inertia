<?php

/**
 * Cart drawer presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartAdditions;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartFeedback;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Inertia\Inertia;
use Throwable;

/**
 * Builds the cart drawer's contents (typed as `StorefrontCartDrawer` in
 * -core), shared with every storefront page as the top-level
 * `ecommerceStorefrontCart` prop.
 *
 * Ported from ecommerce-storefront-livewire's `Cart\Drawer`. The drawer
 * lives in the layout and opens from any page, but its lines are listed
 * only once it opens, so the prop is optional: a page loads without it,
 * and the drawer asks for it with a partial reload
 * (`only: ['ecommerceStorefront', 'ecommerceStorefrontCart']`, which also
 * refreshes the header count). Changes made in the drawer ask for it the
 * same way, so their redirect back brings the drawer up to date. Right
 * after an add to cart that opens the drawer (`cart.after_add` is
 * `drawer`), the prop comes with the page.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CartDrawerPresenter
{
    /**
     * The shared prop's key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PROP = 'ecommerceStorefrontCart';

    /**
     * The shared prop: loaded with the page when the drawer is about to
     * open, else only on request.
     *
     * @since 1.0.0
     *
     * @return mixed
     */
    public static function prop(): mixed
    {
        $resolve = static fn (): array => self::present();

        return CartAdditions::pull()['openCart'] ? $resolve : Inertia::optional( $resolve );
    }

    /**
     * The drawer's contents: the cart summary ({@see CartPresenter::summary()}),
     * the free-shipping meter, the links in its footer, and the feedback
     * of the change that led here.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public static function present(): array
    {
        try {
            $cart = app( StorefrontCart::class )->current();
        } catch ( Throwable $exception ) {
            report( $exception );

            $cart = null;
        }

        $summary = CartPresenter::summary( $cart );

        return [
            ...$summary,
            'freeShipping' => null === $cart || [] === $summary['lines'] ? null : CartPresenter::freeShipping( $cart ),
            'urls'         => [
                'cart'     => StorefrontRoutes::has( 'cart' ) ? StorefrontRoutes::url( 'cart' ) : null,
                'checkout' => StorefrontRoutes::has( 'checkout' ) ? StorefrontRoutes::url( 'checkout' ) : null,
                'catalog'  => StorefrontRoutes::has( 'catalog' ) ? StorefrontRoutes::url( 'catalog' ) : null,
            ],
            'feedback'     => CartFeedback::current(),
        ];
    }
}
