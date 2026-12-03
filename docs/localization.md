---
title: Localization
menu_order: 65
meta_description: The storefront's nine languages, how translations reach the React and Vue pages, overriding strings, plural forms and right-to-left layouts.
---

# Localization

Every shopper-facing string in the storefront is translatable, on the server with Laravel's `__()` and `trans_choice()` and in the browser with the functions of the same names from `@artisanpack-ui/ecommerce-storefront-core`. The package ships JSON catalogs for nine languages.

## Shipped languages

| Language | Locale | File |
|---|---|---|
| English | `en` | `lang/en.json` |
| Spanish | `es` | `lang/es.json` |
| French | `fr` | `lang/fr.json` |
| German | `de` | `lang/de.json` |
| Brazilian Portuguese | `pt_BR` | `lang/pt_BR.json` |
| Japanese | `ja` | `lang/ja.json` |
| Simplified Chinese | `zh_CN` | `lang/zh_CN.json` |
| Italian | `it` | `lang/it.json` |
| Arabic | `ar` | `lang/ar.json` |

> **Note:** The Brazilian Portuguese, Japanese, Simplified Chinese, Italian and Arabic catalogs are machine-translated and waiting for review by native speakers. Corrections are welcome as issues or pull requests.

The strings are keyed by their English text and are, almost all, the same strings as ecommerce-storefront-livewire's, so one translation serves both storefronts. The storefront follows the application locale (`app()->getLocale()`).

The catalogs load in the service provider's `register()`, so they're read even when another package calls `__()` while booting.

## How translations reach the browser

The React and Vue pages don't call the server for strings. Instead:

1. The root view embeds the current locale's catalog as JSON in `<script type="application/json" id="ecommerce-storefront-translations">`, built by `Translations::json()`.
2. `loadTranslations()` from `-core` reads that element once, and takes the locale from `<html lang>` (`pt-BR` becomes `pt_BR`).
3. `__()` and `trans_choice()` look strings up in it. A key with no translation falls back to itself, so English needs no catalog in the browser.

```ts
import { __, loadTranslations, trans_choice } from '@artisanpack-ui/ecommerce-storefront-core';

loadTranslations();

__('Your cart');
__('Order :number', { number: 1001 });
trans_choice(':count item|:count items', count, { count });
```

Call `loadTranslations()` once in your entry, before the first page renders. Replacements (`:name`, `:Name`, `:NAME`) and plural selection follow Laravel's rules, so a string reads the same in PHP and JavaScript. `setTranslations()` sets a catalog directly, for tests and stories.

What the catalog holds:

- **Only the storefront's keys.** `Translations::catalogue()` takes its keys from the package's `lang/en.json` and looks each one up through Laravel's translator. A key that isn't in the package's English catalog never reaches the browser.
- **Only real translations.** A key whose value is the key itself is left out, so the English catalog is empty and the client falls back to the keys.
- **Your overrides.** Values come from the translator, so overrides in `lang/vendor/ecommerce-storefront/{locale}.json` and in your app's `lang/{locale}.json` apply.

The catalog is sent with the first page only; Inertia visits between storefront pages don't resend it. Each PHP process builds a locale's catalog once and keeps it; `Translations::flush()` forgets them (see [Advanced](advanced.md#performance)).

### With server-side rendering

The SSR server has no document to read the element from. So a full page load that the SSR server may render also carries the catalog in the shared `ecommerceStorefront.translations` prop. Call `loadPageTranslations( page )` in the SSR entry right before rendering each page (inside `render`, before `renderToString()`), since one SSR process renders pages for many requests. A page without translations clears the previous page's, so its strings fall back to their keys rather than another request's language. See [Server-side rendering](installation/server-side-rendering.md).

## Changing the locale

The storefront reads the locale on each request, so set it the usual way, for example in a middleware added to `storefront.middleware` and `account.middleware`:

```php
// app/Http/Middleware/SetShopLocale.php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetShopLocale
{
	public function handle( Request $request, Closure $next ): Response
	{
		app()->setLocale( $request->session()->get( 'locale', config( 'app.locale' ) ) );

		return $next( $request );
	}
}
```

Because the catalog only arrives with a full page load, switching the locale needs one. After the shopper changes their language, send them on with `Inertia::location()` (or a plain link) rather than an Inertia visit, so the root view embeds the new catalog and sets the new `lang` and `dir`.

## Overriding strings

Publish the catalogs:

```bash
php artisan vendor:publish --tag=ecommerce-storefront-inertia-lang
```

They are copied to `lang/vendor/ecommerce-storefront/`, the same folder ecommerce-storefront-livewire reads, so one set of overrides serves both storefronts. The package loads that folder after its own, so a string there wins. Edit only the strings you want to change; the keys are the English text, as with any JSON catalog.

```json
{
    "Your cart": "Your bag"
}
```

An override in `lang/vendor/ecommerce-storefront/en.json` changes the English wording too.

Every package's JSON catalog loads into one shared namespace. A key the storefront shares with the engine or the admin must read the same in each, or which one wins depends on load order. When you override a shared string, override it the same way for every package that uses it.

## Adding a language

Copy `lang/en.json` to `lang/vendor/ecommerce-storefront/{locale}.json` in your application and translate the values. Keep placeholders (`:count`) and `|` plural segments intact. Consider contributing it back.

`<html dir>` is set for you when the language is in `storefront.rtl_locales` (below).

### Plural forms

A plural segment is picked by the locale's plural rule, the same rule on the server and in the browser, so a catalog needs as many segments as its language has forms:

- **English, Spanish, French, German, Brazilian Portuguese and Italian** use two segments, like the key. In French, 0 is singular ("0 produit"); in the others it is plural.
- **Arabic** has six forms (zero, one, two, 3–10, 11–99, other). Each plain `singular|plural` key has six segments in `ar.json`, and an override must have six too. With only two, Arabic shows the plural for one.
- **Japanese and Chinese** have one form, and the first segment always shows. Their catalogs give each plain `singular|plural` key a single segment that carries `:count`, written for any number.

The browser's plural rules are matched by exact locale, as Laravel's are, so a locale Laravel doesn't list (and `-core` doesn't either) always uses the first segment.

## Formats that follow the engine

The server formats with the engine's helpers, so the storefront and the admin agree:

| What | Helper |
|---|---|
| Money | `MoneyFormatter` on the server (every money prop carries its `formatted` text); `formatMoney()` from `-core` in the browser |
| Order, review and download dates | `LocalizedDate` |
| The tax note after a price ("incl. VAT", "excl. USt.") | The label the engine resolves with `TaxLabel` |

Money is formatted in the application locale. The tax label follows the locale, and a store can override it per locale in the engine's `artisanpack.ecommerce.localization.tax_labels`.

## Right-to-left languages

The root view sets `<html dir="rtl">` when the locale's language is in `storefront.rtl_locales` (`ar`, `he`, `fa` and `ur` by default). Only the language part counts, so `ar_EG` and `ar-EG` follow `ar`. Pages also get the direction in `ecommerceStorefront.direction`, and `<html lang>` is the locale with a hyphen (`pt-BR`).

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'storefront' => [
	'rtl_locales' => [ 'ar', 'he', 'fa', 'ur', 'ckb' ],
],
```

The storefront's styles use logical properties, so the layout, cards and icons flip with the direction, and the gallery's arrow keys and chevrons follow it. A root view of your own must set `dir` itself:

```blade
<html lang="{{ str_replace( '_', '-', app()->getLocale() ) }}" dir="{{ \ArtisanPackUI\EcommerceStorefrontInertia\Support\TextDirection::for() }}">
```

See [Root view](frontend/root-view.md).

## Translation lint

CI fails when a user-facing string in `src/` or `resources/` isn't wrapped in a translation function, or when a key is missing from any catalog. Run the same check locally from the package:

```bash
vendor/bin/testbench ecommerce:lint:translations --no-engine --path=src --path=resources --lang=lang
```

When you add a string, add it to all nine catalogs. Strings used only by the React and Vue pages must be in the package's `lang/en.json` too, or `Translations::catalogue()` won't send them.
