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
 * packages, the Vite entry and the page-resolver lines to add. With
 * `--ssr` it prints the server-side rendering setup too: the SSR entry, a
 * client entry that hydrates the server's markup, the Vite `ssr` input,
 * the build and the SSR server. Then it checks the host's sign-in routes
 * and payment gateways, as ecommerce-storefront-livewire's installer does;
 * the checks only warn.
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
     * Each stack's npm packages, Vite entry, Vite plugin and SSR entry.
     *
     * @since 1.0.0
     *
     * @var array<string, array{packages: array<int, string>, entry: string, plugin: string, ssr_entry: string}>
     */
    public const STACK_SETUP = [
        'react' => [
            'packages'  => [ '@artisanpack-ui/ecommerce-storefront-react', '@artisanpack-ui/ecommerce-storefront-core', '@inertiajs/react', 'react', 'react-dom' ],
            'entry'     => 'resources/js/ecommerce-storefront.tsx',
            'plugin'    => '@vitejs/plugin-react',
            'ssr_entry' => 'resources/js/ecommerce-storefront-ssr.tsx',
        ],
        'vue'   => [
            'packages'  => [ '@artisanpack-ui/ecommerce-storefront-vue', '@artisanpack-ui/ecommerce-storefront-core', '@inertiajs/vue3', 'vue' ],
            'entry'     => 'resources/js/ecommerce-storefront.ts',
            'plugin'    => '@vitejs/plugin-vue',
            'ssr_entry' => 'resources/js/ecommerce-storefront-ssr.ts',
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
     * With `--ssr`: the client entry, which hydrates the markup the SSR
     * server rendered instead of rendering from scratch.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const HYDRATING_ENTRY_FILES = [
        'react' => <<<'TSX'
            import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
            import { loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
            import { createInertiaApp } from '@inertiajs/react';
            import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';
            import { hydrateRoot } from 'react-dom/client';

            loadTranslations();

            createInertiaApp({
                resolve: (name) => resolveEcommerceStorefrontPage(name),
                setup({ el, App, props }) {
                    hydrateRoot(el, <App {...props} />);
                },
            });
            TSX,
        'vue'   => <<<'TS'
            import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
            import { loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
            import { createInertiaApp } from '@inertiajs/vue3';
            import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-vue';
            import { createSSRApp, h } from 'vue';

            loadTranslations();

            createInertiaApp({
                resolve: (name) => resolveEcommerceStorefrontPage(name),
                setup({ el, App, props, plugin }) {
                    createSSRApp({ render: () => h(App, props) }).use(plugin).mount(el);
                },
            });
            TS,
    ];

    /**
     * With `--ssr`: the SSR entry the Inertia SSR server runs. It reads each
     * page's translations from its props (the server has no document).
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const SSR_ENTRY_FILES = [
        'react' => <<<'TSX'
            import { loadPageTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
            import { createInertiaApp } from '@inertiajs/react';
            import createServer from '@inertiajs/react/server';
            import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';
            import ReactDOMServer from 'react-dom/server';

            createServer((page) =>
                createInertiaApp({
                    page,
                    render: (app) => {
                        loadPageTranslations(page);

                        return ReactDOMServer.renderToString(app);
                    },
                    resolve: (name) => resolveEcommerceStorefrontPage(name),
                    setup: ({ App, props }) => <App {...props} />,
                }),
            );
            TSX,
        'vue'   => <<<'TS'
            import { loadPageTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
            import { createInertiaApp } from '@inertiajs/vue3';
            import createServer from '@inertiajs/vue3/server';
            import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-vue';
            import { createSSRApp, h } from 'vue';
            import { renderToString } from 'vue/server-renderer';

            createServer((page) =>
                createInertiaApp({
                    page,
                    render: (app) => {
                        loadPageTranslations(page);

                        return renderToString(app);
                    },
                    resolve: (name) => resolveEcommerceStorefrontPage(name),
                    setup({ App, props, plugin }) {
                        return createSSRApp({ render: () => h(App, props) }).use(plugin);
                    },
                }),
            );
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
        {--ssr : Also print the server-side rendering setup.}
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
        $ssr   = (bool) $this->option( 'ssr' );

        $this->newLine();
        $this->components->info( __( 'Install the front-end dependencies:' ) );
        $this->line( '    npm install ' . implode( ' ', $setup['packages'] ) );
        $this->line( '    npm install --save-dev ' . $setup['plugin'] );

        $this->newLine();
        $this->components->info( __( 'Create :file:', [ 'file' => $setup['entry'] ] ) );

        $this->printLines( $ssr ? self::HYDRATING_ENTRY_FILES[ $stack ] : self::ENTRY_FILES[ $stack ] );

        $this->newLine();
        $this->components->info( __( 'Add it to the input array of the laravel() plugin in vite.config.js:' ) );
        $this->line( "    '" . $setup['entry'] . "'," );

        if ( $ssr ) {
            $this->printSsrSetup( $stack );
        }

        $this->newLine();
        $this->components->info( __( 'Or, to boot the storefront from your own Inertia entry, set inertia.root_view to your root view and resolve the storefront pages there:' ) );

        $this->printLines( str_replace( '{stack}', $stack, self::SHARED_RESOLVER ) );

        if ( ! $ssr ) {
            $this->newLine();
            $this->components->info( __( 'To render the storefront on the server (SSR), run this command again with --ssr. Without it, pages still send their title, meta tags and structured data.' ) );
        }

        $this->newLine();
        $this->components->info( __( 'Full front-end setup: :url', [ 'url' => self::DOCS_URL ] ) );

        $this->newLine();
        $this->checkAuthRoutes();
        $this->checkPaymentGateways();

        return self::SUCCESS;
    }

    /**
     * Prints the server-side rendering setup: the SSR entry, the Vite `ssr`
     * input, the build, the SSR server and the env switch.
     *
     * @since 1.0.0
     *
     * @param  string  $stack  The stack.
     *
     * @return void
     */
    protected function printSsrSetup( string $stack ): void
    {
        $entry = self::STACK_SETUP[ $stack ]['ssr_entry'];

        $this->newLine();
        $this->components->info( __( 'Server-side rendering: create :file:', [ 'file' => $entry ] ) );
        $this->printLines( self::SSR_ENTRY_FILES[ $stack ] );

        $this->newLine();
        $this->components->info( __( 'Point the laravel() plugin\'s ssr option at it in vite.config.js (an app with its own SSR entry resolves the storefront pages there instead):' ) );
        $this->line( "    ssr: '" . $entry . "'," );

        $this->newLine();
        $this->components->info( __( 'Build both bundles and start the SSR server:' ) );
        $this->line( '    npx vite build && npx vite build --ssr' );
        $this->line( '    php artisan inertia:start-ssr' );

        $this->newLine();
        $this->components->info( __( 'Turn SSR on in .env (Inertia\'s inertia.ssr.enabled). Set inertia.ssr to false in config/artisanpack/ecommerce-storefront-inertia.php to keep the storefront client-rendered.' ) );
        $this->line( '    INERTIA_SSR_ENABLED=true' );
    }

    /**
     * Prints a block of code, indented.
     *
     * @since 1.0.0
     *
     * @param  string  $code  The code.
     *
     * @return void
     */
    protected function printLines( string $code ): void
    {
        foreach ( explode( "\n", $code ) as $line ) {
            $this->line( '    ' . $line );
        }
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
     * Both are written together, and only while both still hold the
     * package defaults, so a config the host already changed is left alone
     * (unless `--force` re-published it) and the two never end up naming
     * different stacks. Each setting that doesn't match the chosen stack
     * then gets its own warning.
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
        $entry    = self::STACK_SETUP[ $stack ]['entry'];
        $defaults = [ "'stack'     => 'react',", "'entry'     => '" . self::STACK_SETUP['react']['entry'] . "'," ];

        if ( str_contains( $contents, $defaults[0] ) && str_contains( $contents, $defaults[1] ) ) {
            $contents = str_replace( $defaults, [ "'stack'     => '" . $stack . "',", "'entry'     => '" . $entry . "'," ], $contents );

            file_put_contents( $path, $contents );
        }

        if ( 1 !== preg_match( "/'stack'\s*=>\s*'" . preg_quote( $stack, '/' ) . "'/", $contents ) ) {
            $this->components->warn( __( 'Set inertia.stack to :stack in config/artisanpack/ecommerce-storefront-inertia.php, or run again with --force.', [ 'stack' => $stack ] ) );
        }

        if ( 1 !== preg_match( "/'entry'\s*=>\s*'" . preg_quote( $entry, '/' ) . "'/", $contents ) ) {
            $this->components->warn( __( 'Check that inertia.entry in config/artisanpack/ecommerce-storefront-inertia.php points at your :stack entry (:entry by default), or run again with --force.', [ 'stack' => $stack, 'entry' => $entry ] ) );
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
