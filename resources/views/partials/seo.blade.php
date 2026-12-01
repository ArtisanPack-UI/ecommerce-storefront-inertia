{{--
    The page's search-engine tags (spec §12): description, canonical URL,
    robots, Open Graph, and JSON-LD. See Support\StorefrontSeo.

    The root view includes this on a full page load that wasn't rendered by
    the SSR server, so crawlers read the tags without running JavaScript.
    Every tag carries both `inertia` (Inertia 2's head manager) and
    `data-inertia` (Inertia 3's): once the React or Vue layout's `<Head>`
    renders the `ecommerceStorefront.seo` prop, the head manager replaces
    these tags instead of leaving a stale set beside its own.

    When artisanpack-ui/seo is installed the JSON-LD goes to its schema
    collector instead (printed by the root view's `<x-seo:schema />`).

    @package    ArtisanPack_UI
    @subpackage EcommerceStorefrontInertia

    @since      1.0.0
--}}
@php
    $ecommerceSeoInstance = app( \ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo::class );
    $ecommerceSeoMeta     = $ecommerceSeoInstance->meta();
@endphp
@if ( null !== $ecommerceSeoMeta['description'] )
    <meta name="description" content="{{ $ecommerceSeoMeta['description'] }}" inertia data-inertia>
@endif
@if ( null !== $ecommerceSeoMeta['robots'] )
    <meta name="robots" content="{{ $ecommerceSeoMeta['robots'] }}" inertia data-inertia>
@endif
@if ( null !== $ecommerceSeoMeta['canonical'] )
    <link rel="canonical" href="{{ $ecommerceSeoMeta['canonical'] }}" inertia data-inertia>
@endif
@if ( \ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo::showsOpenGraph( $ecommerceSeoMeta ) )
    <meta property="og:title" content="{{ $ecommerceSeoMeta['title'] }}" inertia data-inertia>
    <meta property="og:type" content="{{ $ecommerceSeoMeta['type'] }}" inertia data-inertia>
    <meta property="og:site_name" content="{{ \ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo::siteName() }}" inertia data-inertia>
    @if ( null !== $ecommerceSeoMeta['description'] )
        <meta property="og:description" content="{{ $ecommerceSeoMeta['description'] }}" inertia data-inertia>
    @endif
    @if ( null !== $ecommerceSeoMeta['canonical'] )
        <meta property="og:url" content="{{ $ecommerceSeoMeta['canonical'] }}" inertia data-inertia>
    @endif
    @if ( null !== $ecommerceSeoMeta['image'] )
        <meta property="og:image" content="{{ $ecommerceSeoMeta['image'] }}" inertia data-inertia>
        <meta name="twitter:card" content="summary_large_image" inertia data-inertia>
    @endif
@endif
@foreach ( $ecommerceSeoInstance->inlineSchemas() as $ecommerceSchema )
    <script type="application/ld+json" inertia data-inertia>{!! \ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo::json( $ecommerceSchema ) !!}</script>
@endforeach
