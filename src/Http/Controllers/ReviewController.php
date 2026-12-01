<?php

/**
 * Product review controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\ReviewNotAllowedException;
use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\Ecommerce\Services\ReviewService;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\StoreReviewRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductPagePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ReviewsPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

/**
 * Files a product review: the Inertia port of Livewire's
 * `Product\Reviews::submit()`.
 *
 * The shopper must be eligible (`ReviewsPresenter::eligibility()`); a
 * signed-in shopper without a customer record gets one, or is refused
 * rather than posting anonymously. Submissions run under the engine's
 * `ecommerce.review.submit` limiter. A filled-in honeypot files the review
 * as spam but thanks the sender as usual. Refusals land on the `review`
 * field; on success the next page gets `feedback.reviewSubmitted`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ReviewController extends Controller
{
    /**
     * The flash key telling the product page a review was filed.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SUBMITTED = 'ecommerce-storefront-inertia.review.submitted';

    /**
     * Files the review and goes back.
     *
     * @since 1.0.0
     *
     * @param  StoreReviewRequest  $request  The validated review.
     * @param  string              $product  The product's slug.
     *
     * @throws ValidationException When the review is refused.
     *
     * @return RedirectResponse
     */
    public function store( StoreReviewRequest $request, string $product ): RedirectResponse
    {
        $model = ProductPagePresenter::find( $product );

        abort_if( null === $model, 404 );

        $eligibility = ReviewsPresenter::eligibility( $model );

        if ( ! $eligibility->allowed ) {
            throw ValidationException::withMessages( [ 'review' => ReviewsPresenter::reasonMessage( (string) $eligibility->reason ) ] );
        }

        $user     = $request->user();
        $guest    = null === $user;
        $customer = $guest ? null : app( CustomerService::class )->customerForUser( $user, true );

        if ( ! $guest && null === $customer ) {
            throw ValidationException::withMessages( [ 'review' => ReviewsPresenter::reasonMessage( ReviewsPresenter::CUSTOMER_UNAVAILABLE ) ] );
        }

        $isSpam     = '' !== trim( (string) $request->input( ReviewService::honeypotField(), '' ) );
        $attributes = $this->attributes( $request->validated(), $guest );
        $refused    = null;
        $retryAfter = null;

        $review = StorefrontRateLimits::attempt( 'ecommerce.review.submit', static function () use ( $model, $attributes, $customer, $isSpam, &$refused ): ?ProductReview {
            try {
                return app( ReviewService::class )->submit( $model, $attributes, $customer, $isSpam );
            } catch ( ReviewNotAllowedException $exception ) {
                $refused = $exception->reason;

                return null;
            }
        }, retryAfter: $retryAfter );

        if ( null !== $refused ) {
            throw ValidationException::withMessages( [ 'review' => ReviewsPresenter::reasonMessage( (string) $refused ) ] );
        }

        if ( null !== $retryAfter ) {
            return back();
        }

        if ( ! $review instanceof ProductReview ) {
            throw ValidationException::withMessages( [ 'review' => __( 'Your review could not be submitted. Please try again later.' ) ] );
        }

        session()->flash( self::SUBMITTED, [ 'published' => ! $isSpam && $review->isApproved() ] );

        return back();
    }

    /**
     * The review's attributes, as plain text.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     * @param  bool                  $guest  Whether the shopper is a guest.
     *
     * @return array<string, mixed>
     */
    protected function attributes( array $input, bool $guest ): array
    {
        $title = self::plainText( $input['title'] ?? null );
        $body  = self::plainText( $input['body'] ?? null );

        $attributes = [
            'rating' => (int) $input['rating'],
            'title'  => '' === $title ? null : $title,
            'body'   => '' === $body ? null : $body,
        ];

        if ( $guest ) {
            $attributes['author_name']  = self::plainText( $input['author_name'] ?? null );
            $attributes['author_email'] = mb_strtolower( trim( (string) ( $input['author_email'] ?? '' ) ) );
        }

        return $attributes;
    }

    /**
     * Text without control characters, trimmed (a `<` and what follows stay).
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The value.
     *
     * @return string
     */
    protected static function plainText( mixed $value ): string
    {
        return trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', is_string( $value ) ? $value : '' ) );
    }
}
