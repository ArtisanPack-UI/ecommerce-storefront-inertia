<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\ProductImage;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\GalleryPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\OptionsPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\PriceRangePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;

describe( 'swatches', function (): void {
    it( 'presents colour, image, and text swatches', function (): void {
        $swatches = OptionsPresenter::swatches( [
            [ 'value' => 'red', 'label' => 'Red', 'swatch' => '#ff0000', 'selected' => true ],
            [ 'value' => 'leaf', 'label' => 'Leaf', 'swatch' => 'https://cdn.example.test/leaf.png' ],
            [ 'value' => 'plain', 'label' => 'Plain', 'count' => 4, 'meta' => '+$2.00' ],
            [ 'value' => 'gone', 'label' => 'Gone', 'disabled' => true, 'soldOut' => true, 'reason' => 'Out of stock' ],
            'not an option',
        ] );

        expect( $swatches )->toHaveCount( 4 )
            ->and( $swatches[0] )->toBe( [ 'value' => 'red', 'label' => 'Red', 'color' => '#ff0000', 'image' => null, 'count' => null, 'meta' => null, 'selected' => true, 'disabled' => false, 'soldOut' => false, 'reason' => null ] )
            ->and( $swatches[1] )->image->toBe( 'https://cdn.example.test/leaf.png' )->color->toBeNull()
            ->and( $swatches[2] )->count->toBe( 4 )->meta->toBe( '+$2.00' )
            ->and( $swatches[3] )->disabled->toBeTrue()->soldOut->toBeTrue()->reason->toBe( 'Out of stock' )
            ->and( OptionsPresenter::chosenLabel( $swatches ) )->toBe( 'Red' );
    } );

    it( 'drops unsafe swatches', function (): void {
        $swatches = OptionsPresenter::swatches( [
            [ 'value' => 'a', 'label' => 'A', 'swatch' => 'red; background:url(javascript:alert(1))' ],
            [ 'value' => 'b', 'label' => 'B', 'swatch' => 'javascript:alert(1)' ],
        ] );

        expect( array_column( $swatches, 'color' ) )->toBe( [ null, null ] )
            ->and( array_column( $swatches, 'image' ) )->toBe( [ null, null ] )
            ->and( OptionsPresenter::chosenLabel( $swatches ) )->toBeNull();
    } );
} );

describe( 'choice cards', function (): void {
    it( 'presents each card\'s text, a safe image, and its state', function (): void {
        $cards = OptionsPresenter::choiceCards( [
            [ 'value' => 'standard', 'label' => 'Standard', 'hint' => '3–5 days', 'meta' => '$5.00', 'selected' => true, 'image' => [ 'url' => '/img/box.png', 'srcset' => '/img/box-2x.png 2x', 'alt' => 'Box' ] ],
            [ 'value' => 'express', 'hint' => ' ', 'disabled' => true, 'reason' => 'Not to your address', 'image' => [ 'url' => 'javascript:x' ] ],
        ] );

        expect( $cards[0] )->toBe( [
            'value'    => 'standard',
            'label'    => 'Standard',
            'hint'     => '3–5 days',
            'meta'     => '$5.00',
            'image'    => [ 'url' => '/img/box.png', 'srcset' => '/img/box-2x.png 2x', 'alt' => 'Box' ],
            'selected' => true,
            'disabled' => false,
            'reason'   => null,
        ] )
            ->and( $cards[1] )->label->toBe( 'express' )->hint->toBeNull()->image->toBeNull()->disabled->toBeTrue();
    } );
} );

describe( 'select options', function (): void {
    it( 'maps options with custom keys and keeps disabled ones marked', function (): void {
        expect( OptionsPresenter::selectOptions( [
            [ 'code' => 'US', 'title' => 'United States' ],
            [ 'code' => 'CA', 'title' => 'Canada', 'disabled' => true ],
            [ 'code' => 'MX' ],
            [ 'title' => 'No value' ],
            'nope',
        ], 'code', 'title' ) )->toBe( [
            [ 'value' => 'US', 'label' => 'United States' ],
            [ 'value' => 'CA', 'label' => 'Canada', 'disabled' => true ],
            [ 'value' => 'MX', 'label' => 'MX' ],
        ] );
    } );
} );

describe( 'price range', function (): void {
    it( 'presents the bounds in minor units with the currency\'s symbol and divisor', function ( string $currency, string $symbol, int $divisor, int $decimals ): void {
        expect( PriceRangePresenter::present( 0, 5000, strtolower( $currency ) ) )
            ->currency->toBe( $currency )
            ->symbol->toBe( $symbol )
            ->divisor->toBe( $divisor )
            ->decimals->toBe( $decimals );
    } )->with( [
        'euro'  => [ 'EUR', '€', 100, 2 ],
        'yen'   => [ 'JPY', '¥', 1, 0 ],
        'dinar' => [ 'KWD', 'KWD', 1000, 3 ],
    ] );

    it( 'clamps the chosen bounds into the range', function (): void {
        expect( PriceRangePresenter::present( 1000, 9000, 'USD', 0, 2500, 20000 ) )
            ->from->toBe( 2500 )
            ->to->toBe( 9000 )
            ->step->toBe( 1 )
            ->and( PriceRangePresenter::present( 1000, 500, 'USD', 100, 10, null ) )
            ->max->toBe( 1000 )
            ->from->toBe( 1000 )
            ->to->toBeNull();
    } );
} );

describe( 'gallery', function (): void {
    it( 'keeps the safe images, with their full size and alt text', function (): void {
        $gallery = GalleryPresenter::present( [
            [ 'url' => 'https://cdn.example.test/1.jpg', 'alt' => 'Front', 'key' => 'featured', 'media_id' => 4, 'width' => 800, 'height' => 600 ],
            [ 'url' => 'https://cdn.example.test/2.jpg', 'full' => 'https://cdn.example.test/2-full.jpg' ],
            [ 'url' => 'javascript:alert(1)', 'alt' => 'Bad' ],
        ], 'Mug', 5, 'sideways' );

        expect( $gallery )
            ->name->toBe( 'Mug' )
            ->active->toBe( 1 )
            ->thumbnails->toBe( 'bottom' )
            ->zoom->toBeTrue()
            ->and( $gallery['items'] )->toBe( [
                [ 'key' => 'featured', 'mediaId' => 4, 'url' => 'https://cdn.example.test/1.jpg', 'srcset' => null, 'full' => 'https://cdn.example.test/1.jpg', 'alt' => 'Front', 'width' => 800, 'height' => 600 ],
                [ 'key' => 'image-1', 'mediaId' => null, 'url' => 'https://cdn.example.test/2.jpg', 'srcset' => null, 'full' => 'https://cdn.example.test/2-full.jpg', 'alt' => 'Mug', 'width' => null, 'height' => null ],
            ] );
    } );

    it( 'has no active image without images', function (): void {
        expect( GalleryPresenter::present( [], 'Mug', 0, 'start', false ) )
            ->items->toBe( [] )
            ->active->toBe( 0 )
            ->thumbnails->toBe( 'start' )
            ->zoom->toBeFalse();
    } );

    it( 'builds the gallery from the featured image and gallery rows without duplicates', function (): void {
        $product = makeProduct( 1000, [ 'name' => 'Mug', 'meta' => [ 'featured_image_url' => 'https://cdn.example.test/a.jpg' ] ] );
        ProductImage::factory()->create( [ 'product_id' => $product->id, 'media_id' => null, 'image_url' => 'https://cdn.example.test/a.jpg', 'position' => 0 ] );
        ProductImage::factory()->create( [ 'product_id' => $product->id, 'media_id' => null, 'image_url' => 'https://cdn.example.test/b.jpg', 'alt_text' => 'Side', 'position' => 1 ] );

        $items = GalleryPresenter::present( ProductImages::gallery( $product ), 'Mug' )['items'];

        expect( array_column( $items, 'url' ) )->toBe( [ 'https://cdn.example.test/a.jpg', 'https://cdn.example.test/b.jpg' ] )
            ->and( array_column( $items, 'alt' ) )->toBe( [ 'Mug', 'Side' ] )
            ->and( $items[0]['key'] )->toBe( 'featured' );
    } );
} );

describe( 'image URLs', function (): void {
    it( 'accepts same-origin root-relative paths and refuses everything unsafe', function ( string $url, ?string $expected ): void {
        expect( ProductImages::safeUrl( $url ) )->toBe( $expected );
    } )->with( [
        'root-relative'     => [ '/storage/a.jpg', '/storage/a.jpg' ],
        'absolute https'    => [ 'https://cdn.example.test/a.jpg', 'https://cdn.example.test/a.jpg' ],
        'protocol-relative' => [ '//evil.test/a.jpg', null ],
        'slash-backslash'   => [ '/\\evil.test/a.jpg', null ],
        'inner backslash'   => [ '/images\\a.jpg', null ],
        'whitespace'        => [ '/a b.jpg', null ],
        'control character' => [ "/a\x01.jpg", null ],
        'quote'             => [ '/a.jpg"onerror="x', null ],
        'javascript'        => [ 'javascript:alert(1)', null ],
        'data'              => [ 'data:image/png;base64,xx', null ],
        'relative'          => [ 'images/a.jpg', null ],
    ] );

    it( 'keeps a root-relative srcset', function (): void {
        expect( ProductImages::safeSrcset( '/a-480.jpg 480w, /a-960.jpg 960w' ) )->toBe( '/a-480.jpg 480w, /a-960.jpg 960w' )
            ->and( ProductImages::safeSrcset( '/a-480.jpg 480w, //evil.test/b.jpg 960w' ) )->toBeNull();
    } );
} );
