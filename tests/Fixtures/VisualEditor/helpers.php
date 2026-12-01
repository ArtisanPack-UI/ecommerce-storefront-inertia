<?php

/**
 * Helpers for the visual-editor block tests.
 */

declare( strict_types=1 );

use ArtisanPackUI\CMSFramework\Modules\SiteEditor\Resolution\TemplateResolver;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlocks;
use Illuminate\Support\Facades\Route;

if ( ! function_exists( 'installVisualEditor' ) ) {
    /**
     * Simulates an installed visual-editor and returns its stub.
     *
     * @return ArtisanPackUI\VisualEditor\VisualEditor
     */
    function installVisualEditor(): ArtisanPackUI\VisualEditor\VisualEditor
    {
        require_once __DIR__ . '/VisualEditorStub.php';

        $editor = new ArtisanPackUI\VisualEditor\VisualEditor();

        app()->instance( StorefrontBlocks::EDITOR, $editor );

        return $editor;
    }
}

if ( ! function_exists( 'installTemplates' ) ) {
    /**
     * Simulates visual-editor and cms-framework's template resolver, with
     * `$saved` templates saved (`$blocks` their trees), and turns
     * templates on or off.
     *
     * @param  array<int, string>                       $saved   Saved template slugs.
     * @param  bool                                     $on      `visual_editor.templates`.
     * @param  array<string, array<int, array<mixed>>>  $blocks  Slug => block tree.
     *
     * @return void
     */
    function installTemplates( array $saved = [], bool $on = true, array $blocks = [] ): void
    {
        installVisualEditor();

        require_once __DIR__ . '/TemplateResolverStub.php';

        config( [ 'artisanpack.ecommerce-storefront-inertia.visual_editor.templates' => $on ] );

        TemplateResolver::$saved  = $saved;
        TemplateResolver::$blocks = $blocks;
        TemplateResolver::$fails  = false;
    }
}

if ( ! function_exists( 'fakePreviewRoute' ) ) {
    /**
     * Registers a stand-in for visual-editor's preview route that renders
     * `$block` the way the editor's preview endpoint does.
     *
     * @param  StorefrontBlock  $block  The block.
     *
     * @return void
     */
    function fakePreviewRoute( StorefrontBlock $block ): void
    {
        Route::post( '_test/blocks/preview', static function () use ( $block ): string {
            $attrs = $block->validateAttrs( (array) request()->input( 'attributes', [] ) );

            abort_unless( $block->authorize( auth()->user(), $attrs ), 403 );

            return $block->render( $attrs );
        } )->name( StorefrontBlock::PREVIEW_ROUTE );

        app( 'router' )->getRoutes()->refreshNameLookups();
    }
}

if ( ! function_exists( 'islandProps' ) ) {
    /**
     * The props JSON of the first island in rendered block HTML.
     *
     * @param  string  $html  Rendered block.
     *
     * @return array<string, mixed>|null
     */
    function islandProps( string $html ): ?array
    {
        if ( 1 !== preg_match( '/data-ec-block-props="([^"]*)"/', $html, $match ) ) {
            return null;
        }

        $props = json_decode( html_entity_decode( $match[1], ENT_QUOTES ), true );

        return is_array( $props ) ? $props : null;
    }
}
