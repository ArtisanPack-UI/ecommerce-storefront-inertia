<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerNotificationPreference;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\Ecommerce\Services\NotificationPreferenceService;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Saves the profile form.
 *
 * @param  array<string, mixed>  $profile  The fields.
 */
function saveProfile( array $profile ): Illuminate\Testing\TestResponse
{
    return test()->patch( route( 'artisanpack.ecommerce.account.profile.update' ), $profile + [ 'first_name' => '', 'last_name' => '', 'phone' => '', 'accepts_marketing' => false ] );
}

/**
 * Saves the preferences form.
 *
 * @param  array<string, array<string, bool>>  $preferences  Channel => category => on.
 */
function savePreferences( array $preferences ): Illuminate\Testing\TestResponse
{
    return test()->patch( route( 'artisanpack.ecommerce.account.profile.preferences' ), [ 'preferences' => $preferences ] );
}

it( 'loads the shopper\'s details and notification preferences', function (): void {
    [ , $customer ] = shopper( [ 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'phone' => '555 0100', 'accepts_marketing' => true ] );

    CustomerNotificationPreference::query()->create( [ 'customer_id' => $customer->id, 'channel' => 'mail', 'category' => 'review-requests', 'is_enabled' => false ] );

    $this->get( route( 'artisanpack.ecommerce.account.profile' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ): Assert => $page
            ->component( 'EcommerceStorefront/Account/Profile' )
            ->where( 'profile', [ 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'phone' => '555 0100', 'accepts_marketing' => true ] )
            ->where( 'preferences.mail.review-requests', false )
            ->where( 'preferences.mail.shipping-updates', true )
            ->where( 'preferences.mail.marketing', true )
            ->missing( 'preferences.mail.transactional' )
            ->where( 'categories.transactional.locked', true )
            ->where( 'categories.transactional.label', 'Orders and account' )
            ->where( 'channels.mail', 'Email' )
            ->where( 'email', $customer->email )
            ->where( 'consented', true )
            ->where( 'updateUrl', route( 'artisanpack.ecommerce.account.profile.update' ) )
            ->where( 'shell.title', 'Profile' )
            ->etc() );
} );

it( 'saves the name and phone, and records marketing consent', function (): void {
    [ , $customer ] = shopper( [ 'accepts_marketing' => false ] );

    saveProfile( [ 'first_name' => '  Grace ', 'last_name' => 'Hopper', 'phone' => '+1 (555) 010-0200', 'accepts_marketing' => true ] )->assertSessionHasNoErrors();

    expect( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'Profile saved' );

    $customer->refresh();

    expect( $customer->first_name )->toBe( 'Grace' )
        ->and( $customer->last_name )->toBe( 'Hopper' )
        ->and( $customer->phone )->toBe( '+1 (555) 010-0200' )
        ->and( $customer->accepts_marketing )->toBeTrue()
        ->and( $customer->accepts_marketing_at )->not->toBeNull()
        ->and( accountPage( 'profile' )['preferences']['mail']['marketing'] )->toBeTrue();
} );

it( 'validates the profile', function (): void {
    [ , $customer ] = shopper( [ 'first_name' => 'Ada' ] );

    saveProfile( [ 'first_name' => str_repeat( 'a', 256 ), 'phone' => 'call me maybe' ] )
        ->assertSessionHasErrors( [ 'first_name' => 'Keep this under 255 characters.', 'phone' => 'Use only numbers, spaces, and + ( ) - .' ] );

    expect( $customer->refresh()->first_name )->toBe( 'Ada' );
} );

it( 'refuses a partial save rather than clearing the fields it left out', function (): void {
    [ , $customer ] = shopper( [ 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'accepts_marketing' => true ] );

    $this->patch( route( 'artisanpack.ecommerce.account.profile.update' ), [ 'phone' => '555 0100' ] )
        ->assertSessionHasErrors( [ 'first_name', 'last_name', 'accepts_marketing' ] );

    expect( $customer->refresh() )
        ->first_name->toBe( 'Ada' )
        ->last_name->toBe( 'Lovelace' )
        ->accepts_marketing->toBeTrue();
} );

it( 'creates the customer record on the first save', function (): void {
    $user = makeUser();
    $this->actingAs( $user );

    saveProfile( [ 'first_name' => 'Grace' ] )->assertSessionHasNoErrors();

    expect( Customer::forUser( $user )?->first_name )->toBe( 'Grace' );
} );

it( 'turns off a notification category on a channel, ignoring unknown ones', function (): void {
    [ , $customer ] = shopper();

    savePreferences( [ 'mail' => [ 'shipping-updates' => false, 'review-requests' => true, 'marketing' => false, 'abandoned-cart' => true, 'back-in-stock' => true ], 'sms' => [ 'marketing' => true ] ] );

    $service = app( NotificationPreferenceService::class );

    expect( $service->allows( $customer, 'mail', 'shipping-updates' ) )->toBeFalse()
        ->and( $service->allows( $customer, 'mail', 'review-requests' ) )->toBeTrue()
        ->and( $customer->notificationPreferences()->where( 'channel', 'sms' )->exists() )->toBeFalse()
        ->and( $customer->notificationPreferences()->where( 'category', CustomerNotificationPreference::CATEGORY_TRANSACTIONAL )->exists() )->toBeFalse()
        ->and( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'Notification preferences saved' );
} );

it( 'offers every configured channel', function (): void {
    config()->set( 'artisanpack.ecommerce.notifications.preference_channels', [ 'mail', 'sms' ] );

    [ , $customer ] = shopper();

    expect( accountPage( 'profile' )['channels'] )->toBe( [ 'mail' => 'Email', 'sms' => 'Text message' ] );

    savePreferences( [ 'mail' => [ 'shipping-updates' => true ], 'sms' => [ 'shipping-updates' => false ] ] );

    expect( app( NotificationPreferenceService::class )->allows( $customer, 'sms', 'shipping-updates' ) )->toBeFalse()
        ->and( app( NotificationPreferenceService::class )->allows( $customer, 'mail', 'shipping-updates' ) )->toBeTrue();
} );

it( 'reports an engine failure saving the profile', function (): void {
    [ , $customer ] = shopper( [ 'first_name' => 'Ada' ] );

    app()->instance( CustomerService::class, Mockery::mock( CustomerService::class, function ( $mock ) use ( $customer ): void {
        $mock->shouldReceive( 'customerForUser' )->andReturn( $customer );
        $mock->shouldReceive( 'updateProfile' )->andThrow( new RuntimeException( 'Database is down.' ) );
    } ) );

    saveProfile( [ 'first_name' => 'Grace' ] )->assertSessionHasInput( 'first_name', 'Grace' );

    expect( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'save your profile' )
        ->and( $customer->refresh()->first_name )->toBe( 'Ada' );
} );

it( 'reports an engine failure saving the preferences', function (): void {
    shopper();

    app()->instance( NotificationPreferenceService::class, new class extends NotificationPreferenceService {
        public function update( Customer $customer, array $preferences ): array
        {
            throw new RuntimeException( 'Database is down.' );
        }
    } );

    savePreferences( [ 'mail' => [ 'marketing' => true ] ] );

    expect( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'save your notification preferences' );
} );

it( 'links email and password changes to the host\'s screens', function (): void {
    Route::get( 'settings/profile', static fn (): string => 'profile' )->middleware( 'web' )->name( 'settings.profile' );
    Route::get( 'settings/password', static fn (): string => 'password' )->middleware( 'web' )->name( 'settings.password' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    shopper();

    expect( accountPage( 'profile' ) )->toMatchArray( [ 'profileUrl' => route( 'settings.profile' ), 'passwordUrl' => route( 'settings.password' ) ] );
} );

it( 'won\'t turn marketing on without the shopper\'s consent', function (): void {
    [ , $customer ] = shopper( [ 'accepts_marketing' => false ] );

    expect( accountPage( 'profile' )['consented'] )->toBeFalse();

    savePreferences( [ 'mail' => [ 'marketing' => true ] ] );

    expect( app( NotificationPreferenceService::class )->allows( $customer->refresh(), 'mail', 'marketing' ) )->toBeFalse()
        ->and( accountPage( 'profile' )['preferences']['mail']['marketing'] )->toBeFalse();
} );

it( 'switches marketing off on every channel when consent is withdrawn', function (): void {
    config()->set( 'artisanpack.ecommerce.notifications.preference_channels', [ 'mail', 'sms' ] );

    [ , $customer ] = shopper( [ 'accepts_marketing' => true, 'accepts_marketing_at' => now()->subMonth() ] );

    foreach ( [ 'mail', 'sms' ] as $channel ) {
        CustomerNotificationPreference::query()->create( [ 'customer_id' => $customer->id, 'channel' => $channel, 'category' => 'marketing', 'is_enabled' => true ] );
    }

    saveProfile( [ 'accepts_marketing' => false ] );

    $service = app( NotificationPreferenceService::class );

    expect( $customer->refresh()->accepts_marketing )->toBeFalse()
        ->and( $customer->accepts_marketing_at )->toBeNull()
        ->and( $service->allows( $customer, 'mail', 'marketing' ) )->toBeFalse()
        ->and( $service->allows( $customer, 'sms', 'marketing' ) )->toBeFalse();
} );

it( 'warns the shopper when marketing couldn\'t be switched off after withdrawing consent', function (): void {
    [ , $customer ] = shopper( [ 'accepts_marketing' => true, 'accepts_marketing_at' => now()->subMonth() ] );

    app()->instance( NotificationPreferenceService::class, new class extends NotificationPreferenceService {
        public function update( Customer $customer, array $preferences ): array
        {
            throw new RuntimeException( 'Database is down.' );
        }
    } );

    saveProfile( [ 'accepts_marketing' => false ] );

    $toasts = json_encode( session( Toasts::SESSION_KEY ) );

    expect( $toasts )->toContain( 'news and offers may still be on' )
        ->and( $toasts )->not->toContain( '"Profile saved"' )
        ->and( $customer->refresh()->accepts_marketing )->toBeFalse();
} );

it( 'won\'t make a customer record for a user who hasn\'t verified their email', function (): void {
    $user = Tests\Fixtures\VerifiedUser::query()->findOrFail( makeUser( [ 'email' => 'squat@example.com' ] )->id );
    $this->actingAs( $user );

    saveProfile( [ 'first_name' => 'Mallory' ] );
    savePreferences( [ 'mail' => [ 'marketing' => true ] ] );

    expect( Customer::query()->count() )->toBe( 0 )
        ->and( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'Verify your email address' );
} );

it( 'still saves for an unverified user who already has a customer record', function (): void {
    $user     = Tests\Fixtures\VerifiedUser::query()->findOrFail( makeUser()->id );
    $customer = Customer::factory()->create( [ 'user_id' => $user->id, 'email' => $user->email ] );
    $this->actingAs( $user );

    saveProfile( [ 'first_name' => 'Grace' ] )->assertSessionHasNoErrors();

    expect( $customer->refresh()->first_name )->toBe( 'Grace' );
} );

it( 'rate limits saving the profile and preferences with the shopper write policy', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_ip', 1 );

    [ , $customer ] = shopper( [ 'first_name' => 'Ada' ] );

    saveProfile( [ 'first_name' => 'Grace' ] );
    session()->forget( Toasts::SESSION_KEY );
    saveProfile( [ 'first_name' => 'Hedy' ] );

    expect( $customer->refresh()->first_name )->toBe( 'Grace' )
        ->and( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'Slow down' );

    session()->forget( Toasts::SESSION_KEY );
    savePreferences( [ 'mail' => [ 'review-requests' => false ] ] );

    expect( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'Slow down' )
        ->and( CustomerNotificationPreference::query()->where( 'customer_id', $customer->id )->where( 'category', 'review-requests' )->where( 'is_enabled', false )->exists() )->toBeFalse();
} );
