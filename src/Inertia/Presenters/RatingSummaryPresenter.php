<?php

/**
 * Rating summary presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\SafeUrl;
use NumberFormatter;

/**
 * The data ecommerce-storefront-livewire's `<x-artisanpack-ec-rating-summary>`
 * draws, as a `StorefrontRatingSummary` prop: the average (clamped to 0–5,
 * formatted to one decimal in the app locale), the stars to fill (whole and
 * to the nearest half), the review count and its text (":count reviews"),
 * the spoken label ("Rated 4.5 out of 5, 12 reviews") and a safe link to
 * the reviews. With no reviews the page shows "No reviews yet" (unless it
 * hides an empty summary).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class RatingSummaryPresenter
{
    /**
     * A rating summary.
     *
     * @since 1.0.0
     *
     * @param  float|int|null  $rating  The average rating, 0–5.
     * @param  int|null        $count   The number of reviews.
     * @param  string|null     $href    Where the summary links (the reviews), when safe.
     *
     * @return array{rating: float, formatted: string, stars: int, starValue: float, count: int, countText: string, compactCount: string, spokenLabel: string, href: string|null}
     */
    public static function present( float|int|null $rating, ?int $count, ?string $href = null ): array
    {
        $rating    = max( 0.0, min( 5.0, (float) $rating ) );
        $count     = max( 0, (int) $count );
        $formatted = self::format( $rating );
        $countText = trans_choice( ':count review|:count reviews', $count, [ 'count' => $count ] );
        $href      = SafeUrl::href( $href );

        return [
            'rating'       => $rating,
            'formatted'    => $formatted,
            'stars'        => (int) round( $rating ),
            'starValue'    => round( $rating * 2 ) / 2,
            'count'        => $count,
            'countText'    => $countText,
            'compactCount' => __( '(:count)', [ 'count' => $count ] ),
            'spokenLabel'  => __( 'Rated :rating out of 5, :reviews', [ 'rating' => $formatted, 'reviews' => $countText ] ),
            'href'         => '' === $href ? null : $href,
        ];
    }

    /**
     * The rating to one decimal in the app locale ("4.5", "4,5", "4").
     *
     * @since 1.0.0
     *
     * @param  float  $rating  The rating.
     *
     * @return string
     */
    public static function format( float $rating ): string
    {
        $formatter = new NumberFormatter( app()->getLocale(), NumberFormatter::DECIMAL );
        $formatter->setAttribute( NumberFormatter::MIN_FRACTION_DIGITS, 0 );
        $formatter->setAttribute( NumberFormatter::MAX_FRACTION_DIGITS, 1 );

        $formatted = $formatter->format( round( $rating, 1 ) );

        return false === $formatted ? (string) round( $rating, 1 ) : $formatted;
    }
}
