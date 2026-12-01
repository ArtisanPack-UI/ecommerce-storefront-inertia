<?php

/**
 * Address format controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AddressFormPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The `address-format` JSON route: a country's address parts (regions,
 * region and postcode labels, whether a postcode is required, its hint),
 * for the address form when the shopper picks another country
 * ({@see AddressFormPresenter::format()}). The Livewire form re-renders on
 * the server instead.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class AddressFormatController extends Controller
{
    /**
     * A country's address format.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request (`country`, an ISO 3166-1 alpha-2 code).
     *
     * @return JsonResponse
     */
    public function show( Request $request ): JsonResponse
    {
        $validated = $request->validate( [
            'country' => [ 'nullable', 'string', 'regex:/^[A-Za-z]{2}$/' ],
        ] );

        return response()->json( AddressFormPresenter::format( $validated['country'] ?? null ) );
    }
}
