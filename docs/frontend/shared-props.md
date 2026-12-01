---
title: Shared Props
menu_order: 30
meta_description: Every key of the ecommerceStorefront prop shared with each storefront page, the optional cart drawer and template props, and how to add your own keys.
---

# Shared Props

Every storefront page receives three shared props beside its own props and Inertia's `errors`:

| Prop | Type | What it is |
|---|---|---|
| `ecommerceStorefront` | `EcommerceStorefrontSharedProps` | What the layout draws on every page: the locale, the route naming, queued toasts, the page's search-engine tags, the store, the header and footer, search, the cart count, the cart merge prompt and the currency switcher. |
| `ecommerceStorefrontCart` | `StorefrontCartDrawer` | The cart drawer's contents. Optional: only sent when asked for, or when the drawer is about to open. See [`ecommerceStorefrontCart`](#ecommercestorefrontcart). |
| `ecommerceStorefrontTemplate` | `StorefrontTemplate \| null` | The visual-editor template the page renders through, or `null`. See [`ecommerceStorefrontTemplate`](#ecommercestorefronttemplate). |

`HandleStorefrontInertiaRequests` shares them. `ArtisanPackUI\EcommerceStorefrontInertia\Support\SharedProps::resolve()` builds `ecommerceStorefront`, with the layout keys from `Inertia\Presenters\LayoutPresenter`. The types come from `@artisanpack-ui/ecommerce-storefront-core`.

## Typing a page's props

`StorefrontPageProps<TProps>` adds `ecommerceStorefront` and `errors` to a page's own props:

```ts
import type { StorefrontPageProps } from '@artisanpack-ui/ecommerce-storefront-core';

type Props = StorefrontPageProps<{ heading: string }>;

function storeName(props: Props): string {
  return props.ecommerceStorefront.store.name;
}
```

Each page also has a ready-made type, such as `ProductShowPageProps` or `CartIndexPageProps`. See [Pages](pages.md#every-page).

## The ecommerceStorefront keys

| Key | Type | What it is |
|---|---|---|
| `locale` | `string` | The app locale, such as `pt_BR`. |
| `direction` | `'ltr' \| 'rtl'` | The locale's text direction, from `storefront.rtl_locales`. |
| `routes.storefront` | `StorefrontRouteGroup` | The storefront group's `namePrefix` (`storefront.route_name_prefix`, always ending in a dot) and `base`, the catalog's absolute URL, or `null` when the catalog route isn't registered. |
| `routes.account` | `StorefrontRouteGroup` | The account group's `namePrefix` and `base`, the account dashboard's URL, or `null` when the account routes aren't registered. |
| `toasts` | `StorefrontToast[]` | Toasts queued by the previous request, each shown once. See [Toasts](toasts.md). |
| `seo` | `StorefrontSeo` | The page's search-engine tags, for the layout's `<Head>`. See [Root View](root-view.md#search-engine-tags). |
| `translations` | `Record<string, string>` (optional) | The locale's translations, only on a full page load the SSR server may render. See [Server-Side Rendering](../installation/server-side-rendering.md). |
| `store` | object | The store's `name` (`app.name`), `mark` (its two-letter initials), `url` (the catalog, or the site root without it) and `tagline` (`storefront.tagline`, or `null`). |
| `navigation` | `StorefrontNavLink[]` | The header's store navigation: "Shop all" and the first `storefront.nav_categories` top-level categories. Each has a `label`, a `url` and `current`. |
| `footer` | `StorefrontFooterColumn[]` | The footer's link columns (`shop`, `help`, `account`, or ones a filter added), each with a `key`, a `title` and its `links`. |
| `headerActions` | `StorefrontHeaderAction[]` | The header's action slots, in order, each a `key` and the `component` key the layout renders from the `headerActions` client registry. `currency`, `account` and `cart` by default. |
| `account` | object or `null` | The header's account link: `url`, `label` ("Account" when signed in, else "Sign in") and `signedIn`. `null` when neither the account dashboard nor the sign-in route exists. |
| `auth` | object | The host's auth routes from `auth.*`: `login`, `register`, `logout`, `profile` and `password`, each a URL or `null` when the route isn't registered. |
| `search` | object | The search page's `url` (or `null`) and `shortcut`, whether "/" focuses the header search (`search.keyboard_shortcut`). |
| `cart` | object | The cart page's `url` (or `null`), the `count` of units in the cart, and `open`: `true` right after an add to cart when `cart.after_add` is `drawer`, so the layout opens the drawer. |
| `cartMerge` | `StorefrontCartMerge \| null` | The cart merge prompt, while a signed-in shopper's guest cart and account cart wait to be combined because they are in different currencies. `null` otherwise. |
| `currency` | `StorefrontCurrencySwitcher` | The currency switcher: the `current` currency, `show` (only when the store sells in more than one), its `items` and the `url` it posts to. |

Any key the `ap.ecommerceStorefrontInertia.sharedProps` filter adds is typed as `unknown`.

The header links, footer columns and header actions have their own filters (`ap.ecommerceStorefrontInertia.layout.navigation`, `.layout.footerLinks` and `.header.actions`). See [Extending](../extending.md) and [Hooks](../reference/hooks.md).

### ecommerceStorefrontCart

The cart drawer lives in the layout and opens from any page, but its lines are listed only once it opens. So the prop is optional: a page loads without it, and the drawer asks for it with a partial reload that also refreshes the header count:

```ts
import { router } from '@inertiajs/react';

router.reload({ only: ['ecommerceStorefront', 'ecommerceStorefrontCart'] });
```

Use `@inertiajs/vue3` for Vue. Changes made in the drawer (a quantity, removing a line, "Undo") post with the same `only` list, so the redirect back brings the drawer up to date. Right after an add to cart that opens the drawer, the prop comes with the page.

`StorefrontCartDrawer` is the cart summary (`lines`, `count`, `totals`, `coupon`, `requiresShipping`, `checkoutBlocked`) plus:

| Key | Type | What it is |
|---|---|---|
| `freeShipping` | `StorefrontFreeShipping \| null` | The free-shipping meter: `unlocked`, the `remaining` amount as text, and `percent` (0–100). `null` for an empty cart, or when there is no threshold and no promotion has made shipping free. See `cart.free_shipping_threshold` in [Configuration](../reference/configuration.md). |
| `urls` | object | The `cart`, `checkout` and `catalog` URLs for the drawer's footer, each `null` when the route isn't registered. |
| `feedback` | `StorefrontCartFeedback` | What the change that led here did: the live-region `announcement`, the `removedLine` (its name and whether "Undo" can bring it back), and the `restoredLineId` that "Undo" brought back, for focus. |

The cart page's own props are in [Cart](../usage/cart.md).

### ecommerceStorefrontTemplate

With `artisanpack-ui/visual-editor` and `artisanpack-ui/cms-framework` installed and `visual_editor.templates` on, a page that renders through a saved template gets `{ slug, theme, blocks, blockProps }`: the template's block tree, and each commerce block's props keyed by its `clientId`. Every other page gets `null`, and renders as usual. See [Templates](../visual-editor/templates.md).

## When it is built

`ecommerceStorefront` and `ecommerceStorefrontTemplate` are shared as closures, so they are built only when Inertia includes them in a response: on every full page load and every ordinary visit, but not on a partial reload whose `only` list leaves them out. Because building `ecommerceStorefront` pulls the queued toasts, a partial reload that skips it also leaves the toasts in the session until the flash expires. See [Toasts](toasts.md#partial-reloads).

## Adding your own keys

Add keys on the server with the `ap.ecommerceStorefrontInertia.sharedProps` filter. It receives the props and the request, and must return the props:

```php
// app/Providers/AppServiceProvider.php
use Illuminate\Http\Request;

public function boot(): void
{
	addFilter( 'ap.ecommerceStorefrontInertia.sharedProps', function ( array $props, Request $request ): array {
		$props['support'] = [
			'email' => config( 'mail.from.address' ),
			'label' => __( 'Contact us' ),
		];

		return $props;
	} );
}
```

The filter runs on every storefront response that includes `ecommerceStorefront`, so keep it cheap: cache anything that queries. Use a key of your own, prefixed with your package's name if you ship a satellite. Changing or removing the built-in keys breaks the layout.

Read the key on the client with a narrowing check, since it is typed as `unknown`:

```ts
import type { EcommerceStorefrontSharedProps } from '@artisanpack-ui/ecommerce-storefront-core';

interface SupportProps {
  email: string;
  label: string;
}

function supportProps(shared: EcommerceStorefrontSharedProps): SupportProps | null {
  const support = shared.support;

  return null !== support && 'object' === typeof support ? (support as SupportProps) : null;
}
```

To change a page's props in the browser instead (every page, not only the shared prop), use the `HOOKS.pageProps` client filter. See [Extending](../extending.md). Your app's own Inertia shared props are kept on storefront pages, beside the storefront's.
