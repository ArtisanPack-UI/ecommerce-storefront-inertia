<?php

/**
 * Account downloads controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account;

use ArtisanPackUI\Ecommerce\Digital\DigitalFileStreamer;
use ArtisanPackUI\Ecommerce\Exceptions\DigitalDownloadException;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\DigitalDownload;
use ArtisanPackUI\Ecommerce\Models\LicenseKey;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Services\DigitalDownloadService;
use ArtisanPackUI\Ecommerce\Services\LicenseService;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\CatalogListing;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AccountPages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductViewGuard;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The shopper's downloads and license keys (Livewire's
 * `Account\Downloads`), and the two signed routes that send the files.
 *
 * Each available file links to a temporary signed URL: `downloads.file`
 * (an attachment) or, for a streaming-only file, `downloads.stream` (for
 * the browser's player). A page left open past the link's lifetime posts
 * to `downloads.link`, which signs a fresh one and sends the browser
 * there. Expired and used-up entitlements explain why instead.
 *
 * The file routes are plain responses, never cached or indexed. Another
 * customer's entitlement is a 404; one that can't be redeemed goes back
 * to the downloads page with a toast (the stream answers with its status,
 * since a media player can't follow a redirect to a page).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class DownloadController extends Controller
{
    /**
     * Entitlements and licenses per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 20;

    /**
     * How long a download link works, in minutes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const DOWNLOAD_LINK_MINUTES = 10;

    /**
     * How long a stream link works, in minutes (long enough to listen or
     * watch through, as the player fetches byte ranges as it plays).
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const STREAM_LINK_MINUTES = 240;

    /**
     * The downloads page.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $customer  = AccountPages::customer( $request->user() );
        $empty     = [ 'items' => [], 'pagination' => null ];
        $downloads = $empty;
        $licenses  = $empty;
        $failed    = false;

        if ( null !== $customer ) {
            try {
                $files = app( DigitalDownloadService::class )->forCustomer( $customer )
                    ->with( 'orderItem.order' )
                    ->orderByDesc( 'id' )
                    ->paginate( self::PER_PAGE, [ '*' ], 'downloads', self::page( $request, 'downloads' ) )
                    ->withQueryString();

                $keys = app( LicenseService::class )->forCustomer( $customer )
                    ->orderByDesc( 'id' )
                    ->paginate( self::PER_PAGE, [ '*' ], 'licenses', self::page( $request, 'licenses' ) )
                    ->withQueryString();

                $downloads = [
                    'items'      => array_map( static fn ( DigitalDownload $download ): array => self::downloadRow( $download ), $files->items() ),
                    'pagination' => CatalogListing::pagination( $files ),
                ];
                $licenses = [
                    'items'      => array_map( static fn ( LicenseKey $license ): array => self::licenseRow( $license ), $keys->items() ),
                    'pagination' => CatalogListing::pagination( $keys ),
                ];
            } catch ( Throwable $exception ) {
                report( $exception );

                $downloads = $empty;
                $licenses  = $empty;
                $failed    = true;
            }
        }

        return AccountPages::render( $request, Pages::ACCOUNT_DOWNLOADS, [
            'downloads'  => $downloads,
            'licenses'   => $licenses,
            'failed'     => $failed,
            'catalogUrl' => AccountPages::catalogUrl(),
        ], __( 'Downloads' ) );
    }

    /**
     * Signs a fresh link for one of the shopper's available files and
     * sends the browser to it.
     *
     * @since 1.0.0
     *
     * @param  Request  $request   The request.
     * @param  int      $download  The entitlement id.
     *
     * @return Response
     */
    public function link( Request $request, int $download ): Response
    {
        $customer = AccountPages::customer( $request->user() );

        abort_if( null === $customer, 404 );

        $model = app( DigitalDownloadService::class )->forCustomer( $customer )->whereKey( $download )->first();

        abort_unless( $model instanceof DigitalDownload, 404 );

        if ( $model->isExpired() || ! $model->hasDownloadsRemaining() ) {
            Toasts::warning(
                __( 'This download isn\'t available' ),
                $model->isExpired() ? __( 'This download has expired.' ) : __( 'You\'ve used all the downloads for this file.' ),
            );

            return back();
        }

        $url = self::signedUrl( $model );

        abort_if( null === $url, 404 );

        return PrivatePages::keep( Inertia::location( $url ) );
    }

    /**
     * Sends one of the shopper's files as an attachment, spending a
     * download.
     *
     * @since 1.0.0
     *
     * @param  Request  $request   The request.
     * @param  int      $download  The entitlement id.
     *
     * @return Response
     */
    public function file( Request $request, int $download ): Response
    {
        if ( ProductViewGuard::isPrefetch( $request ) ) {
            return $this->prefetchRefused();
        }

        try {
            return $this->deliver( $request, $download, DigitalDownloadService::MODE_DOWNLOAD, true );
        } catch ( DigitalDownloadException $exception ) {
            abort_if( 404 === $exception->status && 'download-not-found' === $exception->errorCode, 404 );

            Toasts::warning( __( 'This download isn\'t available' ), $exception->getMessage() );

            return PrivatePages::keep( $this->toDownloads() );
        }
    }

    /**
     * Streams one of the shopper's files for the browser's player (byte
     * range aware); the first request of a stream spends a download.
     *
     * @since 1.0.0
     *
     * @param  Request  $request   The request.
     * @param  int      $download  The entitlement id.
     *
     * @return Response
     */
    public function stream( Request $request, int $download ): Response
    {
        if ( ProductViewGuard::isPrefetch( $request ) ) {
            return $this->prefetchRefused();
        }

        try {
            return $this->deliver( $request, $download, DigitalDownloadService::MODE_STREAM, DigitalFileStreamer::startsStream( $request ) );
        } catch ( DigitalDownloadException $exception ) {
            abort( $exception->status, $exception->getMessage() );
        }
    }

    /**
     * One entitlement as the page lists it.
     *
     * @since 1.0.0
     *
     * @param  DigitalDownload  $download  The entitlement, with its order item and order.
     *
     * @return array{id: int, product: string, file: string, version: string|null, order: string|null, remaining: int|null, expires: string|null, state: string, streaming: bool, url: string|null, linkUrl: string|null}
     */
    public static function downloadRow( DigitalDownload $download ): array
    {
        $state = match ( true ) {
            $download->isExpired()               => 'expired',
            ! $download->hasDownloadsRemaining() => 'exhausted',
            default                              => 'available',
        };

        $label   = trim( (string) $download->file?->label );
        $version = trim( (string) $download->file?->version );
        $product = self::productName( $download->orderItem );

        return [
            'id'        => (int) $download->id,
            'product'   => $product,
            'file'      => '' !== $label ? $label : $product,
            'version'   => '' !== $version ? $version : null,
            'order'     => null === $download->orderItem?->order ? null : (string) $download->orderItem->order->order_number,
            'remaining' => null === $download->downloads_remaining ? null : (int) $download->downloads_remaining,
            'expires'   => null === $download->expires_at ? null : LocalizedDate::format( $download->expires_at ),
            'state'     => $state,
            'streaming' => true === $download->file?->is_streaming_only,
            'url'       => 'available' === $state ? self::signedUrl( $download ) : null,
            'linkUrl'   => 'available' === $state ? AccountPages::url( 'downloads.link', [ 'download' => (int) $download->id ] ) : null,
        ];
    }

    /**
     * One license key as the page lists it.
     *
     * @since 1.0.0
     *
     * @param  LicenseKey  $license  The license.
     *
     * @return array{id: int, product: string, variant: string|null, key: string, activations: int, limit: int|null, expires: string|null, state: string}
     */
    public static function licenseRow( LicenseKey $license ): array
    {
        $variant = $license->orderItem?->product_snapshot['variant_name'] ?? null;

        return [
            'id'          => (int) $license->id,
            'product'     => self::productName( $license->orderItem ),
            'variant'     => is_string( $variant ) && '' !== trim( $variant ) ? trim( $variant ) : null,
            'key'         => (string) $license->key,
            'activations' => (int) $license->activations_count,
            'limit'       => null === $license->activations_limit ? null : (int) $license->activations_limit,
            'expires'     => null === $license->expires_at ? null : LocalizedDate::format( $license->expires_at ),
            'state'       => match ( true ) {
                (bool) $license->is_revoked => 'revoked',
                $license->isExpired()       => 'expired',
                default                     => 'active',
            },
        ];
    }

    /**
     * A temporary signed link to the file (the stream route for a
     * streaming-only file); null when the route isn't registered.
     *
     * @since 1.0.0
     *
     * @param  DigitalDownload  $download  The entitlement.
     *
     * @return string|null
     */
    public static function signedUrl( DigitalDownload $download ): ?string
    {
        $streaming = true === $download->file?->is_streaming_only;
        $route     = $streaming ? 'downloads.stream' : 'downloads.file';

        if ( ! StorefrontRoutes::has( $route, StorefrontRoutes::ACCOUNT ) ) {
            return null;
        }

        return URL::temporarySignedRoute(
            StorefrontRoutes::name( $route, StorefrontRoutes::ACCOUNT ),
            now()->addMinutes( $streaming ? self::STREAM_LINK_MINUTES : self::DOWNLOAD_LINK_MINUTES ),
            [ 'download' => $download->id ],
        );
    }

    /**
     * Redeems one of the signed-in shopper's entitlements and sends the
     * file, marked private.
     *
     * @since 1.0.0
     *
     * @param  Request  $request   The request.
     * @param  int      $download  The entitlement id.
     * @param  string   $mode      `DigitalDownloadService::MODE_DOWNLOAD` or `MODE_STREAM`.
     * @param  bool     $counted   Whether the request spends a download.
     *
     * @throws DigitalDownloadException When it isn't theirs or can't be redeemed.
     *
     * @return Response
     */
    protected function deliver( Request $request, int $download, string $mode, bool $counted ): Response
    {
        $customer = Customer::forUser( $request->user() );

        if ( null === $customer ) {
            throw new DigitalDownloadException( 'download-not-found', 404, __( 'That download doesn\'t exist.' ) );
        }

        $entitlement = app( DigitalDownloadService::class )->redeemOwned( $customer, $download, $mode, $request, $counted );

        return PrivatePages::keep( app( DigitalFileStreamer::class )->respond( $entitlement, $request, $mode ) );
    }

    /**
     * The answer to a browser prefetch of a file or stream link: nothing,
     * and no download spent, since the shopper may never follow it.
     *
     * @since 1.0.0
     *
     * @return Response
     */
    protected function prefetchRefused(): Response
    {
        return PrivatePages::keep( response()->noContent() );
    }

    /**
     * Back to the downloads page.
     *
     * @since 1.0.0
     *
     * @return RedirectResponse
     */
    protected function toDownloads(): RedirectResponse
    {
        return redirect()->to( StorefrontRoutes::url( 'downloads', [], true, StorefrontRoutes::ACCOUNT ) );
    }

    /**
     * A page number from the query string.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $name     The query key.
     *
     * @return int
     */
    protected static function page( Request $request, string $name ): int
    {
        $page = $request->query( $name );

        return is_numeric( $page ) ? max( 1, (int) $page ) : 1;
    }

    /**
     * The product's name when the order was placed.
     *
     * @since 1.0.0
     *
     * @param  OrderItem|null  $item  The order item.
     *
     * @return string
     */
    protected static function productName( ?OrderItem $item ): string
    {
        $name = $item?->product_snapshot['name'] ?? null;

        return is_string( $name ) && '' !== trim( $name ) ? trim( $name ) : __( 'Item' );
    }
}
