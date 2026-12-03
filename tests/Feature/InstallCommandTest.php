<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Console\Commands\InstallCommand;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

beforeEach( function (): void {
    File::delete( config_path( 'artisanpack/ecommerce-storefront-inertia.php' ) );
    File::deleteDirectory( resource_path( 'views/vendor/ecommerce-storefront-inertia' ) );
} );

afterEach( function (): void {
    File::delete( config_path( 'artisanpack/ecommerce-storefront-inertia.php' ) );
    File::deleteDirectory( resource_path( 'views/vendor/ecommerce-storefront-inertia' ) );
} );

it( 'sets the storefront up for React', function (): void {
    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'npm install @artisanpack-ui/ecommerce-storefront-react @artisanpack-ui/ecommerce-storefront-core @inertiajs/react react react-dom' )
        ->expectsOutputToContain( 'resources/js/ecommerce-storefront.tsx' )
        ->expectsOutputToContain( "import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';" )
        ->expectsOutputToContain( 'createRoot(el).render(<App {...props} />);' )
        ->expectsOutputToContain( 'loadTranslations();' )
        ->expectsOutputToContain( 'isEcommerceStorefrontPage(name) ? resolveEcommerceStorefrontPage(name) : resolveAppPage(name)' )
        ->assertSuccessful();

    $config = File::get( config_path( 'artisanpack/ecommerce-storefront-inertia.php' ) );

    expect( $config )->toContain( "'stack'     => 'react'," )
        ->toContain( "'entry'     => 'resources/js/ecommerce-storefront.tsx'," )
        ->and( File::exists( resource_path( 'views/vendor/ecommerce-storefront-inertia/app.blade.php' ) ) )->toBeTrue();
} );

it( 'sets the storefront up for Vue', function (): void {
    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'Vue' ] )
        ->expectsOutputToContain( 'npm install @artisanpack-ui/ecommerce-storefront-vue @artisanpack-ui/ecommerce-storefront-core @inertiajs/vue3 vue' )
        ->expectsOutputToContain( 'npm install --save-dev @vitejs/plugin-vue' )
        ->expectsOutputToContain( 'resources/js/ecommerce-storefront.ts' )
        ->expectsOutputToContain( "import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-vue';" )
        ->assertSuccessful();

    expect( File::get( config_path( 'artisanpack/ecommerce-storefront-inertia.php' ) ) )
        ->toContain( "'stack'     => 'vue'," )
        ->toContain( "'entry'     => 'resources/js/ecommerce-storefront.ts'," );
} );

it( 'asks for the stack when none is given', function (): void {
    $this->artisan( 'ecommerce-storefront-inertia:install' )
        ->expectsChoice( 'Which front end will the storefront use?', 'vue', [ 'react', 'vue' ] )
        ->assertSuccessful();

    expect( File::get( config_path( 'artisanpack/ecommerce-storefront-inertia.php' ) ) )->toContain( "'stack'     => 'vue'," );
} );

it( 'defaults to React without a prompt when not interactive', function (): void {
    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--no-interaction' => true ] )->assertSuccessful();

    expect( File::get( config_path( 'artisanpack/ecommerce-storefront-inertia.php' ) ) )->toContain( "'stack'     => 'react'," );
} );

it( 'refuses an unknown stack', function (): void {
    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'svelte' ] )
        ->expectsOutputToContain( 'Choose a stack: react or vue.' )
        ->assertFailed();

    expect( File::exists( config_path( 'artisanpack/ecommerce-storefront-inertia.php' ) ) )->toBeFalse();
} );

it( 'never writes one stack setting without the other, and warns about each mismatch', function (): void {
    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'react' ] )->assertSuccessful();

    $path = config_path( 'artisanpack/ecommerce-storefront-inertia.php' );
    File::put( $path, str_replace( "'stack'     => 'react',", "'stack'     => 'custom',", File::get( $path ) ) );

    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'vue' ] )
        ->expectsOutputToContain( 'Set inertia.stack to vue' )
        ->expectsOutputToContain( 'Check that inertia.entry' )
        ->assertSuccessful();

    expect( File::get( $path ) )
        ->toContain( "'stack'     => 'custom'," )
        ->toContain( "'entry'     => 'resources/js/ecommerce-storefront.tsx'," );
} );

it( 'warns instead of overwriting a published config that names another stack', function (): void {
    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'vue' ] )->assertSuccessful();

    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'Set inertia.stack to react' )
        ->expectsOutputToContain( 'Check that inertia.entry' )
        ->assertSuccessful();

    expect( File::get( config_path( 'artisanpack/ecommerce-storefront-inertia.php' ) ) )->toContain( "'stack'     => 'vue'," );

    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'react', '--force' => true ] )->assertSuccessful();

    expect( File::get( config_path( 'artisanpack/ecommerce-storefront-inertia.php' ) ) )->toContain( "'stack'     => 'react'," );
} );

it( 'warns when the host has no sign-in or registration route', function (): void {
    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'No "login" route is defined (auth.login_route).' )
        ->expectsOutputToContain( 'No "register" route is defined (auth.register_route).' )
        ->assertSuccessful();
} );

it( 'confirms the sign-in and registration routes', function (): void {
    Route::get( 'login', static fn (): string => 'login' )->name( 'login' );
    Route::get( 'register', static fn (): string => 'register' )->name( 'register' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'Sign-in and registration routes found.' )
        ->assertSuccessful();
} );

it( 'warns when no payment gateway is registered', function (): void {
    $registry = Mockery::mock( PaymentGatewayRegistry::class );
    $registry->shouldReceive( 'keys' )->andReturn( [] );
    $this->app->instance( PaymentGatewayRegistry::class, $registry );

    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'No payment gateway is registered' )
        ->assertSuccessful();
} );

it( 'reports a registered gateway without its keys as not configured', function (): void {
    $registry = Mockery::mock( PaymentGatewayRegistry::class );
    $registry->shouldReceive( 'keys' )->andReturn( [ 'stripe' ] );
    $this->app->instance( PaymentGatewayRegistry::class, $registry );
    config()->set( 'artisanpack.ecommerce.gateways.stripe.secret_key', '' );

    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'A payment gateway is registered but not configured: stripe.' )
        ->assertSuccessful();
} );

it( 'reports configured gateways as ready', function (): void {
    $registry = Mockery::mock( PaymentGatewayRegistry::class );
    $registry->shouldReceive( 'keys' )->andReturn( [ 'stripe', 'paypal' ] );
    $this->app->instance( PaymentGatewayRegistry::class, $registry );
    config()->set( 'artisanpack.ecommerce.gateways.stripe.secret_key', 'sk_test_x' );
    config()->set( 'artisanpack.ecommerce.gateways.stripe.publishable_key', 'pk_test_x' );

    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'Payment gateways ready: stripe, paypal.' )
        ->assertSuccessful();
} );

it( 'prints the server-side rendering setup with --ssr', function ( string $stack, string $ssrEntry, string $serverImport, string $hydrate ): void {
    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => $stack, '--ssr' => true ] )
        ->expectsOutputToContain( 'Server-side rendering: create ' . $ssrEntry )
        ->expectsOutputToContain( $serverImport )
        ->expectsOutputToContain( 'loadPageTranslations(page);' )
        ->expectsOutputToContain( $hydrate )
        ->expectsOutputToContain( "ssr: '" . $ssrEntry . "'," )
        ->expectsOutputToContain( 'npx vite build && npx vite build --ssr' )
        ->expectsOutputToContain( 'php artisan inertia:start-ssr' )
        ->expectsOutputToContain( 'INERTIA_SSR_ENABLED=true' )
        ->doesntExpectOutputToContain( 'run this command again with --ssr' )
        ->assertSuccessful();
} )->with( [
    'react' => [ 'react', 'resources/js/ecommerce-storefront-ssr.tsx', "import createServer from '@inertiajs/react/server';", 'hydrateRoot(el, <App {...props} />);' ],
    'vue'   => [ 'vue', 'resources/js/ecommerce-storefront-ssr.ts', "import createServer from '@inertiajs/vue3/server';", 'createSSRApp({ render: () => h(App, props) }).use(plugin).mount(el);' ],
] );

it( 'loads the page\'s translations in render, with no await before the page renders', function ( string $stack ): void {
    $entry = InstallCommand::SSR_ENTRY_FILES[ $stack ];

    expect( $entry )->toMatch( '/render: \\(app\\) => \\{\\s+loadPageTranslations\\(page\\);\\s+return [\\w.]*renderToString\\(app\\);/' )
        ->and( substr_count( $entry, 'loadPageTranslations(page);' ) )->toBe( 1 );
} )->with( [ 'react', 'vue' ] );

it( 'points at --ssr without printing the SSR setup', function (): void {
    $this->artisan( 'ecommerce-storefront-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'run this command again with --ssr' )
        ->expectsOutputToContain( 'createRoot(el).render(<App {...props} />);' )
        ->doesntExpectOutputToContain( 'inertia:start-ssr' )
        ->assertSuccessful();
} );
