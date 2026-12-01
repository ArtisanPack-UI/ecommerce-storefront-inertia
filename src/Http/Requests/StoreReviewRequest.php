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

use Illuminate\Foundation\Http\FormRequest;

/**
 * A product review: a 1–5 `rating`, an optional `title` and `body`, and
 * for guests `author_name` and `author_email`. The rules and messages are
 * the Livewire reviews form's.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class StoreReviewRequest extends FormRequest
{
    /**
     * Anyone may try (eligibility is checked by the controller).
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
}
