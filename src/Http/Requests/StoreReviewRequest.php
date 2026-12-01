<?php

/**
 * A product review submission.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductPagePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ReviewsPresenter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * A product review: a 1–5 `rating`, an optional `title` and `body`, and
 * for guests `author_name` and `author_email`. The rules and messages are
 * the Livewire reviews form's.
 *
 * Before the rules run, the product is resolved (a hidden or unknown slug,
 * or a page without the reviews section, is a 404) and the shopper's
 * eligibility is checked, so a shopper who can't review gets the real
 * refusal rather than field errors, as the Livewire form did.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class StoreReviewRequest extends FormRequest
{
    /**
     * The product, once resolved.
     *
     * @since 1.0.0
     *
     * @var Product|null
     */
    protected ?Product $product = null;

    /**
     * The product being reviewed.
     *
     * Aborts with a 404 for a hidden or unknown product, or one whose page
     * leaves out the reviews section.
     *
     * @since 1.0.0
     *
     * @return Product
     */
    public function product(): Product
    {
        if ( null !== $this->product ) {
            return $this->product;
        }

        $slug    = $this->route( 'product' );
        $product = is_string( $slug ) ? ProductPagePresenter::find( $slug ) : null;

        abort_if( null === $product || ! ProductPagePresenter::showsReviews( $product ), 404 );

        return $this->product = $product;
    }

    /**
     * Anyone may try (eligibility is checked before the rules).
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The validation rules.
     *
     * @since 1.0.0
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $rules = [
            'rating' => [ 'required', 'integer', 'min:1', 'max:5' ],
            'title'  => [ 'nullable', 'string', 'max:255' ],
            'body'   => [ 'nullable', 'string', 'max:10000' ],
        ];

        if ( null === $this->user() ) {
            $rules['author_name']  = [ 'required', 'string', 'max:255' ];
            $rules['author_email'] = [ 'required', 'string', 'email', 'max:255' ];
        }

        return $rules;
    }

    /**
     * The validation messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.required'       => __( 'Choose a rating.' ),
            'rating.integer'        => __( 'Choose a rating from 1 to 5 stars.' ),
            'rating.min'            => __( 'Choose a rating from 1 to 5 stars.' ),
            'rating.max'            => __( 'Choose a rating from 1 to 5 stars.' ),
            'title.max'             => __( 'Keep the title under :max characters.', [ 'max' => 255 ] ),
            'body.max'              => __( 'Keep your review under :max characters.', [ 'max' => 10000 ] ),
            'author_name.required'  => __( 'Enter your name.' ),
            'author_name.max'       => __( 'Keep your name under :max characters.', [ 'max' => 255 ] ),
            'author_email.required' => __( 'Enter your email address.' ),
            'author_email.email'    => __( 'Enter a valid email address.' ),
            'author_email.max'      => __( 'Enter a valid email address.' ),
        ];
    }

    /**
     * Resolves the product and refuses an ineligible shopper before the
     * rules run.
     *
     * @since 1.0.0
     *
     * @throws ValidationException When the shopper may not review the product.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $eligibility = ReviewsPresenter::eligibility( $this->product() );

        if ( ! $eligibility->allowed ) {
            throw ValidationException::withMessages( [ 'review' => ReviewsPresenter::reasonMessage( (string) $eligibility->reason ) ] );
        }
    }
}
