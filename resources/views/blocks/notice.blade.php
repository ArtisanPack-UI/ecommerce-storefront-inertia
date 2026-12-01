{{--
    A commerce block's notice in the editor preview, when there is nothing
    to show or the block failed (see Blocks\StorefrontBlock). The block's
    title over the message, in a dashed frame so it never reads as
    storefront content; `$error` swaps in the error frame.

    @package    ArtisanPack_UI
    @subpackage EcommerceStorefrontInertia

    @since      1.0.0
--}}
<div
    @class( [ 'ec-block-notice', 'ec-block-notice--error' => $error ] )
    data-commerce-block="{{ $slug }}"
    data-commerce-block-notice
    data-icon="{{ $icon }}"
    @if ( $error ) data-error @endif
>
    <p class="ec-block-notice__title"><span>{{ $title }}</span></p>
    <p class="ec-block-notice__message">{{ $message }}</p>
</div>
