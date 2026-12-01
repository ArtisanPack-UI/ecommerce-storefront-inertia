<?php

/**
 * Stand-in for cms-framework's template resolver.
 *
 * Loaded only by the tests that simulate an installed cms-framework.
 * `$saved` lists the saved template slugs; `$blocks` gives a slug's block
 * tree (empty by default); `$fails` makes every lookup throw.
 */

declare( strict_types=1 );

namespace ArtisanPackUI\CMSFramework\Modules\SiteEditor\Resolution;

use RuntimeException;

if ( ! class_exists( __NAMESPACE__ . '\\TemplateResolver', false ) ) {
    class TemplateResolver
    {
        public static array $saved = [];

        public static array $blocks = [];

        public static bool $fails = false;

        public function resolve( string $slug ): ?object
        {
            if ( self::$fails ) {
                throw new RuntimeException( 'Template lookup failed.' );
            }

            return in_array( $slug, self::$saved, true ) ? (object) [ 'slug' => $slug, 'theme' => 'acme', 'blocks' => self::$blocks[ $slug ] ?? [] ] : null;
        }
    }
}
