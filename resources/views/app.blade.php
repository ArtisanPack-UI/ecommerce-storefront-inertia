{{--
    The storefront's Inertia root view.

    Every storefront page renders into this view (`inertia.root_view`). It
    loads the Vite entry in `inertia.entry`, which boots Inertia with the
    storefront's page resolver from @artisanpack-ui/ecommerce-storefront-react
    or -vue, and embeds the current locale's translations for `__()` and
    `trans_choice()` from @artisanpack-ui/ecommerce-storefront-core. Inertia
    visits between storefront pages reuse both.

    `dir` follows `storefront.rtl_locales` (Support\TextDirection).

    The title, meta tags and JSON-LD come from Support\StorefrontSeo
    (`ecommerce-storefront-inertia::partials.seo`) on a page the SSR server
    didn't render, so they are there without JavaScript; they carry the
    `inertia` and `data-inertia` attributes (Inertia 2 and 3), so the client's
    `<Head>` takes them over. A page
    the SSR server rendered gets them from `@inertiaHead` instead.

    The Vite entries are `inertia.entry`, filterable with
    `ap.ecommerceStorefrontInertia.layout.viteEntries` (add the host's own
    stylesheet, for example).

    Publish with `php artisan vendor:publish --tag=ecommerce-storefront-inertia-views`.

    @package    ArtisanPack_UI
    @subpackage EcommerceStorefrontInertia

    @since      1.0.0
--}}
@php
    use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo;
    use ArtisanPackUI\EcommerceStorefrontInertia\Support\Translations;

    $entry = (string) config( 'artisanpack.ecommerce-storefront-inertia.inertia.entry', 'resources/js/ecommerce-storefront.tsx' );
    $stack = (string) config( 'artisanpack.ecommerce-storefront-inertia.inertia.stack', 'react' );

    $viteEntries = array_values( array_filter(
        (array) applyFilters( 'ap.ecommerceStorefrontInertia.layout.viteEntries', [ $entry ] ),
        static fn ( mixed $viteEntry ): bool => is_string( $viteEntry ) && '' !== $viteEntry,
    ) );
@endphp
<!DOCTYPE html>
<html lang="{{ Translations::htmlLang() }}" dir="{{ Translations::direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script type="application/json" id="ecommerce-storefront-translations">{!! Translations::json() !!}</script>
    @if ( 'react' === $stack )
        @viteReactRefresh
    @endif
    @if ( [] !== $viteEntries )
        @vite( $viteEntries )
    @endif
    @inertiaHead
    @if ( empty( $__inertiaSsrResponse ) )
        <title inertia data-inertia>{{ app( StorefrontSeo::class )->documentTitle() }}</title>
        @include( 'ecommerce-storefront-inertia::partials.seo' )
    @endif
    @if ( StorefrontSeo::seoPackageInstalled() )
        <x-dynamic-component component="seo:schema" />
    @endif
</head>
<body class="ec-storefront">
    @inertia
</body>
</html>
