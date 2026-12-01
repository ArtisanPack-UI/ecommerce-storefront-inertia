<?php

/**
 * Product reviews presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Reviews\ProductRatingAggregator;
use ArtisanPackUI\Ecommerce\Reviews\ReviewEligibility;
use ArtisanPackUI\Ecommerce\Services\ReviewService;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Builds the product page's reviews section (typed as
 * `StorefrontProductReviews` in -core).
 *
 * Ported from ecommerce-storefront-livewire's `Product\Reviews`: the rating
 * histogram and average, one page of approved reviews (`reviews-page`),
 * optionally filtered to one rating (`review-rating`), and whether and why
 * the shopper may write a review. The form posts to `product.reviews.store`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class ReviewsPresenter
{
    /**
     * The query parameter of the reviews page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PAGE_NAME = 'reviews-page';

    /**
     * The query parameter of the rating filter.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const RATING_PARAMETER = 'review-rating';

    /**
     * The eligibility reason for a signed-in shopper with no linkable customer.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CUSTOMER_UNAVAILABLE = 'customer-unavailable';

    /**
     * The section's props.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     * @param  Request   $request  The request (filter and page).
     * @param  int|null  $perPage  Reviews per page (1–50); null for `reviews.per_page`.
     *
     * @return array<string, mixed>
     */
    public static function present( Product $product, Request $request, ?int $perPage = null ): array
    {
        $filter      = self::normalizedRating( $request->query( self::RATING_PARAMETER ) );
        $histogram   = app( ProductRatingAggregator::class )->histogram( $product );
        $total       = array_sum( $histogram );
        $eligibility = self::eligibility( $product );
        $guest       = null === auth()->user();
        $page        = filter_var( $request->query( self::PAGE_NAME ), FILTER_VALIDATE_INT );
        $page        = is_int( $page ) && $page > 0 ? $page : 1;

        $reviews = ProductReview::query()
            ->where( 'product_id', $product->id )
            ->approved()
            ->when( null !== $filter, static fn ( $query ) => $query->where( 'rating', $filter ) )
            ->orderByDesc( 'approved_at' )
            ->orderByDesc( 'id' )
            ->paginate( null === $perPage ? self::perPage() : max( 1, min( 50, $perPage ) ), [ '*' ], self::PAGE_NAME, $page );

        $histogramRows = [];

        foreach ( [ 5, 4, 3, 2, 1 ] as $stars ) {
            $count           = (int) ( $histogram[ $stars ] ?? 0 );
            $histogramRows[] = [
                'stars'   => $stars,
                'count'   => $count,
                'percent' => 0 === $total ? 0 : (int) round( $count / $total * 100 ),
            ];
        }

        return [
            'histogram'    => $histogramRows,
            'total'        => $total,
            'average'      => self::average( $histogram, $total ),
            'summary'      => RatingSummaryPresenter::present( self::average( $histogram, $total ), $total ),
            'ratingFilter' => $filter,
            'reviews'      => array_map( static fn ( ProductReview $review ): array => [
                'id'               => (int) $review->id,
                'rating'           => (int) $review->rating,
                'title'            => $review->title,
                'body'             => $review->body,
                'author'           => (string) ( $review->author_name ?? '' ),
                'verifiedPurchase' => (bool) ( $review->is_verified_purchase ?? false ),
                'date'             => ( $review->approved_at ?? $review->created_at )?->toIso8601String(),
                'dateLabel'        => null === ( $review->approved_at ?? $review->created_at ) ? null : LocalizedDate::format( $review->approved_at ?? $review->created_at ),
            ], $reviews->items() ),
            'pagination'   => [
                'currentPage' => $reviews->currentPage(),
                'lastPage'    => $reviews->lastPage(),
                'perPage'     => $reviews->perPage(),
                'total'       => $reviews->total(),
                'pageName'    => self::PAGE_NAME,
            ],
            'canReview'    => $eligibility->allowed,
            'reason'       => $eligibility->allowed ? null : self::reasonMessage( (string) $eligibility->reason ),
            'loginUrl'     => $guest ? self::loginUrl() : null,
            'guest'        => $guest,
            'honeypotName' => ReviewService::honeypotField(),
            'submitUrl'    => StorefrontRoutes::url( 'product.reviews.store', [ 'product' => $product->slug ], false ),
        ];
    }

    /**
     * Whether the shopper may review the product, and why not.
     *
     * A signed-in shopper without a customer record can review when one can
     * be created for them (a numeric id, an email no other account holds,
     * or a verified email matching an unclaimed record).
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return ReviewEligibility
     */
    public static function eligibility( Product $product ): ReviewEligibility
    {
        $user     = auth()->user();
        $customer = Customer::forUser( $user );

        if ( null !== $user && null === $customer ) {
            if ( ! self::customerLinkable( $user ) ) {
                return new ReviewEligibility( false, self::CUSTOMER_UNAVAILABLE );
            }

            return (bool) config( 'artisanpack.ecommerce.reviews.require_purchase', false )
                ? new ReviewEligibility( false, ReviewEligibility::PURCHASE_REQUIRED )
                : new ReviewEligibility( true );
        }

        return app( ReviewService::class )->eligibility( $product, $customer );
    }

    /**
     * The message for an eligibility reason.
     *
     * @since 1.0.0
     *
     * @param  string  $reason  The reason.
     *
     * @return string
     */
    public static function reasonMessage( string $reason ): string
    {
        $user       = auth()->user();
        $unverified = $user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail();

        return match ( $reason ) {
            ReviewEligibility::GUESTS_NOT_ALLOWED => __( 'Sign in to review this product.' ),
            ReviewEligibility::ALREADY_REVIEWED   => __( 'You\'ve already reviewed this product.' ),
            ReviewEligibility::PURCHASE_REQUIRED  => __( 'Only customers who bought this product can review it.' ),
            self::CUSTOMER_UNAVAILABLE            => $unverified ? __( 'Verify your email address to review this product.' ) : __( 'You can\'t review this product.' ),
            default                               => __( 'You can\'t review this product.' ),
        };
    }

    /**
     * A rating of 1–5 from the query string, or null.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The raw value.
     *
     * @return int|null
     */
    public static function normalizedRating( mixed $value ): ?int
    {
        $rating = is_int( $value ) || is_string( $value ) ? filter_var( $value, FILTER_VALIDATE_INT ) : false;

        return is_int( $rating ) && $rating >= 1 && $rating <= 5 ? $rating : null;
    }

    /**
     * Reviews per page (`reviews.per_page`, 1–50).
     *
     * @since 1.0.0
     *
     * @return int
     */
    public static function perPage(): int
    {
        return max( 1, min( 50, (int) config( 'artisanpack.ecommerce-storefront-inertia.reviews.per_page', 5 ) ) );
    }

    /**
     * The average rating to one decimal.
     *
     * @since 1.0.0
     *
     * @param  array<int, int>  $histogram  Stars => count.
     * @param  int              $total      The number of reviews.
     *
     * @return float
     */
    private static function average( array $histogram, int $total ): float
    {
        if ( 0 === $total ) {
            return 0.0;
        }

        $sum = 0;

        foreach ( $histogram as $stars => $count ) {
            $sum += $stars * $count;
        }

        return round( $sum / $total, 1 );
    }

    /**
     * Whether a customer record can be created or linked for a user.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable  $user  The user.
     *
     * @return bool
     */
    private static function customerLinkable( Authenticatable $user ): bool
    {
        if ( ! is_numeric( $user->getAuthIdentifier() ) ) {
            return false;
        }

        $email = isset( $user->email ) && is_string( $user->email ) ? $user->email : ( method_exists( $user, 'getEmailForVerification' ) ? $user->getEmailForVerification() : null );

        if ( ! is_string( $email ) || '' === trim( $email ) ) {
            return false;
        }

        $existing = Customer::query()->where( 'email', mb_strtolower( trim( $email ) ) )->first();

        if ( null === $existing ) {
            return true;
        }

        return null === $existing->user_id && $user instanceof MustVerifyEmail && $user->hasVerifiedEmail();
    }

    /**
     * The host's sign-in page (`auth.login_route`), or null.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    private static function loginUrl(): ?string
    {
        $route = (string) config( 'artisanpack.ecommerce-storefront-inertia.auth.login_route', 'login' );

        return '' !== $route && Route::has( $route ) ? route( $route ) : null;
    }
}
