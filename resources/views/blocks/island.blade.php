{{--
    A commerce block rendered for visual-editor (see Blocks\StorefrontBlock).

    The element carries the block's name, clamped attributes and props as
    JSON; the React or Vue storefront hydrates it with the component it
    registered for the name (`data-ec-block-interactive` marks the blocks
    that take input: add to cart, cart contents, checkout steps, product
    grid, single product, product catalog and product reviews). Until
    then, and in the editor canvas, which runs no storefront code, the
    plain-HTML fallback shows. In an editor preview that fell back to the
    newest product, a sample notice sits above it.

    @package    ArtisanPack_UI
    @subpackage EcommerceStorefrontInertia

    @since      1.0.0
--}}
<div
    class="ec-commerce-block ec-commerce-block--{{ $slug }}"
    data-commerce-block="{{ $slug }}"
    data-ec-block="{{ $name }}"
    data-ec-block-attributes="{{ $blockAttributes }}"
    data-ec-block-props="{{ $props }}"
    @if ( $interactive ) data-ec-block-interactive @endif
>
    @if ( $sample )
        <div class="ec-block-notice ec-block-notice--sample" data-commerce-sample>
            <p class="ec-block-notice__title"><span>{{ __( 'Sample product' ) }}</span></p>
            <p class="ec-block-notice__message">{{ __( 'Showing the newest product as a sample. On a product page this block shows that page\'s product; set a product ID in the block settings to always show one product.' ) }}</p>
        </div>
    @endif
    <div class="ec-commerce-block__fallback" data-ec-block-fallback>
        @if ( null !== $fallback['heading'] )
            <h2 class="ec-commerce-block__heading">{{ $fallback['heading'] }}</h2>
        @endif
        @if ( [] !== $fallback['items'] )
            <ul class="ec-commerce-block__items">
                @foreach ( $fallback['items'] as $item )
                    <li>
                        @if ( null !== $item['url'] )
                            <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                        @else
                            <span>{{ $item['label'] }}</span>
                        @endif
                        @if ( null !== $item['detail'] )
                            <span class="ec-commerce-block__detail">{{ $item['detail'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
