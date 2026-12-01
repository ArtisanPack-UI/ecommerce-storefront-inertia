---
title: Account Menu
menu_order: 70
meta_description: Add an entry to the storefront's customer account navigation with the engine's AccountMenuRegistry, and add an account page of your own.
---

# Account Menu

Every customer account page carries a `shell` prop with the page title, who is signed in, the account navigation and the sign-out URL (`StorefrontAccountShell` in `-core`). `ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AccountShellPresenter` builds it. The navigation lists the storefront's own account pages, then the entries satellites register with the engine's `ArtisanPackUI\Ecommerce\Registries\AccountMenuRegistry`, sorted together by position.

## Core entries

| Key | Label | Icon | Position |
| --- | --- | --- | --- |
| `dashboard` | Dashboard | `layout-grid` | 10 |
| `orders.index` | Orders | `package` | 20 |
| `addresses` | Addresses | `map-pin` | 30 |
| `downloads` | Downloads | `download` | 40 |
| `profile` | Profile | `user` | 50 |
| `claim` | Claim an order | `tag` | 60 |

An entry appears only when its route is registered. "Claim an order" appears only for a shopper who may claim guest orders. The list is `AccountShellPresenter::CORE_ENTRIES`.

## Adding an entry

Register the entry with the engine's registry in your service provider's `boot()`:

```php
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Registries\AccountMenuRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

public function boot(): void
{
	app( AccountMenuRegistry::class )->register( 'loyalty', [
		'label'     => fn (): string => __( 'Points' ),
		'route'     => StorefrontRoutes::name( 'loyalty', StorefrontRoutes::ACCOUNT ),
		'icon'      => 'star',
		'position'  => 45,
		'visible'   => fn ( ?Customer $customer ): bool => null !== $customer,
		'satellite' => 'acme/ecommerce-loyalty',
	] );
}
```

| Key | Required | Meaning |
| --- | --- | --- |
| `label` | Yes | A string, or a closure so it's translated per request |
| `route` | Yes | A route name, or a URL |
| `icon` | No | An icon name. The core entries use Lucide names. |
| `position` | No | Lower comes first; default 100. Ties keep the order they were registered in. |
| `visible` | No | `true`, `false`, or a callable `( ?Customer $customer ): bool`. A callable that throws hides the entry. |
| `satellite` | No | Your satellite's package name: the entry hides while that satellite isn't active |

The engine also runs the entries through its `ap.ecommerce.accountMenu.entries` filter.

The storefront then:

- **leaves out entries with no URL,** such as a route name that isn't registered, and entries with an empty label;
- **leaves out the engine's own entries for pages the storefront already has** (`ecommerce.account.orders`, `ecommerce.account.addresses`, and the rest in `AccountShellPresenter::ENGINE_CORE_ENTRIES`);
- **keys your entry `satellite-{key}`** in the prop, so it can't collide with a core entry;
- **marks it `active`** when the current route is its route, or the current URL is its URL.

## Adding an account page

An entry usually points at an account page of your own. Give it the account's URL prefix, route name prefix and middleware, so it sits beside the core pages, requires sign-in, and gets the storefront's shared props:

```php
// routes/loyalty-account.php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Support\Facades\Route;

Route::prefix( StorefrontRoutes::pathPrefix( StorefrontRoutes::ACCOUNT ) )
	->middleware( StorefrontRoutes::middleware( StorefrontRoutes::ACCOUNT ) )
	->name( StorefrontRoutes::prefix( StorefrontRoutes::ACCOUNT ) )
	->group( static function (): void {
		Route::get( 'points', [ LoyaltyAccountController::class, 'show' ] )->name( 'loyalty' );
	} );
```

`StorefrontRoutes::middleware()` is the `account.middleware` config (`web` and `auth` by default) plus the storefront's Inertia middleware, which shares the `ecommerceStorefront` prop and uses the storefront's root view. The name prefix is `account.route_name_prefix` (`artisanpack.ecommerce.account.` by default). The entry above builds its route name with `StorefrontRoutes::name( 'loyalty', StorefrontRoutes::ACCOUNT )`, so it follows that prefix (`artisanpack.ecommerce.account.loyalty` by default).

Render the page with `ArtisanPackUI\EcommerceStorefrontInertia\Support\AccountPages::render()`. It adds the `shell` prop, marks the page private (never indexed or cached, history encrypted) and sets its title:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AccountPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LoyaltyAccountController
{
	public function show( Request $request ): Response
	{
		$customer = AccountPages::customer( $request->user() );

		return AccountPages::render( $request, 'Loyalty/Account/Points', [
			'points' => null === $customer ? 0 : app( PointsLedger::class )->balance( $customer ),
		], __( 'Points' ) );
	}
}
```

`AccountPages::customer()` returns the signed-in shopper's customer record, or `null`. Pass `true` as the second argument to create one when there is none. When the user model implements `MustVerifyEmail`, nothing is created until the user has verified their email. For other user models, the engine creates a new record only when no customer has the user's email yet, and never hands them an existing one.

Your page component is your own, so resolve it in your Inertia entry beside the storefront's pages. See [Your own Inertia entry](../installation/own-inertia-entry.md). Draw it inside the storefront's account frame with the `shell` prop (`AccountShellProps` in `-core`) so it matches the core account pages.

## Related

- [Customer account](../usage/customer-account.md): what the shopper sees in their account.
- [Shared props](../frontend/shared-props.md)
- [PHP API reference](../reference/php-api.md)
