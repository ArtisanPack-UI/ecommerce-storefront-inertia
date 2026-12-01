<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductChild;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use Illuminate\Database\Eloquent\Model;
use Inertia\Testing\AssertableInertia as Assert;

afterEach( function (): void {
    Model::preventLazyLoading( false );
} );

describe( 'grouped', function (): void {
    beforeEach( function (): void {
        $this->group = Product::factory()->grouped()->create( [ 'name' => 'Tea set' ] );
        $this->pot   = makeProduct( 3000, [ 'name' => 'Teapot' ] );
        $this->cup   = makeProduct( 800, [ 'name' => 'Cup' ] );
        $this->draft = Product::factory()->draft()->create( [ 'name' => 'Draft saucer' ] );

        $this->potRow   = ProductChild::factory()->create( [ 'parent_product_id' => $this->group->id, 'child_product_id' => $this->pot->id, 'position' => 0 ] );
        $this->cupRow   = ProductChild::factory()->create( [ 'parent_product_id' => $this->group->id, 'child_product_id' => $this->cup->id, 'position' => 1 ] );
        $this->draftRow = ProductChild::factory()->create( [ 'parent_product_id' => $this->group->id, 'child_product_id' => $this->draft->id, 'position' => 2 ] );

        $this->add = fn ( array $quantities ) => $this->post( '/shop/products/' . $this->group->slug . '/cart', [ 'quantities' => $quantities ] );
    } );

    it( 'lists the visible products with their own prices, stock, and unit prices', function (): void {
        setStock( $this->cup, 0 );

        $this->get( '/shop/products/' . $this->group->slug )
            ->assertInertia( fn ( Assert $page ) => $page
                ->where( 'form.component', 'grouped' )
                ->where( 'form.props.showQuantity', false )
                ->where( 'form.props.canAdd', true )
                ->has( 'form.props.rows', 2 )
                ->where( 'form.props.rows.0.id', $this->potRow->id )
                ->where( 'form.props.rows.0.name', 'Teapot' )
                ->where( 'form.props.rows.0.price.amount', '$30.00' )
                ->where( 'form.props.rows.0.unitPrice.amount', 3000 )
                ->where( 'form.props.rows.0.buyable', true )
                ->where( 'form.props.rows.1.stock.status', 'out_of_stock' )
                ->where( 'form.props.rows.1.buyable', false )
                ->where( 'form.props.backInStock', null ) );
    } );

    it( 'adds 2 of one product and 1 of another as separate lines', function (): void {
        ( $this->add )( [ $this->potRow->id => 2, $this->cupRow->id => 1 ] )->assertSessionHasNoErrors();

        expect( Cart::query()->sole()->items()->pluck( 'quantity', 'product_id' )->all() )->toBe( [ $this->pot->id => 2, $this->cup->id => 1 ] );
    } );

    it( 'asks for at least one quantity', function (): void {
        ( $this->add )( [ $this->potRow->id => 0 ] )->assertSessionHasErrors( [ 'quantities' => 'Choose a quantity for at least one product.' ] );
    } );

    it( 'rejects a bad quantity', function ( mixed $quantity, string $message ): void {
        ( $this->add )( [ $this->potRow->id => $quantity ] )->assertSessionHasErrors( [ "quantities.{$this->potRow->id}" => $message ] );
    } )->with( [
        'fraction' => [ '1.5', 'Enter a whole number.' ],
        'negative' => [ -1, 'Enter 0 or more.' ],
        'too many' => [ 10001, 'You can add at most 10000 at once.' ],
    ] );

    it( 'shows the engine\'s reason next to the product it refused and adds the rest', function (): void {
        setStock( $this->cup, 1 );

        ( $this->add )( [ $this->potRow->id => 1, $this->cupRow->id => 5 ] )
            ->assertSessionHasErrors( "quantities.{$this->cupRow->id}" )
            ->assertSessionDoesntHaveErrors( "quantities.{$this->potRow->id}" );

        expect( Cart::query()->sole()->items()->sole()->product_id )->toBe( $this->pot->id );
    } );

    it( 'ignores a child id that is not in the group', function (): void {
        ( $this->add )( [ $this->draftRow->id => 1, 999999 => 2 ] )->assertSessionHasErrors( 'quantities' );

        expect( Cart::query()->first()?->items()->count() ?? 0 )->toBe( 0 );
    } );
} );

describe( 'bundled', function (): void {
    beforeEach( function (): void {
        $this->bundle = Product::factory()->bundled()->create( [ 'name' => 'Starter kit' ] );
        ProductPrice::factory()->forPriceable( $this->bundle )->create( [ 'currency' => 'USD', 'price_amount' => 4500, 'compare_at_amount' => null ] );

        $this->brush = makeProduct( 1000, [ 'name' => 'Brush' ] );
        $this->paint = makeProduct( 900, [ 'name' => 'Paint' ] );

        ProductChild::factory()->create( [ 'parent_product_id' => $this->bundle->id, 'child_product_id' => $this->brush->id, 'quantity' => 2 ] );
        ProductChild::factory()->create( [ 'parent_product_id' => $this->bundle->id, 'child_product_id' => $this->paint->id, 'quantity' => 3, 'position' => 1 ] );
    } );

    it( 'lists what the bundle includes, with the total and the saving for one set', function (): void {
        // 2 × $10 + 3 × $9 = $47 on their own; the set is $45.
        $this->get( '/shop/products/' . $this->bundle->slug )
            ->assertInertia( fn ( Assert $page ) => $page
                ->where( 'form.component', 'bundled' )
                ->where( 'form.props.items.0.name', 'Brush' )
                ->where( 'form.props.items.0.quantity', 2 )
                ->where( 'form.props.items.1.quantity', 3 )
                ->where( 'form.props.total.formatted', '$45.00' )
                ->where( 'form.props.saving.amount', 200 )
                ->where( 'form.props.saving.formatted', '$2.00' ) );
    } );

    it( 'shows no saving when the members cost no more on their own', function (): void {
        ProductPrice::query()->where( 'priceable_id', $this->bundle->id )->where( 'priceable_type', $this->bundle->getMorphClass() )->update( [ 'price_amount' => 6000 ] );

        $this->get( '/shop/products/' . $this->bundle->slug )
            ->assertInertia( fn ( Assert $page ) => $page->where( 'form.props.saving', null )->where( 'form.props.total.amount', 6000 ) );
    } );

    it( 'adds the bundle as one line at the bundle price', function (): void {
        $this->post( '/shop/products/' . $this->bundle->slug . '/cart', [ 'quantity' => 2 ] )->assertSessionHasNoErrors();

        $item = Cart::query()->sole()->items()->sole();

        expect( $item->product_id )->toBe( $this->bundle->id )->and( $item->quantity )->toBe( 2 );
    } );

    it( 'is blocked when a member is out of stock', function (): void {
        setStock( $this->paint, 0 );

        $this->get( '/shop/products/' . $this->bundle->slug )
            ->assertInertia( fn ( Assert $page ) => $page->where( 'form.props.canAdd', false )->where( 'form.props.total', null ) );
    } );

    it( 'counts a member pinned to a variant at the variant\'s price, without lazy loading', function (): void {
        $made = makeVariableProduct( [ 'red/m' => [ 'price' => 3000, 'stock' => 9 ] ], [], 'KIT' );
        ProductChild::query()->where( 'parent_product_id', $this->bundle->id )->delete();
        ProductChild::factory()->create( [ 'parent_product_id' => $this->bundle->id, 'child_product_id' => $made['product']->id, 'child_variant_id' => $made['variants']['red/m']->id, 'quantity' => 2 ] );

        Model::preventLazyLoading();

        $this->get( '/shop/products/' . $this->bundle->slug )
            ->assertInertia( fn ( Assert $page ) => $page
                ->where( 'form.props.items.0.name', 'Linen shirt — Red / M' )
                ->where( 'form.props.saving.amount', 1500 ) );
    } );
} );

describe( 'digital', function (): void {
    beforeEach( function (): void {
        $this->makeDigital = static function ( array $meta = [] ): Product {
            $product = Product::factory()->digital()->create( [ 'name' => 'Field guide', 'meta' => $meta ] );
            ProductPrice::factory()->forPriceable( $product )->create( [ 'currency' => 'USD', 'price_amount' => 1500, 'compare_at_amount' => null ] );

            return $product;
        };
    } );

    it( 'says nothing is shipped and lists the downloads', function (): void {
        $product = ( $this->makeDigital )();
        DigitalFile::factory()->create( [ 'product_id' => $product->id, 'label' => 'Guide (PDF)' ] );
        DigitalFile::factory()->create( [ 'product_id' => $product->id, 'label' => 'Old edition', 'archived_at' => now() ] );

        $this->get( '/shop/products/' . $product->slug )
            ->assertInertia( fn ( Assert $page ) => $page
                ->where( 'form.component', 'digital' )
                ->where( 'form.props.notes', [
                    'Delivered digitally — nothing is shipped.',
                    'Includes: Guide (PDF)',
                    'Download up to 5 times within 30 days of purchase.',
                ] )
                ->where( 'form.props.licenseTypes', [] )
                ->where( 'form.props.unitPrice.formatted', '$15.00' ) );
    } );

    it( 'uses the product\'s own download limits and licence notes', function (): void {
        $product = ( $this->makeDigital )( [ 'digital' => [ 'download_limit' => 0, 'download_expiry_days' => 0 ], 'licensing' => [ 'enabled' => true, 'activations_limit' => 3 ] ] );

        $this->get( '/shop/products/' . $product->slug )
            ->assertInertia( fn ( Assert $page ) => $page->where( 'form.props.notes', [
                'Delivered digitally — nothing is shipped.',
                'Download as often as you like.',
                'Includes a licence key for 3 activations per copy.',
            ] ) );
    } );

    it( 'adds the product', function (): void {
        $product = ( $this->makeDigital )();

        $this->post( '/shop/products/' . $product->slug . '/cart', [ 'quantity' => 1 ] )->assertSessionHasNoErrors();

        expect( Cart::query()->sole()->items()->sole()->product_id )->toBe( $product->id );
    } );

    it( 'requires a licence type when the product offers several, and puts it on the line', function (): void {
        $product = ( $this->makeDigital )( [ 'licensing' => [ 'types' => [ 'personal', 'team' ] ] ] );

        $this->get( '/shop/products/' . $product->slug )
            ->assertInertia( fn ( Assert $page ) => $page
                ->where( 'form.props.licenseTypes', [ [ 'value' => 'personal', 'label' => 'personal' ], [ 'value' => 'team', 'label' => 'team' ] ] )
                ->where( 'form.props.licenseType', '' ) );

        $this->post( '/shop/products/' . $product->slug . '/cart', [ 'quantity' => 1 ] )
            ->assertSessionHasErrors( [ 'license_type' => 'Choose a licence.' ] );

        $this->post( '/shop/products/' . $product->slug . '/cart', [ 'quantity' => 1, 'license_type' => 'team' ] )->assertSessionHasNoErrors();

        expect( Cart::query()->sole()->items()->sole()->options )->toMatchArray( [ 'license_type' => 'team' ] );
    } );

    it( 'preselects the only licence type and refuses an unknown one', function (): void {
        $product = ( $this->makeDigital )( [ 'licensing' => [ 'types' => [ 'personal' ] ] ] );

        $this->get( '/shop/products/' . $product->slug )
            ->assertInertia( fn ( Assert $page ) => $page->where( 'form.props.licenseType', 'personal' ) );

        $this->post( '/shop/products/' . $product->slug . '/cart', [ 'quantity' => 1, 'license_type' => 'pirate' ] )
            ->assertSessionHasErrors( 'license_type' );
    } );
} );
