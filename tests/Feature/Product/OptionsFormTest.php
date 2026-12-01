<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductChild;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Registries\ProductTypeRegistry;
use ArtisanPackUI\Ecommerce\Services\PriceQuoteService;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\OptionsForm;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\ProductTypes\ConfiguredPrintProductType;
use Tests\Fixtures\ProductTypes\EngravedProductType;

describe( 'a type\'s option schema', function (): void {
    beforeEach( function (): void {
        app( ProductTypeRegistry::class )->register( EngravedProductType::KEY, new EngravedProductType() );

        $this->product = Product::factory()->create( [ 'type' => EngravedProductType::KEY, 'name' => 'Pocket watch' ] );
        ProductPrice::factory()->forPriceable( $this->product )->create( [ 'currency' => 'USD', 'price_amount' => 9900, 'compare_at_amount' => null ] );

        $this->add = fn ( array $data ) => $this->post( '/shop/products/' . $this->product->slug . '/cart', [ 'quantity' => 1, ...$data ] );
    } );

    it( 'is the form for a type with options and no registered form, built from the schema', function (): void {
        $this->get( '/shop/products/' . $this->product->slug )
            ->assertInertia( fn ( Assert $page ) => $page
                ->where( 'form.component', 'options' )
                ->where( 'form.props.fields.0.type', 'info' )
                ->where( 'form.props.fields.0.label', 'Hand engraved' )
                ->where( 'form.props.fields.0.help', 'Ships in 3 days.' )
                ->where( 'form.props.fields.1.name', 'engraving.text' )
                ->where( 'form.props.fields.1.id', 'ec-product-' . $this->product->id . '-option-engraving-text' )
                ->where( 'form.props.fields.1.required', true )
                ->where( 'form.props.fields.1.maxLength', 20 )
                ->where( 'form.props.fields.2.options.1', [ 'value' => 'script', 'label' => 'Script', 'hint' => null, 'delta' => null, 'image' => null, 'swatch' => null, 'disabled' => false, 'reason' => null ] )
                ->where( 'form.props.fields.3.type', 'checkbox' )
                ->has( 'form.props.fields', 4 )
                ->missing( 'form.props.fields.1.rules' )
                ->where( 'form.props.values.engraving.font', 'serif' )
                ->where( 'form.props.values.gift_wrap', false )
                ->where( 'form.props.separately', false )
                ->where( 'form.props.optionsUrl', '/shop/products/' . $this->product->slug . '/options' ) );
    } );

    it( 'validates the fields with their own rules', function ( array $options, string $error ): void {
        ( $this->add )( [ 'options' => $options ] )->assertSessionHasErrors( $error );

        expect( Cart::query()->count() )->toBe( 0 );
    } )->with( [
        'required'       => [ [], 'options.engraving.text' ],
        'too long'       => [ [ 'engraving' => [ 'text' => str_repeat( 'x', 21 ) ] ], 'options.engraving.text' ],
        'unknown option' => [ [ 'engraving' => [ 'text' => 'J.M.', 'font' => 'comic' ] ], 'options.engraving.font' ],
    ] );

    it( 'accepts as many emoji as the max rule allows, counting code points', function (): void {
        ( $this->add )( [ 'options' => [ 'engraving' => [ 'text' => str_repeat( '😀', 20 ) ] ] ] )->assertSessionDoesntHaveErrors( 'options.engraving.text' );
    } );

    it( 'adds the product with the values as line options', function (): void {
        ( $this->add )( [ 'options' => [ 'engraving' => [ 'text' => 'J.M.', 'font' => 'script' ], 'gift_wrap' => true ] ] )->assertSessionHasNoErrors();

        expect( Cart::query()->sole()->items()->sole()->options )->toMatchArray( [
            'engraving' => [ 'text' => 'J.M.', 'font' => 'script' ],
            'gift_wrap' => true,
        ] );
    } );

    it( 'advertises the text limit every field is validated against when a declared one is higher', function (): void {
        $maxLength = new ReflectionMethod( OptionsForm::class, 'maxLength' );

        expect( $maxLength->invoke( null, [ 'max:20' ] ) )->toBe( 20 )
            ->and( $maxLength->invoke( null, 'required|max:2000' ) )->toBe( OptionsForm::TEXT_MAX_LENGTH )
            ->and( $maxLength->invoke( null, [ 'max:50', 'max:30' ] ) )->toBe( 30 )
            ->and( $maxLength->invoke( null, [ 'required' ] ) )->toBeNull();
    } );
} );

describe( 'separately-added fields', function (): void {
    beforeEach( function (): void {
        $this->group = Product::factory()->grouped()->create();
        $this->mug   = makeProduct( 900, [ 'name' => 'Mug' ] );
        $this->vase  = makeProduct( 2500, [ 'name' => 'Vase' ] );

        $this->mugRow  = ProductChild::factory()->create( [ 'parent_product_id' => $this->group->id, 'child_product_id' => $this->mug->id, 'position' => 0 ] );
        $this->vaseRow = ProductChild::factory()->create( [ 'parent_product_id' => $this->group->id, 'child_product_id' => $this->vase->id, 'position' => 1 ] );

        $this->form = new OptionsForm( $this->group, 'options' );
    } );

    it( 'adds them as their own lines and asks for at least one', function (): void {
        expect( fn () => $this->form->lines( [ 'options' => [] ] ) )->toThrow( Illuminate\Validation\ValidationException::class );

        $lines = $this->form->lines( [ 'options' => [ 'items' => [ $this->mugRow->id => 3 ] ] ] );

        expect( $lines )->toHaveCount( 1 )
            ->and( $lines[0] )->toMatchArray( [ 'product_id' => $this->mug->id, 'quantity' => 3, 'field' => 'options.items.' . $this->mugRow->id ] )
            ->and( $this->form->rules() )->not->toHaveKey( 'quantity' )
            ->and( $this->form->blockedReason() )->toBeNull();
    } );
} );

it( 'adds the product itself while its only separately-added field is hidden', function (): void {
    $product = makeProduct( 1500, [ 'name' => 'Starter kit' ] );
    $field   = static fn ( array $field ): array => $field + [ 'options' => [], 'rules' => [], 'required' => false, 'default' => null, 'help' => null, 'meta' => [], 'maxLength' => null, 'visibleWhen' => [], 'disables' => [], 'cards' => false, 'id' => 'f-' . $field['name'] ];

    $form = new class( $product, 'options', [
        $field( [ 'type' => 'checkbox', 'name' => 'extras', 'label' => 'Add extras', 'default' => false ] ),
        $field( [ 'type' => 'quantity', 'name' => 'refill', 'label' => 'Refills', 'meta' => [ 'add_separately' => true, 'product_id' => $product->id ], 'visibleWhen' => [ [ 'field' => 'extras', 'in' => [ '1' ] ] ] ] ),
    ] ) extends OptionsForm {
        public function __construct( Product $product, string $key, private array $schema )
        {
            parent::__construct( $product, $key );
        }

        protected function fields(): array
        {
            return $this->schema;
        }
    };

    $lines = $form->lines( [ 'quantity' => 2, 'options' => [ 'extras' => false ] ] );

    expect( $form->rules( [ 'quantity' => 2, 'options' => [ 'extras' => false ] ] ) )->toHaveKey( 'quantity' )
        ->and( $lines )->toHaveCount( 1 )
        ->and( $lines[0] )->toMatchArray( [ 'product_id' => $product->id, 'quantity' => 2, 'field' => 'quantity' ] )
        ->and( $form->rules( [ 'options' => [ 'extras' => true ] ] ) )->not->toHaveKey( 'quantity' );
} );

describe( 'the richer schema', function (): void {
    beforeEach( function (): void {
        if ( ! class_exists( PriceQuoteService::class ) ) {
            $this->markTestSkipped( 'Needs engine 1.4 (PriceQuoteService).' );
        }

        app( ProductTypeRegistry::class )->register( ConfiguredPrintProductType::KEY, new ConfiguredPrintProductType() );

        $this->print = Product::factory()->create( [ 'type' => ConfiguredPrintProductType::KEY, 'name' => 'Harbour print' ] );
        ProductPrice::factory()->forPriceable( $this->print )->create( [ 'currency' => 'USD', 'price_amount' => 6000, 'compare_at_amount' => null ] );
        setStock( $this->print, 10 );

        $this->redraw = fn ( array $options ) => $this->postJson( '/shop/products/' . $this->print->slug . '/options', [ 'options' => $options ] )->assertOk();
        $this->field  = fn ( $response, string $name ): ?array => collect( $response->json( 'props.fields' ) )->firstWhere( 'name', $name );
    } );

    it( 'sends swatches, cards, price differences and a disabled choice with its hint', function (): void {
        $this->get( '/shop/products/' . $this->print->slug )
            ->assertInertia( fn ( Assert $page ) => $page
                ->where( 'form.props.reactive', true )
                ->where( 'form.props.showsQuote', true )
                // No frame is chosen yet, so there is nothing to quote.
                ->where( 'form.props.quotedPrice', null )
                ->where( 'form.props.unitPrice', null )
                ->where( 'form.props.fields.0.options.0', [ 'value' => 'oak', 'label' => 'Black oak', 'hint' => null, 'delta' => '+$15.00', 'image' => null, 'swatch' => '#2b2118', 'disabled' => false, 'reason' => null ] )
                ->where( 'form.props.fields.0.options.2.swatch', 'https://example.com/linen.jpg' )
                ->where( 'form.props.fields.0.options.3.disabled', true )
                ->where( 'form.props.fields.0.options.3.hint', 'Back in January' )
                ->where( 'form.props.fields.1.cards', true )
                ->where( 'form.props.fields.1.options.0.image.url', 'https://example.com/small.jpg' ) );
    } );

    it( 'shows a field only while its visible_when conditions hold', function (): void {
        expect( ( $this->field )( ( $this->redraw )( [ 'frame' => 'none' ] ), 'mat' ) )->toBeNull()
            ->and( ( $this->field )( ( $this->redraw )( [ 'frame' => 'oak' ] ), 'mat' ) )->not->toBeNull()
            ->and( ( $this->field )( ( $this->redraw )( [ 'copies' => 2 ] ), 'copy_note' ) )->not->toBeNull();
    } );

    it( 'disables the choices another choice rules out, and clears one already picked', function (): void {
        $response = ( $this->redraw )( [ 'frame' => 'oak', 'paper' => 'rag', 'gift' => true ] );
        $rag      = collect( ( $this->field )( $response, 'paper' )['options'] )->firstWhere( 'value', 'rag' );

        expect( $rag )->toMatchArray( [ 'disabled' => true, 'reason' => 'Not available with This is a gift' ] )
            ->and( $response->json( 'props.values.paper' ) )->toBeNull();
    } );

    it( 'refuses a disabled choice sent anyway', function (): void {
        $this->post( '/shop/products/' . $this->print->slug . '/cart', [ 'quantity' => 1, 'options' => [ 'frame' => 'oak', 'size' => 'large', 'paper' => 'rag' ] ] )
            ->assertSessionHasErrors( [ 'options.paper' => 'Choose an available Paper.' ] );

        $this->post( '/shop/products/' . $this->print->slug . '/cart', [ 'quantity' => 1, 'options' => [ 'frame' => 'walnut' ] ] )
            ->assertSessionHasErrors( [ 'options.frame' => 'Choose an available Frame.' ] );
    } );

    it( 'quotes the chosen options live', function (): void {
        $response = ( $this->redraw )( [ 'frame' => 'oak', 'size' => 'large' ] );

        expect( $response->json( 'props.quotedPrice' ) )->toBe( '$120.00' )
            ->and( $response->json( 'props.unitPrice.amount' ) )->toBe( 12000 );
    } );

    it( 'adds the visible fields only, priced by the engine', function (): void {
        $this->post( '/shop/products/' . $this->print->slug . '/cart', [ 'quantity' => 1, 'options' => [ 'frame' => 'none', 'mat' => 'black', 'gift_note' => 'Left over' ] ] )
            ->assertSessionHasNoErrors();

        $line = Cart::query()->sole()->items()->sole();

        expect( $line->options )->toBe( [ 'frame' => 'none', 'size' => 'small', 'paper' => 'matte', 'gift' => false ] )
            ->and( (int) $line->unit_price_amount )->toBe( 6000 );
    } );

    it( 'validates a conditional field only while it shows', function (): void {
        $this->post( '/shop/products/' . $this->print->slug . '/cart', [ 'quantity' => 1, 'options' => [ 'frame' => 'ash', 'gift' => true ] ] )
            ->assertSessionHasErrors( 'options.gift_note' );

        $this->post( '/shop/products/' . $this->print->slug . '/cart', [ 'quantity' => 1, 'options' => [ 'frame' => 'ash', 'gift' => true, 'gift_note' => 'Happy birthday' ] ] )
            ->assertSessionHasNoErrors();

        expect( Cart::query()->sole()->items()->sole()->options['gift_note'] )->toBe( 'Happy birthday' );
    } );

    it( 'shows a price difference only in the shopper\'s currency and drops unsafe images and malformed conditions', function (): void {
        $normalized = new ReflectionMethod( OptionsForm::class, 'normalizedOption' );
        $conditions = new ReflectionMethod( OptionsForm::class, 'conditions' );

        expect( $normalized->invoke( null, [ 'value' => 'a', 'price_delta' => [ 'amount' => 500, 'currency' => 'EUR' ] ], 'USD' )['delta'] )->toBeNull()
            ->and( $normalized->invoke( null, [ 'value' => 'a', 'price_delta' => [ 'amount' => -250, 'currency' => 'USD' ] ], 'USD' )['delta'] )->toBe( '−$2.50' )
            ->and( $normalized->invoke( null, [ 'value' => 'a', 'image' => [ 'url' => 'javascript:alert(1)' ], 'swatch' => [ 'hex' => 'red' ] ], 'USD' ) )->toMatchArray( [ 'image' => null, 'swatch' => null ] )
            ->and( $conditions->invoke( null, [ [ 'field' => 'frame', 'in' => [ 'oak', true ] ], [ 'field' => 'bad name!', 'in' => [ 'x' ] ], 'junk' ] ) )->toBe( [ [ 'field' => 'frame', 'in' => [ 'oak', '1' ] ] ] );
    } );
    it( 'redraws from the known fields only, without failing on an array where a choice belongs', function (): void {
        $response = ( $this->redraw )( [ 'frame' => [ 'oak' ], 'paper' => [ 'rag' ], 'evil' => [ 'deep' => [ 'nested' => str_repeat( 'x', 50 ) ] ] ] );

        expect( $response->json( 'props.values' ) )->not->toHaveKey( 'evil' )
            ->and( array_keys( $response->json( 'props.values' ) ) )->toEqualCanonicalizing( [ 'frame', 'size', 'paper', 'mat', 'gift', 'gift_note', 'copies', 'copy_note' ] );
    } );

    it( 'refuses an oversized redraw', function (): void {
        $this->postJson( '/shop/products/' . $this->print->slug . '/options', [ 'options' => array_fill( 0, 101, 'x' ) ] )
            ->assertUnprocessable()
            ->assertJsonValidationErrors( 'options' );
    } );
} );
