<?php

/**
 * Notification preferences form request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the notification preferences: `preferences` maps each channel
 * to categories and whether they are on. Unknown channels and categories
 * are ignored when saving; a missing one counts as off.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class UpdatePreferencesRequest extends FormRequest
{
    /**
     * Whether the shopper may send this (the route already needs a signed-in user).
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
        return [
            'preferences'   => [ 'nullable', 'array' ],
            'preferences.*' => [ 'array' ],
        ];
    }

    /**
     * Whether a category is switched on for a channel.
     *
     * @since 1.0.0
     *
     * @param  string  $channel   The channel.
     * @param  string  $category  The category.
     *
     * @return bool
     */
    public function enabled( string $channel, string $category ): bool
    {
        $preferences = $this->validated( 'preferences' );

        return is_array( $preferences ) && is_array( $preferences[ $channel ] ?? null )
            && true === filter_var( $preferences[ $channel ][ $category ] ?? false, FILTER_VALIDATE_BOOLEAN );
    }
}
