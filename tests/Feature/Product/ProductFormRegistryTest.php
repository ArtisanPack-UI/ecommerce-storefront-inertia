<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Registries\ProductTypeRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\BundledForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\DigitalForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\GroupedForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\OptionsForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\SimpleForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\VariableForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;
use Tests\Fixtures\ProductTypes\EngravedProductType;

it( 'resolves the core forms by product type, keyed by type', function ( string $type, string $class ): void {
    $form = app( ProductFormRegistry::class )->for( Product::factory()->create( [ 'type' => $type ] ) );

    expect( $form )->toBeInstanceOf( $class )
        ->and( $form->key() )->toBe( $type );
} )->with( [
    'simple'   => [ 'simple', SimpleForm::class ],
    'variable' => [ 'variable', VariableForm::class ],
    'grouped'  => [ 'grouped', GroupedForm::class ],
    'bundled'  => [ 'bundled', BundledForm::class ],
    'digital'  => [ 'digital', DigitalForm::class ],
] );

it( 'lets a satellite register (or replace) a form', function (): void {
    app( ProductTypeRegistry::class )->register( EngravedProductType::KEY, new EngravedProductType() );

    $engraving = new class( new Product() ) extends SimpleForm {};

    $registry = app( ProductFormRegistry::class );
    $registry->register( EngravedProductType::KEY, $engraving::class );
    $registry->register( 'simple', DigitalForm::class );

    expect( $registry->for( Product::factory()->create( [ 'type' => EngravedProductType::KEY ] ) ) )->toBeInstanceOf( $engraving::class )
        ->and( $registry->keyFor( Product::factory()->create( [ 'type' => EngravedProductType::KEY ] ) ) )->toBe( EngravedProductType::KEY )
        ->and( $registry->for( Product::factory()->create() ) )->toBeInstanceOf( DigitalForm::class )
        ->and( $registry->has( 'simple' ) )->toBeTrue()
        ->and( $registry->all() )->toHaveKey( EngravedProductType::KEY );
} );

it( 'falls back to the options form, then to none', function (): void {
    app( ProductTypeRegistry::class )->register( EngravedProductType::KEY, new EngravedProductType() );

    $registry = app( ProductFormRegistry::class );
    $empty    = new ProductFormRegistry();

    expect( $registry->for( Product::factory()->create( [ 'type' => EngravedProductType::KEY ] ) ) )->toBeInstanceOf( OptionsForm::class )
        ->and( $registry->keyFor( Product::factory()->create( [ 'type' => EngravedProductType::KEY ] ) ) )->toBe( ProductFormRegistry::OPTIONS_FORM )
        ->and( $empty->for( Product::factory()->create( [ 'type' => EngravedProductType::KEY ] ) ) )->toBeNull()
        ->and( $registry->for( Product::factory()->create( [ 'type' => 'uninstalled-satellite-type' ] ) ) )->toBeNull();
} );

it( 'refuses an empty type or a class that is not a purchase form', function ( string $type, string $form ): void {
    expect( fn () => app( ProductFormRegistry::class )->register( $type, $form ) )->toThrow( InvalidArgumentException::class );
} )->with( [
    'empty type'    => [ ' ', SimpleForm::class ],
    'empty form'    => [ 'simple', '' ],
    'not a form'    => [ 'simple', stdClass::class ],
] );
