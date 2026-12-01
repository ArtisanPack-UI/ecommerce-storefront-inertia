<?php

/**
 * Commerce block props controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlocks;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * JSON: a commerce block's props, for a block the React or Vue storefront
 * renders from saved visual-editor content that carries neither a
 * template's `blockProps` nor a server-rendered island.
 *
 * Query: `name` (`artisanpack-commerce/product-grid`), `attributes` (the
 * block's attributes as JSON, clamped like the editor's), and `product`
 * (the id of the product the page is about, for product blocks left at
 * `productId` 0). Answers `{ block }`: the block's presentation
 * (`StorefrontBlock::present()`), or null when it has nothing to show. An
 * unknown or unavailable block, or blocks turned off (visual-editor
 * missing, `visual_editor.blocks` off), is a 404.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class BlockPropsController extends Controller
{
    /**
     * The longest `attributes` JSON accepted, in bytes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_ATTRIBUTES_LENGTH = 4096;

    /**
     * A block's props.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return JsonResponse
     */
    public function show( Request $request ): JsonResponse
    {
        $name = $request->query( 'name' );

        abort_unless( StorefrontBlocks::available( app() ), 404 );
        abort_unless( is_string( $name ) && 1 === preg_match( '#^' . preg_quote( StorefrontBlock::NAMESPACE, '#' ) . '/[a-z0-9-]{1,64}$#', $name ), 404 );
        abort_if( null === StorefrontBlocks::find( $name ), 404 );

        $productId = filter_var( $request->query( 'product' ), FILTER_VALIDATE_INT );

        if ( is_int( $productId ) && $productId > 0 ) {
            $product = Product::query()->storefrontVisible()->find( $productId );

            if ( null !== $product && ! $product->typeIsMissing() ) {
                app( StorefrontContext::class )->setProduct( $product );
            }
        }

        return PrivatePages::keep( response()->json( [ 'block' => StorefrontBlocks::present( $name, self::attributes( $request->query( 'attributes' ) ) ) ] ) );
    }

    /**
     * The `attributes` query as an array: empty when it is missing, too
     * long, or not a JSON object.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The query value.
     *
     * @return array<string, mixed>
     */
    private static function attributes( mixed $value ): array
    {
        if ( ! is_string( $value ) || '' === $value || strlen( $value ) > self::MAX_ATTRIBUTES_LENGTH ) {
            return [];
        }

        $decoded = json_decode( $value, true, 8 );

        return is_array( $decoded ) && ! array_is_list( $decoded ) ? $decoded : [];
    }
}
