<?php

/**
 * Payment driver registry.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Registries;

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession;
use Closure;
use InvalidArgumentException;

/**
 * Maps a payment driver to the client component that renders its payment
 * UI in the checkout's payment step (spec §8.3, decision D5).
 *
 * The driver is the `driver` value of the engine's client-render contract
 * (`RendersClientPayment::clientConfig()`, through `ClientPaymentConfig`).
 * The PHP side keeps the driver names and turns the gateway's client
 * config into the props the component gets; the React and Vue storefronts
 * look the component up in the `paymentDrivers` client registry
 * (`@artisanpack-ui/ecommerce-storefront-core`) under the same name. The
 * storefront registers `redirect` and `stripe-payment-element`; a gateway
 * satellite registers its own from its service provider's `boot()`:
 *
 * ```php
 * use ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry;
 *
 * if ( class_exists( PaymentDriverRegistry::class ) ) {
 *     app( PaymentDriverRegistry::class )->register( 'paypal-buttons', 'paypal-buttons', fn ( array $config ): array => [
 *         'clientId' => $config['client_id'] ?? null,
 *     ] );
 * }
 * ```
 *
 * Without a props callable the component gets the client config as it is.
 * Hosts can also list drivers in the `payments.drivers` config
 * (`driver => component`). A gateway whose driver isn't registered is
 * hidden from the payment step with "This payment method isn't
 * available".
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class PaymentDriverRegistry
{
    /**
     * Client component keys and props callables, keyed by driver.
     *
     * @since 1.0.0
     *
     * @var array<string, array{component: string, props: (Closure(array<string, mixed>, Cart, PaymentSession): array<string, mixed>)|null}>
     */
    protected array $drivers = [];

    /**
     * Registers (or replaces) a driver.
     *
     * @since 1.0.0
     *
     * @param  string         $driver     The driver name a gateway's client config gives.
     * @param  string         $component  The client `paymentDrivers` registry key.
     * @param  callable|null  $props      Turns the client config (and the cart and session) into the component's props.
     *
     * @throws InvalidArgumentException When the driver or component is empty.
     *
     * @return void
     */
    public function register( string $driver, string $component, ?callable $props = null ): void
    {
        if ( '' === trim( $driver ) || '' === trim( $component ) ) {
            throw new InvalidArgumentException( 'A payment driver needs a driver name and a client component.' );
        }

        $this->drivers[ $driver ] = [
            'component' => trim( $component ),
            'props'     => null === $props ? null : Closure::fromCallable( $props ),
        ];
    }

    /**
     * Whether a driver is registered.
     *
     * @since 1.0.0
     *
     * @param  string  $driver  The driver.
     *
     * @return bool
     */
    public function has( string $driver ): bool
    {
        return isset( $this->drivers[ $driver ] );
    }

    /**
     * The client component key for a driver.
     *
     * @since 1.0.0
     *
     * @param  string  $driver  The driver.
     *
     * @return string|null
     */
    public function component( string $driver ): ?string
    {
        return $this->drivers[ $driver ]['component'] ?? null;
    }

    /**
     * The props a driver's component gets for a payment session.
     *
     * @since 1.0.0
     *
     * @param  string                $driver   The driver.
     * @param  array<string, mixed>  $config   The gateway's client config.
     * @param  Cart                  $cart     The cart (or the placed order's converted cart).
     * @param  PaymentSession        $session  The session being paid.
     *
     * @return array<string, mixed>
     */
    public function props( string $driver, array $config, Cart $cart, PaymentSession $session ): array
    {
        $resolver = $this->drivers[ $driver ]['props'] ?? null;

        if ( null === $resolver ) {
            return $config;
        }

        $props = $resolver( $config, $cart, $session );

        return is_array( $props ) ? $props : [];
    }

    /**
     * Every registered driver, driver => client component key.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        return array_map( static fn ( array $entry ): string => $entry['component'], $this->drivers );
    }
}
