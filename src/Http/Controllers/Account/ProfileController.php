<?php

/**
 * Account profile controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerNotificationPreference;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\Ecommerce\Services\NotificationPreferenceService;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\Account\UpdatePreferencesRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\Account\UpdateProfileRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AccountPages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The shopper's profile and notification preferences (Livewire's
 * `Account\Profile`).
 *
 * The profile is the engine customer's name, phone and marketing consent
 * (email and password stay on the host's screens, linked from here).
 * Withdrawing consent also switches marketing off on every channel.
 * Preferences are a switch per channel and category; order and account
 * messages are always sent, and marketing can't be switched on without
 * consent. Both saves run under the `ecommerce.cart.mutate` limit for the
 * signed-in shopper and create the customer record when there is none —
 * except for a user who hasn't verified their email.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ProfileController extends Controller
{
    /**
     * The rate-limit policy for profile writes.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const RATE_LIMIT_POLICY = 'ecommerce.cart.mutate';

    /**
     * The profile page.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function show( Request $request ): Response
    {
        $user     = $request->user();
        $customer = AccountPages::customer( $user );
        $profile  = [
            'first_name'        => (string) ( $customer?->first_name ?? '' ),
            'last_name'         => (string) ( $customer?->last_name ?? '' ),
            'phone'             => (string) ( $customer?->phone ?? '' ),
            'accepts_marketing' => (bool) $customer?->accepts_marketing,
        ];

        return AccountPages::render( $request, Pages::ACCOUNT_PROFILE, [
            'profile'        => $profile,
            'preferences'    => self::preferenceStates( $customer ),
            'email'          => is_string( $user->email ?? null ) ? $user->email : null,
            'consented'      => $profile['accepts_marketing'],
            'channels'       => self::channelLabels(),
            'categories'     => self::categoryLabels(),
            'profileUrl'     => AccountPages::hostRoute( 'profile_route' ),
            'passwordUrl'    => AccountPages::hostRoute( 'password_route' ),
            'updateUrl'      => AccountPages::url( 'profile.update' ),
            'preferencesUrl' => AccountPages::url( 'profile.preferences' ),
        ], __( 'Profile' ) );
    }

    /**
     * Saves the profile.
     *
     * @since 1.0.0
     *
     * @param  UpdateProfileRequest  $request  The validated profile.
     *
     * @return RedirectResponse
     */
    public function update( UpdateProfileRequest $request ): RedirectResponse
    {
        $customer = $this->customer( $request );

        if ( null === $customer ) {
            return back()->withInput();
        }

        $profile = $request->profile();
        $updated = StorefrontRateLimits::attempt( self::RATE_LIMIT_POLICY, static function () use ( $customer, $profile ): ?Customer {
            try {
                return app( CustomerService::class )->updateProfile( $customer, $profile );
            } catch ( Throwable $exception ) {
                report( $exception );

                Toasts::error( __( 'We couldn\'t save your profile' ), __( 'Try again in a moment.' ) );

                return null;
            }
        }, AccountPages::subject( $request ) );

        if ( ! $updated instanceof Customer ) {
            return back()->withInput();
        }

        if ( ! (bool) $updated->accepts_marketing ) {
            try {
                $service = app( NotificationPreferenceService::class );
                $service->update( $updated, array_map(
                    static fn ( string $channel ): array => [ 'channel' => $channel, 'category' => 'marketing', 'is_enabled' => false ],
                    array_map( 'strval', $service->channels() ),
                ) );
            } catch ( Throwable $exception ) {
                report( $exception );

                Toasts::warning( __( 'Profile saved, but news and offers may still be on' ), __( 'We couldn\'t switch them off on every channel. Save your details again to retry.' ) );

                return back();
            }
        }

        Toasts::success( __( 'Profile saved' ) );

        return back();
    }

    /**
     * Saves the notification preferences. Marketing stays off without
     * consent; order and account messages can't be changed.
     *
     * @since 1.0.0
     *
     * @param  UpdatePreferencesRequest  $request  The validated preferences.
     *
     * @return RedirectResponse
     */
    public function preferences( UpdatePreferencesRequest $request ): RedirectResponse
    {
        $customer = $this->customer( $request );

        if ( null === $customer ) {
            return back();
        }

        $service = app( NotificationPreferenceService::class );
        $changes = [];

        foreach ( $service->channels() as $channel ) {
            foreach ( self::categories() as $category ) {
                $enabled   = $request->enabled( (string) $channel, $category );
                $changes[] = [
                    'channel'    => (string) $channel,
                    'category'   => $category,
                    'is_enabled' => 'marketing' === $category ? $enabled && (bool) $customer->accepts_marketing : $enabled,
                ];
            }
        }

        $saved = StorefrontRateLimits::attempt( self::RATE_LIMIT_POLICY, static function () use ( $service, $customer, $changes ): bool {
            try {
                $service->update( $customer, $changes );
            } catch ( Throwable $exception ) {
                report( $exception );

                Toasts::error( __( 'We couldn\'t save your notification preferences' ), __( 'Try again in a moment.' ) );

                return false;
            }

            return true;
        }, AccountPages::subject( $request ) );

        if ( true === $saved ) {
            Toasts::success( __( 'Notification preferences saved' ) );
        }

        return back();
    }

    /**
     * The preferences each channel offers: category => on. Marketing is
     * on only with consent; a category with no saved row is on.
     *
     * @since 1.0.0
     *
     * @param  Customer|null  $customer  The shopper's customer record.
     *
     * @return array<string, array<string, bool>>
     */
    public static function preferenceStates( ?Customer $customer ): array
    {
        $service     = app( NotificationPreferenceService::class );
        $consented   = (bool) $customer?->accepts_marketing;
        $preferences = [];

        foreach ( $service->channels() as $channel ) {
            foreach ( self::categories() as $category ) {
                $preferences[ (string) $channel ][ $category ] = 'marketing' === $category ? $consented : true;
            }
        }

        if ( null === $customer ) {
            return $preferences;
        }

        try {
            foreach ( $service->all( $customer ) as $row ) {
                if ( isset( $preferences[ $row['channel'] ] ) && array_key_exists( $row['category'], $preferences[ $row['channel'] ] ) ) {
                    $preferences[ $row['channel'] ][ $row['category'] ] = (bool) $row['is_enabled'] && ( 'marketing' !== $row['category'] || $consented );
                }
            }
        } catch ( Throwable $exception ) {
            report( $exception );
        }

        return $preferences;
    }

    /**
     * The categories a shopper can switch (all but transactional).
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    public static function categories(): array
    {
        return array_values( array_filter(
            CustomerNotificationPreference::CATEGORIES,
            static fn ( string $category ): bool => CustomerNotificationPreference::CATEGORY_TRANSACTIONAL !== $category,
        ) );
    }

    /**
     * Each channel's label.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function channelLabels(): array
    {
        $labels = [];

        foreach ( app( NotificationPreferenceService::class )->channels() as $channel ) {
            $labels[ (string) $channel ] = match ( (string) $channel ) {
                'mail'     => __( 'Email' ),
                'sms'      => __( 'Text message' ),
                'database' => __( 'In your account' ),
                default    => Str::headline( (string) $channel ),
            };
        }

        return $labels;
    }

    /**
     * Each category's label and description; `locked` ones (order and
     * account messages) are always on.
     *
     * @since 1.0.0
     *
     * @return array<string, array{label: string, description: string|null, locked: bool}>
     */
    public static function categoryLabels(): array
    {
        $labels = [];

        foreach ( CustomerNotificationPreference::CATEGORIES as $category ) {
            $labels[ $category ] = match ( $category ) {
                CustomerNotificationPreference::CATEGORY_TRANSACTIONAL => [ 'label' => __( 'Orders and account' ), 'description' => __( 'Receipts, payment problems, and account security. Always sent.' ), 'locked' => true ],
                'shipping-updates'                                     => [ 'label' => __( 'Shipping updates' ), 'description' => __( 'When your order ships and is delivered.' ), 'locked' => false ],
                'review-requests'                                      => [ 'label' => __( 'Review requests' ), 'description' => __( 'Asking what you thought of things you bought.' ), 'locked' => false ],
                'marketing'                                            => [ 'label' => __( 'News and offers' ), 'description' => __( 'Sales, new products, and other promotions.' ), 'locked' => false ],
                'abandoned-cart'                                       => [ 'label' => __( 'Cart reminders' ), 'description' => __( 'When you leave items in your cart.' ), 'locked' => false ],
                'back-in-stock'                                        => [ 'label' => __( 'Back in stock' ), 'description' => __( 'When something you asked about is available again.' ), 'locked' => false ],
                default                                                => [ 'label' => Str::headline( $category ), 'description' => null, 'locked' => false ],
            };
        }

        return $labels;
    }

    /**
     * The shopper's customer record, created when there is none (never
     * for an unverified email); a toast says why when there is none.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Customer|null
     */
    protected function customer( Request $request ): ?Customer
    {
        $customer = AccountPages::customer( $request->user(), true );

        if ( null === $customer ) {
            Toasts::error( __( 'We couldn\'t save your changes' ), __( 'Your account isn\'t ready yet. Verify your email address and try again.' ) );
        }

        return $customer;
    }
}
