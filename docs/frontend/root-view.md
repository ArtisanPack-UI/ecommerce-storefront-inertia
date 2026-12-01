---
title: Root View
menu_order: 20
meta_description: The Blade view every storefront page renders into, its search-engine tags and translations, private pages, and what your own root view must keep.
---

# Root View

Every storefront and account page renders into one Blade view, `ecommerce-storefront-inertia::app`. It is the storefront's whole HTML shell: the React or Vue page draws everything inside `<body>`, including the header, footer, cart drawer and toaster.

## What it does

The view at `resources/views/app.blade.php`:

- sets `<html lang>` from the app locale (`pt_BR` becomes `pt-BR`) and `<html dir>` to `rtl` for the languages in `storefront.rtl_locales`, so the layout mirrors;
- adds the `csrf-token` meta tag;
- embeds the locale's translations as JSON in `<script type="application/json" id="ecommerce-storefront-translations">`;
- adds `@viteReactRefresh` when `inertia.stack` is `react`;
- loads the Vite entries: `inertia.entry`, passed through the `ap.ecommerceStorefrontInertia.layout.viteEntries` filter;
- renders `@inertiaHead`;
- on a page the SSR server didn't render, prints the page's `<title>` and search-engine tags (see [Search-engine tags](#search-engine-tags));
- with `artisanpack-ui/seo` installed, prints its `<x-seo:schema />` for the storefront's JSON-LD;
- renders `@inertia` in a `<body class="ec-storefront">`. The storefront stylesheet hangs the page's background, color, font and full-height layout off that class.

The translations, the entries and the head tags load once, with the first page. Inertia visits between storefront pages reuse the translations and entries, and the layout's `<Head>` keeps the tags up to date.

## Which view is used

`HandleStorefrontInertiaRequests` picks the root view from the `inertia.root_view` config key and falls back to `ecommerce-storefront-inertia::app` when the key is empty:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'inertia' => [
	'stack'     => 'react',
	'root_view' => 'ecommerce-storefront-inertia::app',
	'entry'     => 'resources/js/ecommerce-storefront.tsx',
	'ssr'       => true,
],
```

The middleware is added last to both the storefront and the account route groups, after `storefront.middleware` or `account.middleware`. It runs after any Inertia middleware your app has in its `web` group, so on storefront routes the storefront's root view wins, while your app's own shared props are kept beside `ecommerceStorefront`. It is also registered under the alias `ecommerce-storefront.inertia`.

## Search-engine tags

Crawlers should get a page's title and tags without running JavaScript. So on a full page load that the SSR server didn't render, the root view prints them itself:

- `<title inertia data-inertia>` from `StorefrontSeo::documentTitle()`, such as "Linen shirt · Acme";
- the `ecommerce-storefront-inertia::partials.seo` partial: the meta description, robots directive, canonical URL, Open Graph tags and JSON-LD.

Every one of these tags carries both `inertia` (Inertia 2's head manager) and `data-inertia` (Inertia 3's). Once the React or Vue layout renders the `ecommerceStorefront.seo` prop with Inertia's `<Head>`, Inertia's head manager replaces them instead of adding a second set, and keeps them current on every visit. A page the SSR server rendered gets the same tags from `@inertiaHead`, so the root view skips its own copy.

With `artisanpack-ui/seo` installed, the JSON-LD goes to that package's schema collector instead, and the root view prints it with `<x-seo:schema />`. The tags themselves, and the `ap.ecommerceStorefrontInertia.seo.meta` and `.seo.schema` filters that change them, are described in [SEO](../seo.md).

### Rendering the seo prop in your own layout

The React and Vue storefront layouts already render the `seo` prop. If you draw a storefront page in a layout of your own, render it the same way, with `seoDocumentTitle()` and `seoHeadTags()` from `-core`. They return the same tags, in the same order, as the root view prints, with stable keys for Inertia's `head-key`:

```tsx
import { Head, usePage } from '@inertiajs/react';
import {
  seoDocumentTitle,
  seoHeadTags,
  type StorefrontPageProps,
} from '@artisanpack-ui/ecommerce-storefront-core';

export function StorefrontHead() {
  const { seo } = usePage<StorefrontPageProps>().props.ecommerceStorefront;

  return (
    <Head title={seoDocumentTitle(seo)}>
      {seoHeadTags(seo).map(({ key, tag: Tag, attributes, content }) =>
        undefined === content ? (
          <Tag key={key} head-key={key} {...attributes} />
        ) : (
          <Tag key={key} head-key={key} {...attributes} dangerouslySetInnerHTML={{ __html: content }} />
        ),
      )}
    </Head>
  );
}
```

Only the JSON-LD scripts have `content`, and `jsonLdText()` has already escaped `<`, `>` and `&` in it, so it can't close the script element. In Vue, pass the same title as `<Head :title>` and render the same list inside `<Head>` from `@inertiajs/vue3`.

> **Warning:** Pass the title as the `title` prop, not as a `<title>` child. Inertia's `<Head>` copies a child's text into the head HTML unescaped, and titles hold shopper input: a search page's title includes the search term. During SSR, a term containing `</title><script>` would close the title and inject a script. `@inertiajs/react` and `@inertiajs/vue3` escape the `title` prop from 2.3.22 on 2.x and from 3.1.0 on 3.x, so upgrade an older client before relying on it.

## Embedded translations

The storefront's strings are English keys, shared with the Livewire storefront. The root view embeds the current locale's translations in one script element:

```blade
<script type="application/json" id="ecommerce-storefront-translations">{!! Translations::json() !!}</script>
```

`loadTranslations()` from `-core` reads that element in the browser, and `__()` and `trans_choice()` look strings up in it. The element holds only the storefront's own keys, with the values the translator resolves, so your overrides in `lang/vendor/ecommerce-storefront` or `lang/{locale}.json` apply. Keys whose translation is the key itself (all of English) are left out, and the client falls back to the key.

`Translations::json()` encodes `<`, `>`, `&`, `'` and `"`, so a translation can't close the script element. Output it unescaped (`{!! !!}`), as shown. The element has `type="application/json"`, so it never runs and needs no CSP nonce.

The element is sent with the first full page load only. Inertia visits don't resend it, so a locale change needs a full page load. The SSR server can't read it either; a page it may render carries its translations in the `ecommerceStorefront.translations` prop instead. See [Server-Side Rendering](../installation/server-side-rendering.md). The `Translations` class and the plural rules are described in [Localization](../localization.md).

## Private pages and history encryption

The shopper's own pages are private: the cart, checkout, order confirmation, order lookup, the signed order view and every account page. Their controllers render them with `ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages`, the Inertia port of the Livewire storefront's `privateView()`:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;

return PrivatePages::render( $request, Pages::CART_INDEX, $props, 'cart', __( 'Your cart' ) );
```

`PrivatePages::render( $request, $component, $props, $page, $title )`:

- marks the page `noindex, nofollow` for `StorefrontSeo`, in its `<meta name="robots">` and its `seo` prop;
- sends `Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow` and `Referrer-Policy: same-origin`, so no cache keeps the page and its URL (which can carry a guest's signed order token) isn't sent to other sites;
- turns on Inertia's history encryption for the page with `Inertia::encryptHistory()`.

`PrivatePages::keep( $response )` sends the same three headers on any other response: the redirects after a checkout step, the order lookup's redirect to the signed order view, and the private JSON routes.

### Why the history is encrypted

Inertia restores a Back or Forward visit from the browser's history state without asking the server. Without encryption, a guest's order, addresses and email would come back for the next person on a shared computer, even after the session or the signed link had ended. With history encryption, Inertia stores the page's props encrypted, with a key kept in the browser's session storage. The key stays there until Inertia clears the history or the browser tab closes. The session ending or a signed link expiring doesn't remove it, so the pages can still be decrypted in that tab.

Clear that history when a shopper signs out, so their pages can't be decrypted afterwards. Call `Inertia::clearHistory()` in your logout action. It only flags the session, and the next Inertia response carries the flag to the browser, so the logout's redirect target must render an Inertia page. After a redirect to a plain Blade page, the key stays in session storage:

```php
// app/Http/Controllers/Auth/LogoutController.php
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

public function __invoke( Request $request ): RedirectResponse
{
	Auth::guard( 'web' )->logout();

	$request->session()->invalidate();
	$request->session()->regenerateToken();

	Inertia::clearHistory();

	return redirect( '/' );
}
```

The storefront can't do this for you, because the host owns sign-out (`auth.logout_route`).

> **Note:** History encryption uses the browser's `window.crypto.subtle`, which only exists in a secure context. Serve the storefront over HTTPS (or `localhost` in development).

## Adding entries

To load another stylesheet or script on every storefront page (your brand's fonts, an analytics snippet), add it with the filter rather than editing the view. Return an array of Vite entry paths; empty and non-string values are dropped, and an empty array loads no entries at all:

```php
// app/Providers/AppServiceProvider.php
public function boot(): void
{
	addFilter( 'ap.ecommerceStorefrontInertia.layout.viteEntries', function ( array $entries ): array {
		$entries[] = 'resources/css/shop-brand.css';

		return $entries;
	} );
}
```

Every entry must also be in the `input` array of the `laravel()` plugin in `vite.config.js`. The filter only applies to the storefront's own root view. It is listed in [Hooks](../reference/hooks.md).

## Publishing the view

Publish it to change the markup:

```bash
php artisan vendor:publish --tag=ecommerce-storefront-inertia-views
```

It is copied to `resources/views/vendor/ecommerce-storefront-inertia/app.blade.php`, with the `partials/seo.blade.php` partial and the visual-editor block views beside it, and Laravel then uses your copies in place of the package's. `php artisan ecommerce-storefront-inertia:install` publishes them too; pass `--force` to overwrite earlier copies.

> **Note:** A published copy doesn't change when you upgrade. Compare it with the package's view after each upgrade.

## Using a root view of your own

Point `inertia.root_view` at your app's root view to boot the storefront from your own Inertia entry. [Your Own Inertia Entry](../installation/own-inertia-entry.md) walks through the setup and shows a complete view. Whatever view you use, keep these parts, or the storefront breaks in the way listed:

| Keep | Without it |
|---|---|
| `lang` and `dir` on `<html>` from `Translations::htmlLang()` and `Translations::direction()` | Plural rules fall back to English and right-to-left locales don't mirror. |
| The `ecommerce-storefront-translations` script element | Every string shows in English. |
| The `csrf-token` meta tag, or your own CSRF setup | Form posts fail with 419. |
| `class="ec-storefront"` on `<body>` for storefront pages | The page loses its background, font and full-height layout. |
| The `<title inertia data-inertia>` and `partials.seo` include on storefront pages the SSR server didn't render | Crawlers that don't run JavaScript see no title, description, canonical URL or structured data. |
| `<x-seo:schema />`, when `artisanpack-ui/seo` is installed | Pages lose their JSON-LD. |
| `@viteReactRefresh` (React only) and an entry that resolves the storefront pages | Nothing renders, or `EcommerceStorefrontPageNotFoundError` is thrown. |
| `@inertiaHead` and `@inertia` | Nothing renders. |
