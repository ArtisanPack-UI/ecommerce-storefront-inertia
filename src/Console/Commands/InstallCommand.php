<?php

/**
 * Install command.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Console\Commands;

use ArtisanPackUI\Ecommerce\Gateways\Stripe\StripeGateway;
use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

/**
 * Sets the storefront up for a React or Vue front end.
 *
 * Chooses the stack, publishes the config (with `inertia.stack` and
 * `inertia.entry` set for it) and the root view, and prints the npm
 * packages, the Vite entry and the page-resolver lines to add. Then it
 * checks the host's sign-in routes and payment gateways, as
 * ecommerce-storefront-livewire's installer does; the checks only warn.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class InstallCommand extends Command
{
    /**
     * The stacks the storefront ships pages for.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const STACKS = [ 'react', 'vue' ];

    /**
     * Each stack's npm packages, Vite entry and Vite plugin.
     *
     * @since 1.0.0
     *
     * @var array<string, array{packages: array<int, string>, entry: string, plugin: string}>
     */
    public const STACK_SETUP = [
        'react' => [
            'packages' => [ '@artisanpack-ui/ecommerce-storefront-react', '@artisanpack-ui/ecommerce-storefront-core', '@inertiajs/react', 'react', 'react-dom' ],
            'entry'    => 'resources/js/ecommerce-storefront.tsx',
            'plugin'   => '@vitejs/plugin-react',
        ],
        'vue'   => [
            'packages' => [ '@artisanpack-ui/ecommerce-storefront-vue', '@artisanpack-ui/ecommerce-storefront-core', '@inertiajs/vue3', 'vue' ],
            'entry'    => 'resources/js/ecommerce-storefront.ts',
            'plugin'   => '@vitejs/plugin-vue',
        ],
    ];

    /**
     * The Vite entry each stack's storefront boots from.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const ENTRY_FILES = [
        'react' => <<<'TSX'
            import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
            import { loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
            import { createInertiaApp } from '@inertiajs/react';
            import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';
            import { createRoot } from 'react-dom/client';

            loadTranslations();

            createInertiaApp({
                resolve: (name) => resolveEcommerceStorefrontPage(name),
                setup({ el, App, props }) {
                    createRoot(el).render(<App {...props} />);
                },
            });
            TSX,
        'vue'   => <<<'TS'
            import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
            import { loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
            import { createInertiaApp } from '@inertiajs/vue3';
            import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-vue';
            import { createApp, h } from 'vue';

            loadTranslations();

            createInertiaApp({
                resolve: (name) => resolveEcommerceStorefrontPage(name),
                setup({ el, App, props, plugin }) {
                    createApp({ render: () => h(App, props) }).use(plugin).mount(el);
                },
            });
            TS,
    ];

    /**
     * The resolver lines for an app that boots the storefront from its own entry.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SHARED_RESOLVER = <<<'TS'
        import { isEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-core';
        import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-{stack}';

        resolve: (name) => isEcommerceStorefrontPage(name) ? resolveEcommerceStorefrontPage(name) : resolveAppPage(name),
        TS;

    /**
     * The installation docs.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DOCS_URL = 'https://github.com/ArtisanPack-UI/ecommerce-storefront-inertia/blob/main/docs/installation.md';

    /**
     * The console command signature.
     *
     * @since 1.0.0
     *
     * @var string
     */
    protected $signature = 'ecommerce-storefront-inertia:install
        {--stack= : The front end the storefront pages use: react or vue.}
        {--force : Overwrite a previously published config file and root view.}';

    /**
     * The console command description.
     *
     * @since 1.0.0
     *
     * @var string
     */
    protected $description = 'Publish the Inertia ecommerce storefront config and root view, and print the front-end setup for React or Vue.';

    /**
     * Runs the command.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function handle(): int
    {
        $stack = $this->stack();

        if ( null === $stack ) {
            $this->components->error( __( 'Choose a stack: react or vue.' ) );

            return self::FAILURE;
        }

        $this->components->info( __( 'Installing the ecommerce storefront for :stack.', [ 'stack' => 'react' === $stack ? 'React' : 'Vue' ] ) );

        $force = (bool) $this->option( 'force' );

        $this->call( 'vendor:publish', [ '--tag' => 'ecommerce-storefront-inertia-config', '--force' => $force ] );
        $this->writeStack( $stack );
        $this->call( 'vendor:publish', [ '--tag' => 'ecommerce-storefront-inertia-views', '--force' => $force ] );

        $setup = self::STACK_SETUP[ $stack ];

        $this->newLine();
        $this->components->info( __( 'Install the front-end dependencies:' ) );
        $this->line( '    npm install ' . implode( ' ', $setup['packages'] ) );
        $this->line( '    npm install --save-dev ' . $setup['plugin'] );

        $this->newLine();
        $this->components->info( __( 'Create :file:', [ 'file' => $setup['entry'] ] ) );

        foreach ( explode( "\n", self::ENTRY_FILES[ $stack ] ) as $line ) {
            $this->line( '    ' . $line );
        }

        $this->newLine();
        $this->components->info( __( 'Add it to the input array of the laravel() plugin in vite.config.js:' ) );
        $this->line( "    '" . $setup['entry'] . "'," );

        $this->newLine();
        $this->components->info( __( 'Or, to boot the storefront from your own Inertia entry, set inertia.root_view to your root view and resolve the storefront pages there:' ) );

        foreach ( explode( "\n", str_replace( '{stack}', $stack, self::SHARED_RESOLVER ) ) as $line ) {
            $this->line( '    ' . $line );
        }

        $this->newLine();
        $this->components->info( __( 'Full front-end setup: :url', [ 'url' => self::DOCS_URL ] ) );

        $this->newLine();
        $this->checkAuthRoutes();
        $this->checkPaymentGateways();

        return self::SUCCESS;
    }

    /**
     * The stack from `--stack`, or asked for when the option is missing.
     *
     * @since 1.0.0
     *
     * @return string|null The stack, or null when it is not one of {@see self::STACKS}.
     */
    protected function stack(): ?string
    {
        $stack = $this->option( 'stack' );

        if ( ! is_string( $stack ) || '' === $stack ) {
            $stack = $this->input->isInteractive()
                ? $this->choice( __( 'Which front end will the storefront use?' ), self::STACKS, 0 )
                : self::STACKS[0];
        }

        $stack = strtolower( trim( (string) $stack ) );

        return in_array( $stack, self::STACKS, true ) ? $stack : null;
    }

    /**
     * Sets `inertia.stack` and `inertia.entry` in the published config.
     *
     * Only the package defaults are replaced, so a config the host already
     * changed is left alone (unless `--force` re-published it), with a
     * warning when it names another stack.
     *
     * @since 1.0.0
     *
     * @param  string  $stack  The stack.
     *
     * @return void
     */
    protected function writeStack( string $stack ): void
    {
        $path = config_path( 'artisanpack/ecommerce-storefront-inertia.php' );

        if ( ! is_file( $path ) ) {
            return;
        }

        $contents = (string) file_get_contents( $path );
        $updated  = str_replace(
            [ "'stack'     => 'react',", "'entry'     => 'resources/js/ecommerce-storefront.tsx'," ],
            [ "'stack'     => '" . $stack . "',", "'entry'     => '" . self::STACK_SETUP[ $stack ]['entry'] . "'," ],
            $contents,
        );

        if ( $updated !== $contents ) {
            file_put_contents( $path, $updated );

            return;
        }

        if ( ! str_contains( $contents, "'stack'     => '" . $stack . "'," ) ) {
            $this->components->warn( __( 'Set inertia.stack to :stack in config/artisanpack/ecommerce-storefront-inertia.php, or run again with --force.', [ 'stack' => $stack ] ) );
        }
    }

    /**
     * Warns when the host's sign-in or registration route is missing (D6).
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function checkAuthRoutes(): void
    {
        $routes = [
            'login_route'    => (string) config( 'artisanpack.ecommerce-storefront-inertia.auth.login_route', 'login' ),
            'register_route' => (string) config( 'artisanpack.ecommerce-storefront-inertia.auth.register_route', 'register' ),
        ];

        $missing = false;

        foreach ( $routes as $key => $name ) {
            if ( '' !== $name && Route::has( $name ) ) {
                continue;
            }

            $missing = true;

            $this->components->warn( __( 'No ":route" route is defined (auth.:key). The storefront links to it for signing in and registering.', [ 'route' => $name, 'key' => $key ] ) );
        }

        if ( $missing ) {
            $this->components->info( __( 'Install an auth starter kit, or set auth.login_route and auth.register_route to your own route names.' ) );

            return;
        }

        $this->components->info( __( 'Sign-in and registration routes found.' ) );
    }

    /**
     * Warns when no payment gateway is registered and configured.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function checkPaymentGateways(): void
    {
        $keys = app( PaymentGatewayRegistry::class )->keys();

        if ( [] === $keys ) {
            $this->components->warn( __( 'No payment gateway is registered, so shoppers can\'t pay at checkout. Enable Stripe (ECOMMERCE_STRIPE_ENABLED and its keys) or install a gateway package.' ) );

            return;
        }

        $configured = array_values( array_filter( $keys, fn ( string $key ): bool => $this->gatewayConfigured( $key ) ) );

        if ( [] === $configured ) {
            $this->components->warn( __( 'A payment gateway is registered but not configured: :gateways. Add its API keys before taking orders.', [ 'gateways' => implode( ', ', $keys ) ] ) );

            return;
        }

        $this->components->info( __( 'Payment gateways ready: :gateways.', [ 'gateways' => implode( ', ', $configured ) ] ) );
    }

    /**
     * Whether a registered gateway has its credentials. The built-in Stripe
     * gateway needs its secret and publishable keys; other gateways manage
     * their own settings and count as configured once registered.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The gateway key.
     *
     * @return bool
     */
    protected function gatewayConfigured( string $key ): bool
    {
        if ( StripeGateway::KEY !== $key ) {
            return true;
        }

        return '' !== trim( (string) config( 'artisanpack.ecommerce.gateways.stripe.secret_key', '' ) )
            && '' !== trim( (string) config( 'artisanpack.ecommerce.gateways.stripe.publishable_key', '' ) );
    }
}
