<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\DigitalDownload;
use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Models\LicenseKey;
use ArtisanPackUI\Ecommerce\Services\DigitalDownloadService;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account\DownloadController;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    Storage::fake( 'local' );
    $this->freezeTime();
    Route::get( 'login', static fn (): string => 'login' )->middleware( 'web' )->name( 'login' );
    app( 'router' )->getRoutes()->refreshNameLookups();
} );

/**
 * An entitlement to a stored file on one of `$customer`'s orders (a
 * guest's when null).
 *
 * @param  array<string, mixed>  $download  Entitlement overrides.
 * @param  array<string, mixed>  $file      File overrides.
 */
function ownedDownload( ?Customer $customer, array $download = [], array $file = [] ): DigitalDownload
{
    $order = placedOrder( [], $customer, [ makeProduct( 1500, [ 'name' => 'Field guide' ] ) ] );
    $item  = $order->items->first();
    $model = DigitalFile::factory()->create( $file + [ 'product_id' => $item->product_id, 'label' => 'Field guide PDF', 'version' => '2.1', 'path' => 'digital/guide-' . uniqid() . '.pdf' ] );

    Storage::disk( 'local' )->put( $model->path, 'PDF bytes' );

    return DigitalDownload::factory()->create( $download + [ 'order_item_id' => $item->id, 'digital_file_id' => $model->id ] );
}

/**
 * The temporary signed link the downloads page sends for `$download`.
 *
 * @param  string  $kind  `file` or `stream`.
 */
function signedDownloadUrl( string $kind, DigitalDownload $download ): string
{
    $minutes = 'stream' === $kind ? DownloadController::STREAM_LINK_MINUTES : DownloadController::DOWNLOAD_LINK_MINUTES;

    return URL::temporarySignedRoute( 'artisanpack.ecommerce.account.downloads.' . $kind, now()->addMinutes( $minutes ), [ 'download' => $download->id ] );
}

/**
 * A license key on one of `$customer`'s orders.
 *
 * @param  array<string, mixed>  $attributes  Overrides.
 */
function ownedLicense( ?Customer $customer, array $attributes = [] ): LicenseKey
{
    $order = placedOrder( [], $customer, [ makeProduct( 4900, [ 'name' => 'Photo app' ] ) ] );

    return LicenseKey::factory()->create( $attributes + [ 'order_item_id' => $order->items->first()->id ] );
}

it( 'lists the shopper\'s entitlements with the file, version, downloads left, expiry, and a signed link', function (): void {
    [ , $customer ] = shopper();
    $download       = ownedDownload( $customer, [ 'downloads_remaining' => 3, 'expires_at' => now()->addDays( 10 ) ] );
    ownedDownload( Customer::factory()->create() );

    $this->get( route( 'artisanpack.ecommerce.account.downloads' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ): Assert => $page
            ->component( 'EcommerceStorefront/Account/Downloads' )
            ->has( 'downloads.items', 1 )
            ->where( 'downloads.items.0.id', $download->id )
            ->where( 'downloads.items.0.product', 'Field guide' )
            ->where( 'downloads.items.0.file', 'Field guide PDF' )
            ->where( 'downloads.items.0.version', '2.1' )
            ->where( 'downloads.items.0.remaining', 3 )
            ->where( 'downloads.items.0.state', 'available' )
            ->where( 'downloads.items.0.streaming', false )
            ->where( 'downloads.items.0.url', signedDownloadUrl( 'file', $download ) )
            ->where( 'downloads.items.0.linkUrl', route( 'artisanpack.ecommerce.account.downloads.link', [ 'download' => $download->id ] ) )
            ->where( 'downloads.pagination.total', 1 )
            ->where( 'shell.title', 'Downloads' )
            ->etc() );
} );

it( 'links a streaming-only file to the player route', function (): void {
    [ , $customer ] = shopper();
    $download       = ownedDownload( $customer, [], [ 'is_streaming_only' => true ] );

    expect( accountPage( 'downloads' )['downloads']['items'][0] )->toMatchArray( [ 'streaming' => true, 'url' => signedDownloadUrl( 'stream', $download ) ] );
} );

it( 'explains expired and used-up entitlements instead of linking them', function (): void {
    [ , $customer ] = shopper();
    ownedDownload( $customer, [ 'expires_at' => now()->subDay() ] );
    ownedDownload( $customer, [ 'downloads_remaining' => 0 ] );

    $items = accountPage( 'downloads' )['downloads']['items'];

    expect( array_column( $items, 'state' ) )->toBe( [ 'exhausted', 'expired' ] )
        ->and( array_column( $items, 'url' ) )->toBe( [ null, null ] )
        ->and( array_column( $items, 'linkUrl' ) )->toBe( [ null, null ] );
} );

it( 'lists license keys with their activations and state', function (): void {
    [ , $customer ] = shopper();
    $license        = ownedLicense( $customer, [ 'key' => 'ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2', 'activations_count' => 2, 'activations_limit' => 5 ] );
    ownedLicense( $customer, [ 'is_revoked' => true, 'revoked_at' => now() ] );
    ownedLicense( $customer, [ 'expires_at' => now()->subDay() ] );
    ownedLicense( Customer::factory()->create() );

    $licenses = accountPage( 'downloads' )['licenses'];

    expect( $licenses['items'] )->toHaveCount( 3 )
        ->and( array_column( $licenses['items'], 'state' ) )->toBe( [ 'expired', 'revoked', 'active' ] )
        ->and( $licenses['items'][2] )->toMatchArray( [ 'id' => $license->id, 'product' => 'Photo app', 'key' => 'ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2', 'activations' => 2, 'limit' => 5 ] );
} );

it( 'shows empty lists without a customer record', function (): void {
    $this->actingAs( makeUser() );

    expect( accountPage( 'downloads' ) )->toMatchArray( [
        'downloads' => [ 'items' => [], 'pagination' => null ],
        'licenses'  => [ 'items' => [], 'pagination' => null ],
        'failed'    => false,
    ] );
} );

it( 'still renders when the engine can\'t list the downloads', function (): void {
    shopper();

    app()->instance( DigitalDownloadService::class, new class extends DigitalDownloadService {
        public function forCustomer( Customer $customer ): Illuminate\Database\Eloquent\Builder
        {
            throw new RuntimeException( 'Database is down.' );
        }
    } );

    expect( accountPage( 'downloads' ) )->toMatchArray( [ 'failed' => true, 'downloads' => [ 'items' => [], 'pagination' => null ] ] );
} );

it( 'sends the file and spends a download through the signed route', function (): void {
    [ , $customer ] = shopper();
    $download       = ownedDownload( $customer, [ 'downloads_remaining' => 2 ] );

    $response = $this->get( signedDownloadUrl( 'file', $download ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' );

    expect( $response->streamedContent() )->toBe( 'PDF bytes' )
        ->and( $download->refresh()->downloads_remaining )->toBe( 1 );
} );

it( 'answers a browser prefetch of a file or stream link without spending a download', function ( string $header, string $value ): void {
    [ , $customer ] = shopper();
    $file           = ownedDownload( $customer, [ 'downloads_remaining' => 2 ] );
    $stream         = ownedDownload( $customer, [ 'downloads_remaining' => 2 ], [ 'is_streaming_only' => true ] );

    $this->get( signedDownloadUrl( 'file', $file ), [ $header => $value ] )
        ->assertNoContent()
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' );
    $this->get( signedDownloadUrl( 'stream', $stream ), [ $header => $value ] )->assertNoContent();

    expect( $file->refresh()->downloads_remaining )->toBe( 2 )
        ->and( $stream->refresh()->downloads_remaining )->toBe( 2 );
} )->with( [
    'Sec-Purpose' => [ 'Sec-Purpose', 'prefetch;prerender' ],
    'Purpose'     => [ 'Purpose', 'prefetch' ],
] );

it( 'refuses an unsigned or expired stream link without spending a download', function (): void {
    [ , $customer ] = shopper();
    $download       = ownedDownload( $customer, [ 'downloads_remaining' => 2 ], [ 'is_streaming_only' => true ] );

    $this->get( route( 'artisanpack.ecommerce.account.downloads.stream', [ 'download' => $download->id ] ) )->assertForbidden();

    $signed = signedDownloadUrl( 'stream', $download );
    $this->travel( DownloadController::STREAM_LINK_MINUTES + 1 )->minutes();

    $this->get( $signed )->assertForbidden();

    expect( $download->refresh()->downloads_remaining )->toBe( 2 );
} );

it( 'sends an unsigned or expired file link back to the downloads page with a toast', function (): void {
    [ , $customer ] = shopper();
    $download       = ownedDownload( $customer, [ 'downloads_remaining' => 2 ] );

    $this->get( route( 'artisanpack.ecommerce.account.downloads.file', [ 'download' => $download->id ] ) )
        ->assertRedirect( route( 'artisanpack.ecommerce.account.downloads' ) )
        ->assertHeader( 'Cache-Control', 'no-store, private' );

    expect( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'This download link has expired' );

    $signed = signedDownloadUrl( 'file', $download );
    $this->travel( DownloadController::DOWNLOAD_LINK_MINUTES + 1 )->minutes();

    $this->get( $signed )->assertRedirect( route( 'artisanpack.ecommerce.account.downloads' ) );

    expect( $download->refresh()->downloads_remaining )->toBe( 2 );
} );

it( 'signs a fresh link for a page left open past the link\'s lifetime', function (): void {
    [ , $customer ] = shopper();
    $download       = ownedDownload( $customer, [ 'downloads_remaining' => 2 ] );

    $this->travel( DownloadController::DOWNLOAD_LINK_MINUTES + 1 )->minutes();

    $url = $this->post( route( 'artisanpack.ecommerce.account.downloads.link', [ 'download' => $download->id ] ) )
        ->assertRedirect()
        ->headers->get( 'Location' );

    expect( $url )->toContain( '/downloads/' . $download->id . '?' )->toContain( 'signature=' );

    expect( $this->get( $url )->assertOk()->streamedContent() )->toBe( 'PDF bytes' );

    $this->post( route( 'artisanpack.ecommerce.account.downloads.link', [ 'download' => $download->id ] ), [], [ 'X-Inertia' => 'true' ] )
        ->assertStatus( 409 )
        ->assertHeader( 'X-Inertia-Location' );
} );

it( 'won\'t sign a link for another customer\'s download, or an unavailable one', function (): void {
    [ , $customer ] = shopper();
    $stranger       = ownedDownload( Customer::factory()->create() );
    $expired        = ownedDownload( $customer, [ 'expires_at' => now()->subDay() ] );

    $this->post( route( 'artisanpack.ecommerce.account.downloads.link', [ 'download' => $stranger->id ] ) )->assertNotFound();

    $this->from( route( 'artisanpack.ecommerce.account.downloads' ) )
        ->post( route( 'artisanpack.ecommerce.account.downloads.link', [ 'download' => $expired->id ] ) )
        ->assertRedirect( route( 'artisanpack.ecommerce.account.downloads' ) );

    expect( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'This download has expired.' );
} );

it( 'streams a file through the signed route, and won\'t send it as an attachment', function (): void {
    [ , $customer ] = shopper();
    $download       = ownedDownload( $customer, [ 'downloads_remaining' => 2 ], [ 'is_streaming_only' => true ] );

    $this->get( signedDownloadUrl( 'stream', $download ) )->assertOk();

    expect( $download->refresh()->downloads_remaining )->toBe( 1 );

    $this->get( signedDownloadUrl( 'file', $download ) )->assertRedirect( route( 'artisanpack.ecommerce.account.downloads' ) );
} );

it( 'sends an expired download back with the reason, and answers the stream with its status', function (): void {
    [ , $customer ] = shopper();
    $download       = ownedDownload( $customer, [ 'expires_at' => now()->subDay() ] );

    $this->get( signedDownloadUrl( 'file', $download ) )->assertRedirect( route( 'artisanpack.ecommerce.account.downloads' ) );

    expect( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'This download isn\'t available' );

    $this->get( signedDownloadUrl( 'stream', $download ) )->assertStatus( 410 );
} );

it( 'answers 404 for another customer\'s download, or a user without a customer record', function (): void {
    $stranger = ownedDownload( Customer::factory()->create() );

    $this->actingAs( makeUser() )->get( signedDownloadUrl( 'file', $stranger ) )->assertNotFound();

    shopper();

    $this->get( signedDownloadUrl( 'file', $stranger ) )->assertNotFound();
    $this->get( signedDownloadUrl( 'stream', $stranger ) )->assertNotFound();

    expect( $stranger->refresh()->download_count )->toBe( 0 );
} );

it( 'sends a guest to sign in from the download route', function (): void {
    $download = ownedDownload( null );

    $this->get( signedDownloadUrl( 'file', $download ) )->assertRedirect( route( 'login' ) );
} );
