<?php

/**
 * Address book controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account;

use ArtisanPackUI\Ecommerce\Exceptions\CustomerWriteException;
use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\Services\CustomerAddressService;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\Account\MakeDefaultAddressRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\Account\SaveAddressRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AddressFormPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AddressPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AccountPages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AddressInput;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The shopper's address book (Livewire's `Account\Addresses`): list, add,
 * edit, delete, and set the default shipping and billing addresses.
 *
 * The page sends every address with its form values, so the client edits
 * in a dialog and posts back here. Writes go through the engine's
 * `CustomerAddressService` (the shopper's first address becomes the
 * default for both) under the `ecommerce.cart.mutate` limit for the
 * signed-in shopper. An address that isn't the shopper's is a 404. The
 * customer record is created on the first save, except for a user who
 * hasn't verified their email.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class AddressController extends Controller
{
    /**
     * The most addresses the page lists.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const LIMIT = 100;

    /**
     * The rate-limit policy for address writes.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const RATE_LIMIT_POLICY = 'ecommerce.cart.mutate';

    /**
     * The address book.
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
        $addresses = [];
        $failed    = false;

        if ( null !== $customer ) {
            try {
                $addresses = $customer->addresses()
                    ->orderByDesc( 'is_default_shipping' )
                    ->orderByDesc( 'is_default_billing' )
                    ->orderBy( 'id' )
                    ->limit( self::LIMIT )
                    ->get()
                    ->map( static fn ( CustomerAddress $address ): array => self::row( $address ) )
                    ->all();
            } catch ( Throwable $exception ) {
                report( $exception );

                $failed = true;
            }
        }

        $blank = self::form( AddressInput::blank() );

        return AccountPages::render( $request, Pages::ACCOUNT_ADDRESSES, [
            'addresses' => $addresses,
            'failed'    => $failed,
            'blankForm' => $blank,
            'form'      => AddressFormPresenter::present( $blank['country_code'], true, true ),
            'labelMax'  => SaveAddressRequest::LABEL_MAX,
            'storeUrl'  => AccountPages::url( 'addresses.store' ),
        ], __( 'Saved addresses' ) );
    }

    /**
     * Adds an address.
     *
     * @since 1.0.0
     *
     * @param  SaveAddressRequest  $request  The validated address.
     *
     * @return RedirectResponse
     */
    public function store( SaveAddressRequest $request ): RedirectResponse
    {
        return $this->save( $request, null );
    }

    /**
     * Changes one of the shopper's addresses.
     *
     * @since 1.0.0
     *
     * @param  SaveAddressRequest  $request  The validated address.
     * @param  int                 $address  The address id.
     *
     * @return RedirectResponse
     */
    public function update( SaveAddressRequest $request, int $address ): RedirectResponse
    {
        return $this->save( $request, $this->ownedAddress( $request, $address ) );
    }

    /**
     * Deletes one of the shopper's addresses.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  int      $address  The address id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, int $address ): RedirectResponse
    {
        $model   = $this->ownedAddress( $request, $address );
        $deleted = StorefrontRateLimits::attempt( self::RATE_LIMIT_POLICY, static function () use ( $model, $request ): bool {
            try {
                app( CustomerAddressService::class )->delete( $model, (int) $request->user()?->getAuthIdentifier() );
            } catch ( Throwable $exception ) {
                report( $exception );

                Toasts::error( __( 'We couldn\'t delete the address' ), __( 'Try again in a moment.' ) );

                return false;
            }

            return true;
        }, AccountPages::subject( $request ) );

        if ( true === $deleted ) {
            Toasts::success( __( 'Address deleted' ) );
        }

        return back();
    }

    /**
     * Makes one of the shopper's addresses the default shipping or billing
     * address.
     *
     * @since 1.0.0
     *
     * @param  MakeDefaultAddressRequest  $request  The validated request.
     * @param  int                        $address  The address id.
     *
     * @return RedirectResponse
     */
    public function makeDefault( MakeDefaultAddressRequest $request, int $address ): RedirectResponse
    {
        $model   = $this->ownedAddress( $request, $address );
        $type    = (string) $request->validated( 'type' );
        $updated = StorefrontRateLimits::attempt( self::RATE_LIMIT_POLICY, static function () use ( $model, $type, $request ): bool {
            try {
                app( CustomerAddressService::class )->update( $model, [ 'is_default_' . $type => true ], (int) $request->user()?->getAuthIdentifier() );
            } catch ( CustomerWriteException $exception ) {
                Toasts::error( __( 'We couldn\'t change your default address' ), $exception->getMessage() );

                return false;
            } catch ( Throwable $exception ) {
                report( $exception );

                Toasts::error( __( 'We couldn\'t change your default address' ), __( 'Try again in a moment.' ) );

                return false;
            }

            return true;
        }, AccountPages::subject( $request ) );

        if ( true === $updated ) {
            Toasts::success( 'shipping' === $type ? __( 'Default shipping address updated' ) : __( 'Default billing address updated' ) );
        }

        return back();
    }

    /**
     * One address as the page lists it: the formatted address, a summary
     * (street and city, which names the address in its buttons for screen
     * readers), the form values for editing and the write URLs.
     *
     * @since 1.0.0
     *
     * @param  CustomerAddress  $address  The address.
     *
     * @return array<string, mixed>
     */
    public static function row( CustomerAddress $address ): array
    {
        $label = trim( (string) $address->label );
        $id    = (int) $address->id;

        return [
            'id'              => $id,
            'label'           => '' !== $label ? $label : null,
            'address'         => AddressPresenter::present( $address->toArray() ),
            'summary'         => implode( ', ', array_filter( [ trim( (string) $address->address1 ), trim( (string) $address->city ) ], static fn ( string $part ): bool => '' !== $part ) ),
            'defaultShipping' => (bool) $address->is_default_shipping,
            'defaultBilling'  => (bool) $address->is_default_billing,
            'form'            => self::form( AddressInput::fromStored( $address->toArray() ), $label, (bool) $address->is_default_shipping, (bool) $address->is_default_billing ),
            'updateUrl'       => AccountPages::url( 'addresses.update', [ 'address' => $id ] ),
            'deleteUrl'       => AccountPages::url( 'addresses.destroy', [ 'address' => $id ] ),
            'defaultUrl'      => AccountPages::url( 'addresses.default', [ 'address' => $id ] ),
        ];
    }

    /**
     * Saves the address: creates it (and the shopper's customer record)
     * when `$address` is null, else updates it.
     *
     * @since 1.0.0
     *
     * @param  SaveAddressRequest    $request  The validated address.
     * @param  CustomerAddress|null  $address  The address to change.
     *
     * @return RedirectResponse
     */
    protected function save( SaveAddressRequest $request, ?CustomerAddress $address ): RedirectResponse
    {
        $errors = [];
        $saved  = StorefrontRateLimits::attempt( self::RATE_LIMIT_POLICY, function () use ( $request, $address, &$errors ): bool {
            $service = app( CustomerAddressService::class );
            $actor   = (int) $request->user()?->getAuthIdentifier();

            try {
                if ( null === $address ) {
                    $customer = AccountPages::customer( $request->user(), true );

                    if ( null === $customer ) {
                        Toasts::error( __( 'We couldn\'t save the address' ), __( 'Your account isn\'t ready to save addresses yet. Verify your email address and try again.' ) );

                        return false;
                    }

                    $service->create( $customer, $request->addressAttributes(), $actor );
                } else {
                    $service->update( $address, $request->addressAttributes(), $actor );
                }
            } catch ( CustomerWriteException $exception ) {
                $errors = $this->writeErrors( $exception );

                return false;
            } catch ( Throwable $exception ) {
                report( $exception );

                Toasts::error( __( 'We couldn\'t save the address' ), __( 'Try again in a moment.' ) );

                return false;
            }

            return true;
        }, AccountPages::subject( $request ) );

        if ( true !== $saved ) {
            $back = back()->withInput();

            return [] === $errors ? $back : $back->withErrors( $errors );
        }

        Toasts::success( __( 'Address saved' ) );

        return back();
    }

    /**
     * The engine's write errors: those naming a form field go against it,
     * the rest into one toast.
     *
     * @since 1.0.0
     *
     * @param  CustomerWriteException  $exception  The engine's refusal.
     *
     * @return array<string, string>
     */
    protected function writeErrors( CustomerWriteException $exception ): array
    {
        $fields  = [];
        $general = [];

        foreach ( $exception->errors as $error ) {
            $field = $error['field'] ?? null;

            if ( is_string( $field ) && ( 'label' === $field || in_array( $field, AddressFormPresenter::FIELDS, true ) ) ) {
                $fields[ $field ] = (string) $error['message'];
            } else {
                $general[] = (string) $error['message'];
            }
        }

        if ( [] !== $general ) {
            Toasts::error( __( 'We couldn\'t save the address' ), implode( ' ', $general ) );
        }

        return $fields;
    }

    /**
     * One of the signed-in shopper's addresses; 404 otherwise.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  int      $id       The address id.
     *
     * @return CustomerAddress
     */
    protected function ownedAddress( Request $request, int $id ): CustomerAddress
    {
        $address = AccountPages::customer( $request->user() )?->addresses()->whereKey( $id )->first();

        abort_if( ! $address instanceof CustomerAddress || ! Gate::forUser( $request->user() )->allows( 'update', $address ), 404 );

        return $address;
    }

    /**
     * The address form's values: the address fields, label and flags.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $address          The address fields.
     * @param  string                 $label            The label.
     * @param  bool                   $defaultShipping  Whether it's the default shipping address.
     * @param  bool                   $defaultBilling   Whether it's the default billing address.
     *
     * @return array<string, bool|string>
     */
    protected static function form( array $address, string $label = '', bool $defaultShipping = false, bool $defaultBilling = false ): array
    {
        return $address + [
            'label'               => $label,
            'is_default_shipping' => $defaultShipping,
            'is_default_billing'  => $defaultBilling,
        ];
    }
}
