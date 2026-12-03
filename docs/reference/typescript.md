---
title: TypeScript
menu_order: 60
meta_description: Every export of @artisanpack-ui/ecommerce-storefront-core, the shared prop types, translations, money, SEO, checkout, hook and registry helpers.
---

# TypeScript

`@artisanpack-ui/ecommerce-storefront-core` is the npm package the React and Vue storefronts share. It is built from this repository and versioned with the Composer package. It holds the prop types of every storefront page, the page-name convention, translations, money helpers, the SEO head-tag helpers, the checkout's payment-driver helpers, the client hook names, the client registries and the storefront's stylesheet. It has no runtime dependencies and works with either stack.

```bash
npm install @artisanpack-ui/ecommerce-storefront-core
```

Every function, constant, class and type below is **Since:** 1.0.0. The PHP side of each prop type is in [PHP API](php-api.md).

## Entry points

The package's `exports` map:

| Specifier | File | What it is |
| --- | --- | --- |
| `@artisanpack-ui/ecommerce-storefront-core` | `dist/index.mjs` (`import`), `dist/index.cjs` (`require`), with `dist/index.d.ts` and `dist/index.d.cts` types | Every function, constant, class and type on this page |
| `@artisanpack-ui/ecommerce-storefront-core/storefront.css` | `css/storefront.css` | The storefront's stylesheet |
| `@artisanpack-ui/ecommerce-storefront-core/package.json` | `package.json` | The package manifest |

The package is ESM (`"type": "module"`) with a CommonJS build, declares Node 20 or newer in `engines`, and marks only `*.css` as having side effects, so bundlers can tree-shake the rest.

## Stylesheet

`storefront.css` holds the styles the design system has no component for, shared by the React and Vue storefronts: the storefront shell, header, footer and page layouts (`.ec-storefront` and the other `ec-*` classes). It uses design-system tokens (`--apui-*`) only, logical properties throughout so the storefront mirrors in right-to-left layouts, and no Tailwind or DaisyUI. Its rules sit in the `apui.components` cascade layer. It is a copy of ecommerce-storefront-livewire 2.0.0's `resources/css/storefront.css`, so the three storefronts render the same classes the same way.

Import it once from the storefront's entry:

```ts
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
```

See [Using your own Inertia entry](../installation/own-inertia-entry.md).

## Pages

Stack-neutral page names and the page-resolver convention (`pages.ts`). Every storefront page name is `EcommerceStorefront/` followed by the screen's path (`EcommerceStorefront/Product/Show`), the names the controllers render (`Inertia\Pages` in PHP). The React and Vue packages each build their `resolveEcommerceStorefrontPage()` with `createPageResolver()`. Guide: [Pages](../frontend/pages.md).

| Page name | Props type |
| --- | --- |
| `EcommerceStorefront/Catalog/Index` | `CatalogIndexPageProps` |
| `EcommerceStorefront/Catalog/CategoryShow` | `CatalogCategoryShowPageProps` |
| `EcommerceStorefront/Catalog/TagShow` | `CatalogTagShowPageProps` |
| `EcommerceStorefront/Search/Index` | `SearchIndexPageProps` |
| `EcommerceStorefront/Product/Show` | `ProductShowPageProps` |
| `EcommerceStorefront/Cart/Index` | `CartIndexPageProps` |
| `EcommerceStorefront/Checkout/Index` | `CheckoutIndexProps` |
| `EcommerceStorefront/Order/Confirmation` | `OrderConfirmationPageProps` |
| `EcommerceStorefront/Order/Lookup` | `OrderLookupPageProps` |
| `EcommerceStorefront/Account/OrderShow` | `AccountOrderPageProps` on the account route (with `shell`); `AccountOrderShowPageProps` for the guest order view a signed link opens |
| `EcommerceStorefront/Account/Dashboard` | `AccountDashboardPageProps` |
| `EcommerceStorefront/Account/Orders` | `AccountOrdersPageProps` |
| `EcommerceStorefront/Account/Addresses` | `AccountAddressesPageProps` |
| `EcommerceStorefront/Account/Downloads` | `AccountDownloadsPageProps` |
| `EcommerceStorefront/Account/Profile` | `AccountProfilePageProps` |
| `EcommerceStorefront/Account/Claim` | `AccountClaimPageProps` |

### `ECOMMERCE_STOREFRONT_PAGE_PREFIX`

```ts
const ECOMMERCE_STOREFRONT_PAGE_PREFIX = 'EcommerceStorefront/';
```

The prefix every storefront page name starts with.

**Since:** 1.0.0

### `isEcommerceStorefrontPage()`

```ts
function isEcommerceStorefrontPage(name: string): boolean;
```

Whether an Inertia page name belongs to the storefront: it starts with `EcommerceStorefront/` and has something after it.

| Parameter | Type | Description |
| --- | --- | --- |
| `name` | `string` | The page name Inertia asks for. |

**Returns:** `boolean`

**Since:** 1.0.0

```ts
import { isEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-core';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';

const appPages = import.meta.glob('./Pages/**/*.tsx');

const resolve = (name: string) =>
  isEcommerceStorefrontPage(name) ? resolveEcommerceStorefrontPage(name) : appPages[`./Pages/${name}.tsx`]();
```

### `createPageResolver()`

```ts
function createPageResolver<TPage>(
  pages: Record<string, PageLoader<TPage>>,
  options?: PageResolverOptions,
): (name: string) => Promise<TPage>;
```

Builds a resolver from a map of page keys to loaders. Keys are page paths, with or without the `EcommerceStorefront/` prefix and with or without a `.js`, `.jsx`, `.ts`, `.tsx` (or `.cjs`/`.mjs`/`.cts`/`.mts` variant) or `.vue` extension, so an `import.meta.glob()` result works as it is, given its folder as `base`: `./pages/Product/Show.tsx` serves `EcommerceStorefront/Product/Show`. The resolver unwraps a module's default export.

| Parameter | Type | Description |
| --- | --- | --- |
| `pages` | `Record<string, PageLoader<TPage>>` | Page keys mapped to loaders. |
| `options` | `PageResolverOptions` | `{ base?: string }`, a prefix to strip from the keys, such as `./pages/`. |

**Returns:** `(name: string) => Promise<TPage>`, rejecting with `EcommerceStorefrontPageNotFoundError` for an unknown name.

**Since:** 1.0.0

```ts
import { createPageResolver } from '@artisanpack-ui/ecommerce-storefront-core';

export const resolvePage = createPageResolver(import.meta.glob('./pages/**/*.tsx'), {
  base: './pages/',
});
```

### `EcommerceStorefrontPageNotFoundError`

```ts
class EcommerceStorefrontPageNotFoundError extends Error {
  readonly pageName: string;
  constructor(pageName: string);
}
```

Thrown (as a rejection) when no page is registered under a requested name. `name` is `EcommerceStorefrontPageNotFoundError` and `pageName` is the name that was asked for.

**Since:** 1.0.0

### Page types

| Type | Description |
| --- | --- |
| `PageLoader<TPage>` | `() => Promise<TPage \| { default: TPage }>`, a page module loader as `import.meta.glob()` returns them. |
| `PageResolverOptions` | `{ base?: string }`, the options of `createPageResolver()`. |

## Translations

`__()` and `trans_choice()` for the storefront's pages (`i18n.ts`). The strings are the storefront's English keys, as in ecommerce-storefront-livewire. The root view embeds the current locale's translations in `<script type="application/json" id="ecommerce-storefront-translations">`, `loadTranslations()` reads them, and a key with no translation falls back to itself. With server-side rendering, `loadPageTranslations()` reads them from the page's props instead. Replacements and pluralization follow Laravel's rules. Guide: [Localization](../localization.md).

### `TRANSLATIONS_ELEMENT_ID`

```ts
const TRANSLATIONS_ELEMENT_ID = 'ecommerce-storefront-translations';
```

The id of the element holding the embedded translations.

**Since:** 1.0.0

### `loadTranslations()`

```ts
function loadTranslations(root?: Document, locale?: string): boolean;
```

Reads the translations the root view embedded. Does nothing outside a browser, or when the element is missing or holds invalid JSON. Non-string values are skipped.

| Parameter | Type | Description |
| --- | --- | --- |
| `root` | `Document` | The document to read from; the global `document` when omitted. |
| `locale` | `string` | The locale for plural rules; the `lang` attribute of `<html>` (with `-` turned into `_`) when omitted. |

**Returns:** `boolean`, true when translations were found.

**Since:** 1.0.0

```ts
import { loadTranslations } from '@artisanpack-ui/ecommerce-storefront-core';

loadTranslations();
```

### `loadPageTranslations()`

```ts
function loadPageTranslations(page: { props: Record<string, unknown> }): boolean;
```

Reads the translations from a page's props, for server-side rendering. The SSR server has no document to read the translations element from, so a full page load the SSR server may render carries the locale's translations in `ecommerceStorefront.translations` and the locale in `ecommerceStorefront.locale`. Call it in the SSR entry right before rendering each page (in `render`, before `renderToString()`), since the SSR server renders several pages in one process. A page that carries no translations clears the previous page's, so its strings fall back to their keys rather than another request's locale. Non-string values are skipped; the locale is `en` when the page has none.

| Parameter | Type | Description |
| --- | --- | --- |
| `page` | `{ props: Record<string, unknown> }` | The Inertia page. |

**Returns:** `boolean`, true when translations were found.

**Since:** 1.0.0

```tsx
import { loadPageTranslations } from '@artisanpack-ui/ecommerce-storefront-core';
import { createInertiaApp } from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';
import ReactDOMServer from 'react-dom/server';

createServer((page) =>
  createInertiaApp({
    page,
    render: ReactDOMServer.renderToString,
    resolve: (name) => resolveEcommerceStorefrontPage(name),
    setup: ({ App, props }) => {
      loadPageTranslations(page);

      return <App {...props} />;
    },
  }),
);
```

This is the React SSR entry `ecommerce-storefront-inertia:install --ssr` prints. See [Server-side rendering](../installation/server-side-rendering.md).

### `setTranslations()`

```ts
function setTranslations(translations: Record<string, string>, locale?: string): void;
```

Sets the translations and, when given, the locale. For tests, stories and server rendering.

| Parameter | Type | Description |
| --- | --- | --- |
| `translations` | `Record<string, string>` | Key to translated string. |
| `locale` | `string` | The locale, used for plural rules. |

**Returns:** `void`

**Since:** 1.0.0

### `getLocale()`

```ts
function getLocale(): string;
```

The locale plural rules follow. `en` until translations are loaded or set with a locale.

**Returns:** `string`

**Since:** 1.0.0

### `__()`

```ts
function __(key: string, replace?: Replacements): string;
```

Translates a string.

| Parameter | Type | Description |
| --- | --- | --- |
| `key` | `string` | The English string. |
| `replace` | `Replacements` | `:placeholder` replacements. |

**Returns:** `string`, the translated string, or the key when it has no translation, with its placeholders replaced.

**Since:** 1.0.0

```ts
import { __ } from '@artisanpack-ui/ecommerce-storefront-core';

const title = __('Order :number', { number: order.number });
```

### `trans_choice()`

```ts
function trans_choice(key: string, count: number, replace?: Replacements): string;
```

Translates a string with plural forms (`one|many`, `{0} none|[1,*] some`). `:count` is replaced with the number unless given.

| Parameter | Type | Description |
| --- | --- | --- |
| `key` | `string` | The English string with its plural forms. |
| `count` | `number` | The number the form is chosen for. |
| `replace` | `Replacements` | `:placeholder` replacements. |

**Returns:** `string`

**Since:** 1.0.0

```ts
import { trans_choice } from '@artisanpack-ui/ecommerce-storefront-core';

const label = trans_choice(':count item|:count items', cart.count);
```

### `choose()`

```ts
function choose(line: string, count: number, locale: string): string;
```

Picks the plural form of a line for a number, as Laravel's `MessageSelector::choose()`. A segment with a condition (`{0}`, `{1,3}`, `[2,*]`, `[*,5]`) wins when the number meets it; otherwise the locale's plural rule picks a segment.

| Parameter | Type | Description |
| --- | --- | --- |
| `line` | `string` | Forms separated by `\|`. |
| `count` | `number` | The number. |
| `locale` | `string` | The locale whose plural rule applies. |

**Returns:** `string`, the chosen form, trimmed when it came from a condition.

**Since:** 1.0.0

### `pluralIndex()`

```ts
function pluralIndex(locale: string, count: number): number;
```

The plural form index for a locale, as Laravel's `MessageSelector::getPluralIndex()`. `0` for a locale with no rule.

| Parameter | Type | Description |
| --- | --- | --- |
| `locale` | `string` | The locale, such as `pt_BR`. |
| `count` | `number` | The number. |

**Returns:** `number`

**Since:** 1.0.0

### `makeReplacements()`

```ts
function makeReplacements(line: string, replace?: Replacements): string;
```

Replaces `:name`, `:Name` and `:NAME` placeholders, as Laravel does. Longer names are replaced first, so `:count` never eats `:counter`.

| Parameter | Type | Description |
| --- | --- | --- |
| `line` | `string` | The string. |
| `replace` | `Replacements` | The replacements. |

**Returns:** `string`

**Since:** 1.0.0

### `Replacements`

```ts
type Replacements = Record<string, string | number>;
```

Values for `:placeholder` replacements.

**Since:** 1.0.0

## Money

Money and minor-unit helpers (`money.ts`), the client counterpart of the engine's `MoneyFormatter` and ecommerce-storefront-livewire's `Money` component. Amounts travel as integers in the currency's minor unit (cents for USD, yen for JPY), as the engine stores them. Prices on the storefront's pages arrive formatted from the server (see `StorefrontMoney` and `StorefrontPrice`); these helpers serve client-side arithmetic and live previews, such as a line total as the quantity changes or the price filter's range inputs.

### `PERCENT_SCALE`

```ts
const PERCENT_SCALE = 7;
```

The scale percentages are stored at: 7 decimal places, so `8.25%` is `82500000`.

**Since:** 1.0.0

### `MINUS`

```ts
const MINUS = '−';
```

The minus sign (U+2212) negative amounts are shown with, as the Livewire storefront does.

**Since:** 1.0.0

### `InvalidAmountError`

```ts
class InvalidAmountError extends Error {
  constructor(message: string);
}
```

Thrown when text can't be read as a number at the requested scale. `name` is `InvalidAmountError`.

**Since:** 1.0.0

### `subunit()`

```ts
function subunit(currency: string): number;
```

The number of minor-unit digits of an ISO 4217 currency, from `Intl.NumberFormat`. `2` when the currency is unknown.

| Parameter | Type | Description |
| --- | --- | --- |
| `currency` | `string` | The currency code, such as `USD` or `JPY`. |

**Returns:** `number`

**Since:** 1.0.0

### `toDecimal()`

```ts
function toDecimal(value: number, scale: number, trimZeros?: boolean): string;
```

Writes an integer at a scale as a decimal string (`1050`, 2 → `10.50`), with `.` as the separator.

| Parameter | Type | Description |
| --- | --- | --- |
| `value` | `number` | The scaled integer. |
| `scale` | `number` | The number of decimal places it holds. |
| `trimZeros` | `boolean` | Drop trailing zeros from the fraction (default `false`). |

**Returns:** `string`

**Since:** 1.0.0

### `fromDecimal()`

```ts
function fromDecimal(input: string, scale: number): number | null;
```

Reads typed text as an integer at a scale (`10.50`, 2 → `1050`). Accepts `.` or `,` as the decimal separator and the other one, spaces or apostrophes as grouping, the way people type amounts in any locale.

| Parameter | Type | Description |
| --- | --- | --- |
| `input` | `string` | The typed text. |
| `scale` | `number` | The number of decimal places to store. |

**Returns:** `number | null`, `null` for empty text. Throws `InvalidAmountError` when the text isn't a number, has too many decimals, or is too large (more than 15 digits).

**Since:** 1.0.0

### `toMajor()`

```ts
function toMajor(minor: number, currency: string): string;
```

Writes an amount in minor units as a major-unit decimal string, such as `10.50`.

| Parameter | Type | Description |
| --- | --- | --- |
| `minor` | `number` | The amount in minor units. |
| `currency` | `string` | The currency code. |

**Returns:** `string`

**Since:** 1.0.0

### `toMinor()`

```ts
function toMinor(major: string, currency: string): number | null;
```

Reads a typed major-unit amount as minor units.

| Parameter | Type | Description |
| --- | --- | --- |
| `major` | `string` | The typed amount. |
| `currency` | `string` | The currency code. |

**Returns:** `number | null`, `null` for empty text. Throws `InvalidAmountError` when the text isn't a valid amount.

**Since:** 1.0.0

```ts
import { InvalidAmountError, toMinor } from '@artisanpack-ui/ecommerce-storefront-core';

let priceMin: number | null = null;

try {
  priceMin = toMinor(input, listing.currency);
} catch (error) {
  if (!(error instanceof InvalidAmountError)) {
    throw error;
  }
}
```

### `formatMoney()`

```ts
function formatMoney(minor: number, currency: string, locale?: string): string;
```

Formats an amount in minor units for display with `Intl.NumberFormat`, with U+2212 for negatives.

| Parameter | Type | Description |
| --- | --- | --- |
| `minor` | `number` | The amount in minor units. |
| `currency` | `string` | The currency code. |
| `locale` | `string` | The locale, such as `pt-BR` or `pt_BR` (default `en`). |

**Returns:** `string`

**Since:** 1.0.0

```ts
import { formatMoney } from '@artisanpack-ui/ecommerce-storefront-core';

const lineTotal = formatMoney((form.unitPrice?.amount ?? 0) * quantity, currency, ecommerceStorefront.locale);
```

## Search-engine tags

Head-tag helpers for the `ecommerceStorefront.seo` prop (`seo.ts`). The React and Vue layouts render the prop with Inertia's `<Head>` from these helpers, so their tags match the ones the root view prints on a full page load: the same tags in the same order, which Inertia's head manager then replaces on every visit. Guide: [SEO](../seo.md).

### `seoDocumentTitle()`

```ts
function seoDocumentTitle(seo: StorefrontSeo, fallback?: string): string;
```

The document title: the page's title (or `fallback`, else the translated "Shop"), then the store name, as `Linen shirt · Acme`. Matches `Support\StorefrontSeo::documentTitle()` in PHP.

| Parameter | Type | Description |
| --- | --- | --- |
| `seo` | `StorefrontSeo` | The `ecommerceStorefront.seo` prop. |
| `fallback` | `string` | The page's own title, used when the tags have none. |

**Returns:** `string`

**Since:** 1.0.0

### `seoHeadTags()`

```ts
function seoHeadTags(seo: StorefrontSeo): SeoHeadTag[];
```

The description, robots, canonical, Open Graph and JSON-LD elements for the `ecommerceStorefront.seo` prop, in the root view's order. The title is separate (`seoDocumentTitle()`). Open Graph tags (`og:title`, `og:type`, `og:site_name`, then `og:description`, `og:url`, `og:image` and `twitter:card` when they have a value) are only added when `seo.openGraph` is true and the page has a title. Each JSON-LD entry becomes a `<script type="application/ld+json">` keyed `schema-0`, `schema-1`, and so on.

| Parameter | Type | Description |
| --- | --- | --- |
| `seo` | `StorefrontSeo` | The `ecommerceStorefront.seo` prop. |

**Returns:** `SeoHeadTag[]`

**Since:** 1.0.0

```tsx
import { Head, usePage } from '@inertiajs/react';
import {
  seoDocumentTitle,
  seoHeadTags,
  type EcommerceStorefrontSharedProps,
} from '@artisanpack-ui/ecommerce-storefront-core';

export function StorefrontHead({ title }: { title?: string }) {
  const { seo } = usePage<{ ecommerceStorefront: EcommerceStorefrontSharedProps }>().props.ecommerceStorefront;

  return (
    <Head title={seoDocumentTitle(seo, title)}>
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

### `jsonLdText()`

```ts
function jsonLdText(schema: StorefrontJsonLd): string;
```

JSON-LD as text for a `<script type="application/ld+json">`, with `<`, `>` and `&` escaped, so a value can't close the script. `seoHeadTags()` uses it for each entry's `content`.

| Parameter | Type | Description |
| --- | --- | --- |
| `schema` | `StorefrontJsonLd` | A JSON-LD entry. |

**Returns:** `string`

**Since:** 1.0.0

### `SeoHeadTag`

```ts
interface SeoHeadTag {
  key: string;
  tag: 'meta' | 'link' | 'script';
  attributes: Record<string, string>;
  content?: string;
}
```

One element for `<head>`. `key` is stable (`description`, `robots`, `canonical`, `og:title`, `schema-0`, …), `attributes` are the element's attributes, and `content` is a script's text (JSON-LD, already escaped).

**Since:** 1.0.0

## Checkout helpers

Helpers shared by the React and Vue payment drivers (`checkout.ts`). The driver contract itself, `PaymentDriver`, is in [Checkout](#checkout) under the prop types. Guide: [Payment drivers](../checkout/payment-drivers.md).

### `PAYMENT_FAILURE_MAX_LENGTH`

```ts
const PAYMENT_FAILURE_MAX_LENGTH = 300;
```

The longest failure message a driver shows, in characters.

**Since:** 1.0.0

### `paymentFailureMessage()`

```ts
function paymentFailureMessage(message: unknown): string;
```

A provider's failure message as plain text the checkout can show: tags removed, whitespace collapsed, cut to `PAYMENT_FAILURE_MAX_LENGTH` characters (ending in `…`), and the translated "Your payment couldn't be completed. Try again or use another payment method." when nothing is left or the message isn't a string.

| Parameter | Type | Description |
| --- | --- | --- |
| `message` | `unknown` | What the provider said. |

**Returns:** `string`

**Since:** 1.0.0

```ts
import { paymentFailureMessage, type PaymentDriverResult } from '@artisanpack-ui/ecommerce-storefront-core';

const failed = (error: { message?: unknown }): PaymentDriverResult => ({
  status: 'failed',
  message: paymentFailureMessage(error.message),
});
```

### `createRedirectDriver()`

```ts
function createRedirectDriver(): PaymentDriver<RedirectPaymentDriverProps>;
```

The core `redirect` driver's behavior: paying leaves for the provider's page, which comes back to the checkout's return route. `mount()` does nothing. `confirm()` resolves `{ status: 'redirect', url }` when `payment.props.redirectUrl` is an http(s) URL, and `{ status: 'failed' }` with the translated "This payment method isn't available." otherwise. The React and Vue storefronts wrap it in the component they register as `redirect`.

**Returns:** `PaymentDriver<RedirectPaymentDriverProps>`

**Since:** 1.0.0

## Client hooks

Client hook names for `@artisanpack-ui/hooks-js` (`hooks.ts`). The React and Vue storefronts fire these with hooks-js's `doAction()` and `applyFilters()`, so satellites and hosts can extend the storefront from JavaScript the way the `ap.ecommerceStorefrontInertia.*` server hooks extend it from PHP. Guide: [Extending](../extending.md).

### `CLIENT_HOOK_PREFIX`

```ts
const CLIENT_HOOK_PREFIX = 'ap.ecommerceStorefront.';
```

The prefix of every client hook name.

**Since:** 1.0.0

### `HOOKS`

```ts
const HOOKS = {
  register: 'ap.ecommerceStorefront.register',
  pageProps: 'ap.ecommerceStorefront.pageProps',
  toast: 'ap.ecommerceStorefront.toast',
} as const;
```

The storefront's client hooks.

| Key | Name | Kind | Arguments |
| --- | --- | --- | --- |
| `register` | `ap.ecommerceStorefront.register` | Action | The `EcommerceStorefrontRegistries`. Fired once before the first storefront page renders; register client-side purchase forms, payment drivers, header and card actions, sections and checkout steps here. |
| `pageProps` | `ap.ecommerceStorefront.pageProps` | Filter | `(props, pageName) => props`, applied to every storefront page's props before it renders. |
| `toast` | `ap.ecommerceStorefront.toast` | Filter | `(toast) => toast \| null`, applied to each `StorefrontToast` before it is shown; return `null` to drop it. |

**Since:** 1.0.0

```tsx
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceStorefrontRegistries } from '@artisanpack-ui/ecommerce-storefront-core';
import type { ComponentType } from 'react';
import WishlistButton from './WishlistButton';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<ComponentType<any>>) => {
  registries.addToCartActions.register('wishlist', WishlistButton, { position: 10 });
});
```

### `EcommerceStorefrontHookName`

```ts
type EcommerceStorefrontHookName = (typeof HOOKS)[keyof typeof HOOKS];
```

A client hook name.

**Since:** 1.0.0

## Client registries

Client registry contracts (`registry.ts`). The Livewire storefront lets satellites add purchase forms and payment drivers through PHP registries (`ProductFormRegistry`, `PaymentDriverRegistry`) and header and card actions through filters. The React and Vue storefronts render components from these client-side counterparts instead: a satellite registers its React or Vue component under the same key its PHP side uses, and the server's props say which key applies to the page. The registries hold any component type, so one contract serves both stacks. Entries sort by position, then key, as the PHP registries do. Guide: [Extending](../extending.md).

### `createClientRegistry()`

```ts
function createClientRegistry<TComponent>(): ClientRegistry<TComponent>;
```

Creates an empty registry. `register()` throws `RegistryError` for a blank key or a missing component; the default position is `100`.

**Returns:** `ClientRegistry<TComponent>`

**Since:** 1.0.0

### `createRegistries()`

```ts
function createRegistries<TComponent>(): EcommerceStorefrontRegistries<TComponent>;
```

Creates the empty set of registries the storefront hands to the `ap.ecommerceStorefront.register` action.

**Returns:** `EcommerceStorefrontRegistries<TComponent>`

**Since:** 1.0.0

```ts
import { createRegistries } from '@artisanpack-ui/ecommerce-storefront-core';
import type { Component } from 'vue';
import GiftCardForm from './GiftCardForm.vue';

const registries = createRegistries<Component>();

registries.productForms.register('gift-card', GiftCardForm);
```

### `RegistryError`

```ts
class RegistryError extends Error {
  constructor(message: string);
}
```

Thrown for a registration a registry can't accept. `name` is `RegistryError`.

**Since:** 1.0.0

### Registry types

```ts
interface RegistryEntry<TComponent> {
  key: string;
  component: TComponent;
  position: number;
}

interface RegisterOptions {
  position?: number;
}

interface ClientRegistry<
  TComponent,
  TEntry extends RegistryEntry<TComponent> = RegistryEntry<TComponent>,
  TOptions extends RegisterOptions = RegisterOptions,
> {
  register(key: string, component: TComponent, options?: TOptions): void;
  unregister(key: string): void;
  has(key: string): boolean;
  get(key: string): TEntry | undefined;
  all(): TEntry[];
}

interface EcommerceStorefrontRegistries<TComponent> {
  productForms: ClientRegistry<TComponent>;
  paymentDrivers: ClientRegistry<TComponent>;
  headerActions: ClientRegistry<TComponent>;
  productCardActions: ClientRegistry<TComponent>;
  addToCartActions: ClientRegistry<TComponent>;
  productSections: ClientRegistry<TComponent>;
  cartSections: ClientRegistry<TComponent>;
  checkoutSteps: ClientRegistry<TComponent>;
}
```

| Type | Description |
| --- | --- |
| `RegistryEntry<TComponent>` | One registered entry: its key (unique within its registry), component and position (lower first; built-ins use 10, 20, 30…, the default is 100). |
| `RegisterOptions` | The options an entry is registered with: `position`. |
| `ClientRegistry<TComponent, TEntry, TOptions>` | A keyed, ordered set of components. `register()` replaces an entry with the same key; `get()` returns `undefined` for an unknown key; `all()` returns entries by position, then key. |
| `EcommerceStorefrontRegistries<TComponent>` | The registries handed to `ap.ecommerceStorefront.register`. |

The registries in `EcommerceStorefrontRegistries`:

| Registry | Keyed by | Server side |
| --- | --- | --- |
| `productForms` | Product type; the product page's `form.component` names the key to render | `ProductFormRegistry` |
| `paymentDrivers` | The `driver` a gateway's client config names; the payment step's `setup.component` | `PaymentDriverRegistry`, `payments.drivers` |
| `headerActions` | A header slot's `component`; `currency`, `account` and `cart` are built in | `ap.ecommerceStorefrontInertia.header.actions` |
| `productCardActions` | The keys a card's `actions` names; each gets the card | `ap.ecommerceStorefrontInertia.catalog.productCard` |
| `addToCartActions` | The keys a purchase form's `actions` names; each gets the form's props | `ap.ecommerceStorefrontInertia.product.addToCartActions` |
| `productSections` | A product section's or the sold-out notice's `component`; `reviews`, `related-products` and `sold-out` are built in; each gets its `props` | `ap.ecommerceStorefrontInertia.product.sections`, `product.soldOut` |
| `cartSections` | A cart section's `component`; `related-products` (the cart's cross-sells) is built in; each gets its `props` | `ap.ecommerceStorefrontInertia.cart.sections` |
| `checkoutSteps` | A satellite step's `component`; each gets the step and posts to its `completeUrl` once the shopper has done it | `ap.ecommerceStorefrontInertia.checkout.steps` |

## Toaster

### `TOASTER_PLACEMENTS`

```ts
const TOASTER_PLACEMENTS = {
  desktop: 'top-end',
  mobile: 'bottom',
  desktopQuery: '(min-width: 48rem)',
} as const;
```

Where the toaster shows toasts: at the top end from 768px (when `desktopQuery` matches), along the bottom on a phone. Both stacks read it so their toasters sit in the same place as the Livewire storefront's. Guide: [Toasts](../frontend/toasts.md).

**Since:** 1.0.0

## Prop types

Every page's props are typed, by area, under `types/` and exported from the package root as types only (`import type`). A page's props are `StorefrontPageProps<TProps>`: its own props plus the shared `ecommerceStorefront` prop and Inertia's `errors`. Prop shapes are what the server's presenters send; the types carry no runtime code. Each declaration below is shown with its field comments as `//` lines.

```ts
import type { ProductShowPageProps } from '@artisanpack-ui/ecommerce-storefront-core';
```

Every type is **Since:** 1.0.0.

### Shared props

`types/shared.ts`: the `ecommerceStorefront` prop every storefront page receives, built by `Support\SharedProps`. Guide: [Shared props](../frontend/shared-props.md).

| Type | Description |
| --- | --- |
| `StorefrontToast` | A toast queued on the server (`Support\Toasts`, built by `ToastPayload`), the same toast the Livewire storefront's toaster shows. |
| `StorefrontRouteGroup` | One route group's naming. |
| `EcommerceStorefrontSharedProps` | The `ecommerceStorefront` prop shared with every storefront page: the locale, the route naming and the queued toasts, plus the layout's keys (`StorefrontLayout`). |
| `StorefrontPageProps` | The props of a storefront page: its own props plus the shared ones. |

```ts
interface StorefrontToast {
  title: string;
  description: string | null;
  color: 'success' | 'warning' | 'error' | 'info';
  // `inverse`: the dark toast for a removal with Undo. Absent for the default.
  variant?: 'inverse';
  // A toast with the id of one still showing replaces it.
  id?: string;
  // An icon in place of the color's status icon.
  icon?: string;
  // One button; a toast with an action stays until dismissed. Without `method` it opens `url`; with `method: 'post'` it sends an Inertia POST visit to `url` (a path on this site), as the cart's "Undo" does.
  action?: { label: string; url: string; method?: 'post' };
}

interface StorefrontRouteGroup {
  // The route-name prefix, such as `artisanpack.ecommerce.storefront.`.
  namePrefix: string;
  // The group's home URL (the catalog, or the account dashboard); null when that route is not registered.
  base: string | null;
}

interface EcommerceStorefrontSharedProps extends StorefrontLayout {
  // The app locale, such as `pt_BR`.
  locale: string;
  // The locale's text direction.
  direction: 'ltr' | 'rtl';
  // The route naming of the storefront and customer account groups.
  routes: {
    storefront: StorefrontRouteGroup;
    account: StorefrontRouteGroup;
  };
  // Toasts to show once, queued by the previous request.
  toasts: StorefrontToast[];
  // The page's search-engine tags, for the layout's `<Head>`.
  seo: StorefrontSeo;
  // The locale's translations, only on a full page load the SSR server may render (it can't read the root view's translations element); see `loadPageTranslations`.
  translations?: Record<string, string>;
  // Keys added by the `ap.ecommerceStorefrontInertia.sharedProps` filter.
  [key: string]: unknown;
}

type StorefrontPageProps<TProps extends object = Record<string, never>> = TProps & {
  ecommerceStorefront: EcommerceStorefrontSharedProps;
  errors: Record<string, string>;
};
```

Two more top-level props come with some pages. `ecommerceStorefrontCart` (`StorefrontCartDrawer`) is the cart drawer's contents; ask for it with a partial reload (`only: ['ecommerceStorefront', 'ecommerceStorefrontCart']`). `ecommerceStorefrontTemplate` (`StorefrontTemplate | null`) is the visual-editor template a page renders through. Both are typed below, under [Cart](#cart) and [Visual-editor blocks](#visual-editor-blocks).

### Layout

`types/layout.ts`: the keys of the `ecommerceStorefront` prop the header and footer draw, built by `Inertia\Presenters\LayoutPresenter`. `EcommerceStorefrontSharedProps` extends `StorefrontLayout`.

| Type | Description |
| --- | --- |
| `StorefrontNavLink` | A header navigation link. |
| `StorefrontFooterLink` | A footer link. |
| `StorefrontFooterColumn` | A footer link column (`shop`, `help`, `account`, or one a filter added). |
| `StorefrontHeaderAction` | A header action slot, rendered from the `headerActions` client registry under `component`. |
| `StorefrontLayout` | The layout keys of the `ecommerceStorefront` shared prop. |

```ts
interface StorefrontNavLink {
  label: string;
  url: string;
  // Whether it is the page the shopper is on (or a category under it).
  current: boolean;
}

interface StorefrontFooterLink {
  label: string;
  url: string;
}

interface StorefrontFooterColumn {
  key: string;
  title: string;
  links: StorefrontFooterLink[];
}

interface StorefrontHeaderAction {
  key: string;
  component: string;
}

interface StorefrontLayout {
  // The store's name, two-letter mark, home URL and tagline.
  store: {
    name: string;
    mark: string;
    url: string;
    tagline: string | null;
  };
  // The header's store navigation ("Shop all" and the top-level categories).
  navigation: StorefrontNavLink[];
  // The footer's link columns.
  footer: StorefrontFooterColumn[];
  // The header's action slots, in order (`currency`, `account`, `cart` by default).
  headerActions: StorefrontHeaderAction[];
  // The header's account link: "Account" when signed in, else "Sign in"; null without the route.
  account: { url: string; label: string; signedIn: boolean } | null;
  // The host's auth routes (`auth.*`); null when a route isn't registered.
  auth: {
    login: string | null;
    register: string | null;
    logout: string | null;
    profile: string | null;
    password: string | null;
  };
  // The search page and whether "/" focuses the header search.
  search: { url: string | null; shortcut: boolean };
  // The cart page and the number of units in the cart. The drawer's lines are the separate `ecommerceStorefrontCart` prop (`StorefrontCartDrawer`).
  cart: {
    url: string | null;
    count: number;
    // True right after an add when `cart.after_add` is `drawer`: open the cart drawer.
    open: boolean;
  };
  // The cart merge prompt, while a signed-in shopper's carts wait to be combined.
  cartMerge: StorefrontCartMerge | null;
  // The currency switcher.
  currency: StorefrontCurrencySwitcher;
}
```

### Search-engine tags

`types/seo.ts`: the `ecommerceStorefront.seo` prop, built by `Support\StorefrontSeo::props()`. Render it with `seoDocumentTitle()` and `seoHeadTags()`. Guide: [SEO](../seo.md).

| Type | Description |
| --- | --- |
| `StorefrontJsonLd` | A JSON-LD entry (`Product`, `BreadcrumbList`, ...). |
| `StorefrontSeo` | The current page's search-engine tags, after the `ap.ecommerceStorefrontInertia.seo.meta` and `.seo.schema` filters. The root view prints the same tags on a full page load (with both the `inertia` and `data-inertia` attributes), so a layout that renders these with Inertia's `<Head>` replaces them rather than adding a second set. Use `seoHeadTags` to get them as a list of tags. |

```ts
type StorefrontJsonLd = Record<string, unknown>;

interface StorefrontSeo {
  // The page title, without the store name; null for the page's own title.
  title: string | null;
  // The meta description (plain text, at most 160 characters).
  description: string | null;
  // The canonical URL.
  canonical: string | null;
  // The robots directive: `noindex, nofollow` on private pages, `noindex, follow` on search results.
  robots: string | null;
  // The social image URL.
  image: string | null;
  // The Open Graph type: `website` or `product`.
  type: string;
  // The store name (`app.name`), for the document title and `og:site_name`.
  siteName: string;
  // Whether the Open Graph tags apply: an indexable page with a title.
  openGraph: boolean;
  // JSON-LD entries to print; empty when artisanpack-ui/seo prints them in its schema graph.
  schemas: StorefrontJsonLd[];
}
```

### Components

`types/components.ts`: the data the server presenters (`Inertia\Presenters\*`) build for the React and Vue versions of ecommerce-storefront-livewire's `<x-artisanpack-ec-*>` components. The components with no server data (EmptyState, Quantity, RatingInput, SearchBox, Skeleton, Field) have their options typed here too, so both stacks take the same props.

| Type | Description |
| --- | --- |
| `StorefrontStatusColor` | A design-system status color. |
| `StorefrontMoney` | An amount (`MoneyPresenter`). A null `formatted` is "no amount": a dash read as "No amount". A negative amount shows a true minus sign "−" before `magnitude`, with a visually hidden "Minus". |
| `StorefrontPriceKind` | Which state a price is drawn in. |
| `StorefrontPrice` | A price (`PricePresenter`), formatted on the server. |
| `StorefrontStockStatusKey` | The engine's stock statuses. |
| `StorefrontStockStatus` | A stock status (`StockStatusPresenter`). |
| `StorefrontRatingSummary` | A rating summary (`RatingSummaryPresenter`). With `count` 0 the page shows "No reviews yet", or nothing when it hides an empty summary. |
| `StorefrontImage` | An image with its responsive sources. |
| `StorefrontProductCardCta` | A product card's call to action. |
| `StorefrontProductCard` | A product card (`ProductCardPresenter`). |
| `StorefrontCategoryTile` | A category grid tile. |
| `StorefrontCategoryGrid` | A category grid (`CategoryGridPresenter`). |
| `StorefrontGalleryItem` | A gallery image. |
| `StorefrontGallery` | A product gallery (`GalleryPresenter`). |
| `StorefrontSwatchOption` | A swatch option (`OptionsPresenter::swatches()`). |
| `StorefrontChoiceCardOption` | A choice card option (`OptionsPresenter::choiceCards()`). |
| `StorefrontSelectOption` | A select option (`OptionsPresenter::selectOptions()`). |
| `StorefrontAddress` | An address as display lines (`AddressPresenter`). |
| `StorefrontAddressFieldName` | The address fields a form edits. |
| `StorefrontAddressValues` | An address as the form edits it. |
| `StorefrontAddressFormField` | One of the address form's shared fields. |
| `StorefrontAddressFormat` | A country's address parts (`AddressFormPresenter::format()`, also the `address-format` JSON route's response). |
| `StorefrontAddressForm` | An address form (`AddressFormPresenter`). |
| `StorefrontPriceRange` | A price range filter (`PriceRangePresenter`), in minor units. |
| `StorefrontCurrencyItem` | A currency switcher menu item. |
| `StorefrontCurrencySwitcher` | The currency switcher (`CurrencySwitcherPresenter`). Post `{ currency }` to `url` to switch; the server goes back with a toast. |
| `StorefrontEmptyStateProps` | EmptyState's options. |
| `StorefrontQuantityProps` | Quantity's options. |
| `StorefrontRatingInputProps` | RatingInput's options. |
| `StorefrontSearchBoxProps` | SearchBox's options. |
| `StorefrontSkeletonProps` | Skeleton's options. |
| `StorefrontFieldControl` | Field's controls. |
| `StorefrontFieldProps` | Field's options. |

```ts
type StorefrontStatusColor = 'success' | 'warning' | 'error' | 'info';

interface StorefrontMoney {
  // Minor units.
  amount: number | null;
  currency: string;
  // With the minus sign for a negative amount.
  formatted: string | null;
  // Without its sign.
  magnitude: string | null;
  negative: boolean;
  // The same amount in another currency ("≈ $28.00"), formatted, signed.
  equivalent: string | null;
}

type StorefrontPriceKind = 'unavailable' | 'range' | 'sale' | 'free' | 'regular';

interface StorefrontPrice {
  kind: StorefrontPriceKind;
  // The price (for `range`, the lowest variant price).
  amount: string | null;
  // The struck-through compare-at price, for `sale`.
  was: string | null;
  // The range's bounds, for `range`.
  min: string | null;
  max: string | null;
  onSale: boolean;
  // ":percent% off", for `sale`, when it rounds to at least 1.
  percentOff: number | null;
  // "incl. VAT" / "excl. VAT", when the price has a tax label.
  taxNote: string | null;
  currency: string | null;
}

type StorefrontStockStatusKey = 'in_stock' | 'low_stock' | 'backorder' | 'out_of_stock';

interface StorefrontStockStatus {
  status: StorefrontStockStatusKey;
  quantity: number | null;
  // "In stock", "Low stock" / "Only 3 left", "Available on backorder", "Out of stock".
  label: string;
  icon: string;
  color: StorefrontStatusColor;
  // Whether it can be added to the cart.
  purchasable: boolean;
}

interface StorefrontRatingSummary {
  // 0–5.
  rating: number;
  // The rating to one decimal in the app locale.
  formatted: string;
  // Whole stars to fill.
  stars: number;
  // Stars to the nearest half.
  starValue: number;
  count: number;
  // ":count reviews".
  countText: string;
  // "(:count)", for the compact summary.
  compactCount: string;
  // "Rated 4.5 out of 5, 12 reviews".
  spokenLabel: string;
  // Where the summary links (the reviews), when safe.
  href: string | null;
}

interface StorefrontImage {
  url: string;
  srcset: string | null;
  alt: string;
  // The intrinsic size, when known; reserve the card's default otherwise.
  width: number | null;
  height: number | null;
}

type StorefrontProductCardCta = 'add' | 'options' | 'sold_out' | null;

interface StorefrontProductCard {
  id: number;
  name: string;
  url: string | null;
  image: StorefrontImage | null;
  category: string | null;
  price: StorefrontPrice;
  // Shows the "Sale" badge.
  onSale: boolean;
  stock: StorefrontStockStatus;
  soldOut: boolean;
  rating: StorefrontRatingSummary;
  cta: StorefrontProductCardCta;
  // Extra labels on the image.
  badges: string[];
  // Client component keys from the `productCardActions` registry.
  actions: string[];
  headingLevel: 2 | 3 | 4 | 5 | 6;
}

interface StorefrontCategoryTile {
  id: number;
  name: string;
  url: string | null;
  image: (StorefrontImage & { full: string }) | null;
  // Visible products in the category and every category under it.
  count: number;
}

interface StorefrontCategoryGrid {
  tiles: StorefrontCategoryTile[];
  // Columns from the large breakpoint.
  columns: number;
  showCounts: boolean;
  showImages: boolean;
  heading: string | null;
}

interface StorefrontGalleryItem extends StorefrontImage {
  key: string;
  mediaId: number | null;
  // The full-size image for the lightbox.
  full: string;
}

interface StorefrontGallery {
  // The product name: the default alt text and the lightbox caption.
  name: string;
  items: StorefrontGalleryItem[];
  active: number;
  thumbnails: 'bottom' | 'start' | 'end' | 'none';
  zoom: boolean;
}

interface StorefrontSwatchOption {
  value: string;
  label: string;
  // A hex color swatch.
  color: string | null;
  // An image swatch's URL.
  image: string | null;
  count: number | null;
  meta: string | null;
  selected: boolean;
  disabled: boolean;
  soldOut: boolean;
  // Why it is disabled.
  reason: string | null;
}

interface StorefrontChoiceCardOption {
  value: string;
  label: string;
  hint: string | null;
  meta: string | null;
  image: { url: string; srcset: string | null; alt: string } | null;
  selected: boolean;
  disabled: boolean;
  reason: string | null;
}

interface StorefrontSelectOption {
  value: string;
  label: string;
  disabled?: true;
}

interface StorefrontAddress {
  lines: string[];
  phone: string | null;
}

type StorefrontAddressFieldName =
  | 'first_name'
  | 'last_name'
  | 'company'
  | 'phone'
  | 'country_code'
  | 'address1'
  | 'address2'
  | 'city'
  | 'region'
  | 'region_code'
  | 'postal_code';

type StorefrontAddressValues = Partial<Record<StorefrontAddressFieldName, string>>;

interface StorefrontAddressFormField {
  name: StorefrontAddressFieldName;
  label: string;
  autocomplete: string;
  required: boolean;
  // Full width; else half.
  wide: boolean;
}

interface StorefrontAddressFormat {
  country: string | null;
  // Regions to pick from; empty for a free-text, optional region field.
  regions: StorefrontSelectOption[];
  regionLabel: string;
  postcodeLabel: string;
  postcodeRequired: boolean;
  postcodeHint: string | null;
}

interface StorefrontAddressForm {
  countries: StorefrontSelectOption[];
  fields: StorefrontAddressFormField[];
  format: StorefrontAddressFormat;
}

interface StorefrontPriceRange {
  min: number;
  max: number;
  step: number;
  from: number | null;
  to: number | null;
  currency: string;
  decimals: number;
  divisor: number;
  symbol: string;
}

interface StorefrontCurrencyItem {
  type: 'radio';
  value: string;
  // The currency's name in the shopper's language.
  label: string;
  // The currency code.
  shortcut: string;
  checked: boolean;
}

interface StorefrontCurrencySwitcher {
  current: string;
  // Only when the store sells in more than one currency.
  show: boolean;
  items: StorefrontCurrencyItem[];
  url: string | null;
}

interface StorefrontEmptyStateProps {
  title: string;
  description?: string | null;
  // Defaults to `inbox`.
  icon?: string;
  size?: 'md' | 'sm';
  headingLevel?: number;
  card?: boolean;
  // Announce it (a polite live region).
  live?: boolean;
}

interface StorefrontQuantityProps {
  id: string;
  label?: string | null;
  min?: number;
  max?: number | null;
  error?: string | null;
  // Names the steppers ("Increase quantity of Oxbow mug").
  itemName?: string | null;
  size?: 'lg' | 'md' | 'sm' | 'xs';
}

interface StorefrontRatingInputProps {
  id: string;
  label?: string | null;
  error?: string | null;
  required?: boolean;
}

interface StorefrontSearchBoxProps {
  // Defaults to `ecommerce-header-search`.
  inputId?: string;
}

interface StorefrontSkeletonProps {
  variant?: 'text' | 'card' | 'image';
  // 1–24.
  count?: number;
  // Defaults to "Loading…".
  label?: string;
}

type StorefrontFieldControl = 'input' | 'select' | 'textarea' | 'password' | 'checkbox';

interface StorefrontFieldProps {
  id: string;
  control?: StorefrontFieldControl;
  label?: string | null;
  hint?: string | null;
  error?: string | null;
  options?: StorefrontSelectOption[];
  placeholder?: string | null;
  // Adds "(optional)" to the label.
  optional?: boolean;
  maxLength?: number | null;
  leadingIcon?: string | null;
}
```

A `StorefrontMoney` with a null `formatted` is "no amount": draw a dash read as "No amount". A negative amount shows `MINUS` before `magnitude`, with a visually hidden "Minus". Post `{ currency }` to the currency switcher's `url` to switch; the server goes back with a toast.

### Catalog and search

`types/catalog.ts`: the catalog, category, tag and search pages, the product grid block and the header search box's suggestions, built by `Inertia\Presenters\Catalog\*`. Guide: [Pages](../usage/pages.md).

| Type | Description |
| --- | --- |
| `StorefrontBreadcrumb` | A breadcrumb; the current page's has no URL. |
| `StorefrontPagination` | Pagination meta for the design system's Inertia pagination component. The URLs keep the listing's query string. |
| `StorefrontListingOption` | A sort or page-size choice. |
| `StorefrontFilterOption` | One option of a filter group, with its facet count. An option the other filters rule out is `disabled` (shown, not hidden), unless it is selected. |
| `StorefrontChoiceFilterGroup` | A single-choice group: category (a tree), tag, or minimum rating. |
| `StorefrontOptionsFilterGroup` | A multi-choice group: one product attribute, or a satellite's options. |
| `StorefrontToggleFilterGroup` | An on/off group: in stock, on sale, or a satellite's toggle (`f[key]=1`). |
| `StorefrontPriceFilterGroup` | The price range group, in minor units snapped to whole currency units. It sets `price_min` and `price_max`. |
| `StorefrontFilterGroup` | A filter group. |
| `StorefrontActiveFilter` | An applied filter, shown as a removable chip. |
| `StorefrontListingState` | A listing's normalized query-string state, defaults left out. |
| `StorefrontCatalogListing` | A product listing (`CatalogListing`): the grid, sorting, paging and filters of the catalog, category and tag pages. Changing the sort, page size or a filter starts over at page 1: build the URL from `urls.base` and `state` without `page`. |
| `StorefrontSearchEmptyState` | Why the search page shows no results. |
| `StorefrontSearchListing` | The search listing (`SearchListing`): the catalog listing plus the term. |
| `StorefrontCatalogHeader` | The catalog page's header. |
| `StorefrontSubcategory` | A sub-category chip. |
| `StorefrontCategoryHeader` | A category page's header. |
| `StorefrontTagHeader` | A tag page's header. |
| `StorefrontProductGrid` | A product grid block (`ProductGridPresenter`): cards without filters or pagination. |
| `StorefrontHighlightPart` | A piece of text, marked when it matches the search term. |
| `StorefrontSearchProductSuggestion` | A product suggestion in the header search box. |
| `StorefrontSearchCategorySuggestion` | A category suggestion in the header search box. |
| `StorefrontHeaderSearchResults` | What the header search box's JSON route (`search.suggest?q=`) answers. A term under two characters is `idle`. |
| `CatalogIndexPageProps` | The catalog page's props (`EcommerceStorefront/Catalog/Index`). |
| `CatalogCategoryShowPageProps` | A category page's props (`EcommerceStorefront/Catalog/CategoryShow`). |
| `CatalogTagShowPageProps` | A tag page's props (`EcommerceStorefront/Catalog/TagShow`). |
| `SearchIndexPageProps` | The search page's props (`EcommerceStorefront/Search/Index`). |

`StorefrontFilterGroupBase` (the `key`, `label` and `param` every filter group has) is not exported; it is shown below because the four group types extend it.

```ts
interface StorefrontBreadcrumb {
  label: string;
  url: string | null;
}

interface StorefrontPagination {
  currentPage: number;
  lastPage: number;
  perPage: number;
  total: number;
  // The first item's number on this page; null when the page is empty.
  from: number | null;
  to: number | null;
  prevUrl: string | null;
  nextUrl: string | null;
}

interface StorefrontListingOption {
  value: string;
  label: string;
}

interface StorefrontFilterOption {
  value: string;
  label: string;
  // Matching products; null when a custom group gives no count.
  count: number | null;
  selected: boolean;
  disabled: boolean;
  // Category options: the depth in the tree, for indenting.
  depth?: number;
  // Attribute options: the swatch's hex color (`#rgb` or `#rrggbb`), or null.
  color?: string | null;
  // Attribute options: the swatch's image URL when it isn't a color, or null.
  image?: string | null;
}

interface StorefrontFilterGroupBase {
  key: string;
  label: string;
  param: string;
}

interface StorefrontChoiceFilterGroup extends StorefrontFilterGroupBase {
  type: 'category' | 'tag' | 'rating';
  options: StorefrontFilterOption[];
}

interface StorefrontOptionsFilterGroup extends StorefrontFilterGroupBase {
  type: 'attribute' | 'custom-options';
  // Attribute groups: the attribute key (the group key is `attr.{key}`).
  attribute?: string;
  options: StorefrontFilterOption[];
}

interface StorefrontToggleFilterGroup extends StorefrontFilterGroupBase {
  type: 'toggle' | 'custom-toggle';
  // Matching products; null when a custom toggle gives no count.
  count: number | null;
  selected: boolean;
  disabled: boolean;
}

interface StorefrontPriceFilterGroup extends StorefrontFilterGroupBase {
  type: 'price';
  min: number;
  max: number;
  step: number;
  currency: string;
  from: number | null;
  to: number | null;
}

type StorefrontFilterGroup =
  | StorefrontChoiceFilterGroup
  | StorefrontOptionsFilterGroup
  | StorefrontToggleFilterGroup
  | StorefrontPriceFilterGroup;

interface StorefrontActiveFilter {
  group: string;
  // The value removed from a multi-value group; null removes the group.
  value: string | null;
  label: string;
  // The listing without this filter, back on page 1.
  removeUrl: string;
}

interface StorefrontListingState {
  q?: string;
  sort?: string;
  per_page?: number;
  category?: string;
  tag?: string;
  price_min?: number;
  price_max?: number;
  price_currency?: string;
  attr?: Record<string, string[]>;
  in_stock?: '1';
  on_sale?: '1';
  rating?: number;
  f?: Record<string, string[] | '1'>;
}

interface StorefrontCatalogListing {
  heading: string | null;
  filterable: boolean;
  products: StorefrontProductCard[];
  total: number;
  pagination: StorefrontPagination;
  sort: string;
  sorts: StorefrontListingOption[];
  perPage: number;
  perPageValues: number[];
  currency: string;
  groups: StorefrontFilterGroup[];
  activeFilters: StorefrontActiveFilter[];
  // Whether any filter is applied (for the "no match" empty state).
  filtered: boolean;
  state: StorefrontListingState;
  urls: {
    // The page's URL without a query string.
    base: string;
    // The listing without any filter.
    clear: string;
  };
  // Where a card's quick add posts, or null when adding to the cart isn't available.
  addToCartUrl: string | null;
}

interface StorefrontSearchEmptyState {
  key: 'idle' | 'no-results' | 'throttled' | 'unavailable';
  // A design-system icon name.
  icon: string;
  title: string;
  description: string;
  tips: string[];
}

interface StorefrontSearchListing extends StorefrontCatalogListing {
  term: string;
  // Whether the provider was searched (false for no term, a failure or throttling).
  searched: boolean;
  // "Did you mean" terms, each with the search URL for it.
  suggestions: Array<{ term: string; url: string }>;
  // "2 results", or empty when nothing was searched.
  resultsLabel: string;
  emptyState: StorefrontSearchEmptyState;
  // The term's validation error ("Search for at most 200 characters."), or null.
  error: string | null;
  // The catalog, for "Browse all products".
  browseUrl: string | null;
}

interface StorefrontCatalogHeader {
  title: string;
  description: string | null;
  breadcrumbs: StorefrontBreadcrumb[];
}

interface StorefrontSubcategory {
  id: number;
  name: string;
  url: string | null;
}

interface StorefrontCategoryHeader {
  id: number;
  name: string;
  url: string | null;
  // The category's description, cleaned HTML (render it as HTML), or null.
  description: string | null;
  // The hero image, sized for its 1200×800 slot.
  image: (StorefrontImage & { width: number; height: number }) | null;
  breadcrumbs: StorefrontBreadcrumb[];
  subcategories: StorefrontSubcategory[];
}

interface StorefrontTagHeader {
  id: number;
  name: string;
  breadcrumbs: StorefrontBreadcrumb[];
}

interface StorefrontProductGrid {
  heading: string | null;
  // Columns at the widest breakpoint, 2–6.
  columns: number;
  currency: string;
  showPrice: boolean;
  showRating: boolean;
  showAddToCart: boolean;
  products: StorefrontProductCard[];
  addToCartUrl: string | null;
}

interface StorefrontHighlightPart {
  text: string;
  match: boolean;
}

interface StorefrontSearchProductSuggestion {
  id: number;
  name: string;
  parts: StorefrontHighlightPart[];
  category: string | null;
  url: string | null;
  image: Pick<StorefrontImage, 'url' | 'srcset' | 'alt'> | null;
  price: StorefrontPrice;
}

interface StorefrontSearchCategorySuggestion {
  id: number;
  name: string;
  parts: StorefrontHighlightPart[];
  url: string | null;
}

interface StorefrontHeaderSearchResults {
  term: string;
  state: 'idle' | 'results' | 'throttled' | 'failed';
  error: string | null;
  products: StorefrontSearchProductSuggestion[];
  categories: StorefrontSearchCategorySuggestion[];
  // All matches, for "See all N results".
  total: number;
  searchUrl: string | null;
  // The search page for the term; null when there is nothing to see.
  allUrl: string | null;
}

type CatalogIndexPageProps = StorefrontPageProps<{
  header: StorefrontCatalogHeader;
  listing: StorefrontCatalogListing;
}>;

type CatalogCategoryShowPageProps = StorefrontPageProps<{
  category: StorefrontCategoryHeader;
  listing: StorefrontCatalogListing;
}>;

type CatalogTagShowPageProps = StorefrontPageProps<{
  tag: StorefrontTagHeader;
  listing: StorefrontCatalogListing;
}>;

type SearchIndexPageProps = StorefrontPageProps<{
  listing: StorefrontSearchListing;
}>;
```

Changing the sort, page size or a filter starts over at page 1: build the URL from `listing.urls.base` and `listing.state`, without `page`. A filter option the other filters rule out is `disabled` (shown, not hidden), unless it is selected. The header search box asks `search.suggest?q=` and gets a `StorefrontHeaderSearchResults`; a term under two characters is `idle`.

### Product

`types/product.ts`: the product page and its purchase forms, reviews, related products and recently viewed row, built by `Inertia\Presenters\ProductPagePresenter` and the `Forms\*` purchase forms.

| Type | Description |
| --- | --- |
| `StorefrontBackInStock` | The "Notify me" signup a sold-out product offers in place of the button. |
| `StorefrontPurchaseFormBase` | The props every purchase form receives. |
| `StorefrontSimpleFormProps` | The simple form: no props of its own. |
| `StorefrontVariationOption` | One choice of a variation group. |
| `StorefrontVariationGroup` | One variation group (an attribute). |
| `StorefrontVariantRow` | One variant in the matrix the client derives availability from. |
| `StorefrontVariableFormProps` | The variable form. Submit `selected` (attribute id => value id) and `variant_id`; a missing choice fails on `selected.{attribute id}`, a blocked variant on `variant`. Post `selected` and the `changed` group to `optionsUrl` to redraw. |
| `StorefrontGroupedRow` | One row of the grouped form. |
| `StorefrontGroupedFormProps` | The grouped form. Submit `quantities` (row id => quantity); errors land on `quantities` or `quantities.{id}`. |
| `StorefrontBundledFormProps` | The bundled form. `total` and `saving` are for one set; multiply by the quantity. |
| `StorefrontDigitalFormProps` | The digital form. Submit `license_type` when `licenseTypes` isn't empty. |
| `StorefrontOptionChoice` | A choice of an options-form field. |
| `StorefrontOptionFieldType` | The kinds of options-form field. |
| `StorefrontOptionField` | One visible options-form field. |
| `StorefrontOptionsFormProps` | The options form (a product type's storefront options). When `reactive`, post `{ options }` to `optionsUrl` on change and redraw from the returned `props`. |
| `StorefrontPurchaseFormProps` | Any core purchase form's props. |
| `StorefrontPurchaseForm` | The purchase form to render: the `productForms` registry key and its props. |
| `StorefrontPurchaseFormRedraw` | The JSON the purchase form's options route (`product.options`) returns. |
| `StorefrontReview` | One review. |
| `StorefrontProductReviews` | The reviews section's props. Filter with `?review-rating=`, page with `?reviews-page=`; post the form (`rating`, `title`, `body`, and for guests `author_name`, `author_email`, plus the empty honeypot field) to `submitUrl`. A refusal lands on `review`. |
| `StorefrontRelatedProducts` | One kind of related-product suggestion. |
| `StorefrontRecentlyViewed` | The recently viewed row (GET `recently-viewed`). |
| `StorefrontProductSection` | A section below the summary: a `productSections` registry key and its props. The `reviews` section's props are `StorefrontProductReviews`; a `related-products` section fills from `relatedProducts[key]`. |
| `ProductShowProps` | The product page's props. |
| `ProductShowPageProps` | The product page's props, with the shared ones. |

```ts
interface StorefrontBackInStock {
  // "This product is sold out" or "This option is sold out".
  title: string;
  // The signed-in shopper's email, or empty.
  email: string;
  // True when the email is the signed-in shopper's own (read-only).
  emailLocked: boolean;
  // POST `{ email, variant_id?, selected? }` here.
  url: string;
  // The sold-out variant the signup is for.
  variantId: number | null;
}

interface StorefrontPurchaseFormBase {
  productId: number;
  // POST the form's fields here (`quantity`, plus the form's own).
  addUrl: string;
  // POST the form's state here to redraw (the options form's `options`; the variable form's `selected` and the `changed` group): returns `StorefrontPurchaseFormRedraw`.
  optionsUrl: string;
  // False for the grouped form, which has a quantity per row.
  showQuantity: boolean;
  // The starting quantity.
  quantity: number;
  // The most one line may hold.
  maxQuantity: number;
  canAdd: boolean;
  // Why the button is disabled, shown beside it.
  blockedReason: string | null;
  // One unit's price; the button shows it times the quantity. Null hides the line price.
  unitPrice: StorefrontMoney | null;
  // Client component keys from the `addToCartActions` registry.
  actions: string[];
  // The signup that replaces the quantity and button, or null.
  backInStock: StorefrontBackInStock | null;
}

type StorefrontSimpleFormProps = StorefrontPurchaseFormBase;

interface StorefrontVariationOption {
  // The attribute value id, as a string.
  value: string;
  label: string;
  // A color or image for the swatch.
  swatch: string | null;
  selected: boolean;
  disabled: boolean;
  // Sold out but priced: struck through.
  soldOut: boolean;
  // Why it isn't available ("Out of stock", "Not available with your other choices").
  reason: string | null;
}

interface StorefrontVariationGroup {
  // The attribute id.
  id: number;
  label: string;
  options: StorefrontVariationOption[];
  // Swatches, or a select past `product.variation_select_after` values.
  control: 'swatches' | 'select';
  // "Select a size".
  placeholder: string;
}

interface StorefrontVariantRow {
  variantId: number;
  attributeValueIds: number[];
  // In stock and priced.
  available: boolean;
  priced: boolean;
}

interface StorefrontVariableFormProps extends StorefrontPurchaseFormBase {
  groups: StorefrontVariationGroup[];
  // Attribute id => value id.
  selected: Record<string, number>;
  // The variant the selection matches; put it in the URL as `?variant=`.
  variantId: number | null;
  matrix: StorefrontVariantRow[];
  // Sold-out choices stay selectable so the shopper can reach "Notify me".
  soldOutSelectable: boolean;
  // Attribute id => "Choose a size to add this to your cart."
  missingChoice: Record<string, string>;
  // "Size cleared: not available with Blue.", after a redraw that cleared a choice.
  selectionNotice: string | null;
}

interface StorefrontGroupedRow {
  // The row id; submit `quantities[{id}]`.
  id: number;
  name: string;
  price: StorefrontPrice;
  // For the running total; null for a range price.
  unitPrice: StorefrontMoney | null;
  stock: StorefrontStockStatus;
  // In stock and priced; otherwise show a dash for the quantity.
  buyable: boolean;
}

interface StorefrontGroupedFormProps extends StorefrontPurchaseFormBase {
  rows: StorefrontGroupedRow[];
}

interface StorefrontBundledFormProps extends StorefrontPurchaseFormBase {
  items: Array<{ id: number; name: string; quantity: number }>;
  total: StorefrontMoney | null;
  saving: StorefrontMoney | null;
}

interface StorefrontDigitalFormProps extends StorefrontPurchaseFormBase {
  notes: string[];
  licenseTypes: Array<{ value: string; label: string }>;
  // Preselected when there is only one.
  licenseType: string;
}

interface StorefrontOptionChoice {
  value: string;
  label: string;
  hint: string | null;
  // "+$15.00", in the shopper's currency only.
  delta: string | null;
  image: Pick<StorefrontImage, 'url' | 'srcset' | 'alt'> | null;
  // A hex color or an image URL.
  swatch: string | null;
  disabled: boolean;
  // Why another choice rules it out.
  reason: string | null;
}

type StorefrontOptionFieldType =
  'text' | 'textarea' | 'number' | 'quantity' | 'select' | 'radio' | 'swatch' | 'checkbox' | 'info';

interface StorefrontOptionField {
  type: StorefrontOptionFieldType;
  // Dot notation; submit it as `options.{name}`.
  name: string;
  id: string;
  label: string;
  options: StorefrontOptionChoice[];
  required: boolean;
  default: unknown;
  help: string | null;
  meta: Record<string, unknown>;
  // The character limit of a text field (counted in code points).
  maxLength: number | null;
  visibleWhen: Array<{ field: string; in: string[] }>;
  // Chosen value => field => values it disables.
  disables: Record<string, Record<string, string[]>>;
  // A radio drawn as choice cards.
  cards: boolean;
}

interface StorefrontOptionsFormProps extends StorefrontPurchaseFormBase {
  // The visible fields.
  fields: StorefrontOptionField[];
  // The current values (defaults first), keyed like the field names.
  values: Record<string, unknown>;
  // Every quantity field adds its own line; there is no shared quantity.
  separately: boolean;
  reactive: boolean;
  showsQuote: boolean;
  // The engine's quote for one unit with these options.
  quotedPrice: string | null;
}

type StorefrontPurchaseFormProps =
  | StorefrontSimpleFormProps
  | StorefrontVariableFormProps
  | StorefrontGroupedFormProps
  | StorefrontBundledFormProps
  | StorefrontDigitalFormProps
  | StorefrontOptionsFormProps;

interface StorefrontPurchaseForm<TProps = StorefrontPurchaseFormProps> {
  component: string;
  props: TProps;
}

type StorefrontPurchaseFormRedraw = StorefrontPurchaseForm;

interface StorefrontReview {
  id: number;
  rating: number;
  title: string | null;
  body: string | null;
  author: string;
  verifiedPurchase: boolean;
  // ISO 8601.
  date: string | null;
  // The date in the shopper's locale.
  dateLabel: string | null;
}

interface StorefrontProductReviews {
  // 5 stars first.
  histogram: Array<{ stars: number; count: number; percent: number }>;
  total: number;
  average: number;
  summary: StorefrontRatingSummary;
  ratingFilter: number | null;
  reviews: StorefrontReview[];
  pagination: {
    currentPage: number;
    lastPage: number;
    perPage: number;
    total: number;
    pageName: string;
  };
  canReview: boolean;
  // Why the shopper can't review.
  reason: string | null;
  // The host's sign-in page, for guests.
  loginUrl: string | null;
  guest: boolean;
  // The name of the hidden field that must stay empty.
  honeypotName: string;
  submitUrl: string;
}

interface StorefrontRelatedProducts {
  type: 'upsell' | 'related' | 'cross_sell';
  title: string;
  columns: number;
  products: StorefrontProductCard[];
}

interface StorefrontRecentlyViewed {
  title: string;
  columns: number;
  products: Array<Pick<StorefrontProductCard, 'id' | 'name' | 'url' | 'image' | 'price'>>;
}

interface StorefrontProductSection {
  key: string;
  component: string;
  props: Record<string, unknown>;
}

interface ProductShowProps {
  product: {
    id: number;
    name: string;
    slug: string;
    url: string;
    sku: string | null;
    rating: StorefrontRatingSummary;
  };
  // The variant from `?variant=`; reload with it to follow the choice.
  variantId: number | null;
  gallery: StorefrontGallery;
  price: StorefrontPrice;
  stock: StorefrontStockStatus;
  // Safe HTML.
  shortDescription: string | null;
  // Safe HTML.
  description: string | null;
  specifications: Array<{ label: string; value: string }>;
  // Safe HTML.
  shippingReturns: string | null;
  category: { id: number; name: string; url: string | null } | null;
  breadcrumbs: Array<{ label: string; url: string | null }>;
  highlights: Array<{ icon: string; title: string; description: string | null }>;
  // Null: "This product can't be purchased online".
  form: StorefrontPurchaseForm | null;
  // The sold-out notice's `productSections` key, or null.
  soldOut: { component: string } | null;
  sections: StorefrontProductSection[];
  // Deferred (group `related`): suggestions by section key.
  relatedProducts?: Record<string, StorefrontRelatedProducts>;
  // What the previous request did.
  feedback: {
    // Open the cart drawer (`cart.after_add` is `drawer`).
    openCart: boolean;
    // "Added to your cart.", for a live region.
    announcement: string | null;
    notifySubscribed: boolean;
    reviewSubmitted: { published: boolean } | null;
  };
}

type ProductShowPageProps = StorefrontPageProps<ProductShowProps>;
```

Every purchase form posts its fields (`quantity` plus its own) to `addUrl`. To redraw it after a change, post its state to `optionsUrl` (the options form's `options`, or the variable form's `selected` and the `changed` group); the `product.options` route answers a `StorefrontPurchaseFormRedraw`. `relatedProducts` is deferred (group `related`), so it arrives after the first render.

### Cart

`types/cart.ts`: the cart page, the cart drawer and the cart merge prompt, built by `Inertia\Presenters\CartPresenter`, `CartPagePresenter`, `CartDrawerPresenter` and `CartMergePresenter`. The checkout's order summary and the Cart Contents block reuse `StorefrontCartSummary`. Guide: [Cart](../usage/cart.md).

| Type | Description |
| --- | --- |
| `StorefrontCartLineImage` | A cart line's thumbnail. |
| `StorefrontCartLine` | A cart line. Its quantity is changed with PATCH `cart.lines.update` (`{ quantity }`, 0 removes it) and it is removed with DELETE `cart.lines.destroy`; a refusal comes back as the `quantities.{id}` error. |
| `StorefrontCartShippingState` | How shipping shows in the totals: `none` when nothing ships, `free` from a promotion, `chosen` for an estimate the shopper picked, else `checkout` ("Calculated at checkout"). |
| `StorefrontCartTotals` | A cart's totals. |
| `StorefrontCheckoutBlocked` | Why checkout is blocked: `short` ("Lower the quantities marked to check out.") or `unsellable` ("Remove the items that can't be bought to check out."); null when it isn't. |
| `StorefrontCartSummary` | A cart's lines and totals (`CartPresenter::summary()`). |
| `StorefrontCartFeedback` | What the previous cart change did, for the live region and focus. |
| `StorefrontFreeShipping` | The cart drawer's free-shipping meter. |
| `StorefrontCartDrawer` | The cart drawer's contents: the top-level `ecommerceStorefrontCart` prop. It is optional: ask for it with a partial reload, `only: ['ecommerceStorefront', 'ecommerceStorefrontCart']`, when the drawer opens and with every change made in it. It comes with the page right after an add when `ecommerceStorefront.cart.open` is true. |
| `StorefrontShippingRate` | A shipping rate quoted by POST `cart.shipping-rates` (JSON). |
| `StorefrontShippingQuote` | POST `cart.shipping-rates`'s answer (`{ country, region?, postcode? }`; 422 with `errors.country\|region\|rate`, 429 when throttled with `rates: null` and the throttle `toasts`). Choose a rate with POST `cart.shipping` (the destination plus `rate`). |
| `StorefrontCartEstimate` | The cart page's shipping estimate: the destination and rate chosen earlier, and the country's address format. |
| `StorefrontCartSection` | A section below the cart: a `cartSections` registry key and its props. A `related-products` section fills from `relatedProducts[key]`. |
| `CartIndexProps` | The cart page's props. Coupons: POST `cart.coupon` / DELETE `cart.coupon.destroy` with `{ code }` (error `code`). |
| `CartIndexPageProps` | The cart page's props, with the shared ones. |
| `StorefrontCartMerge` | The cart merge prompt (`ecommerceStorefront.cartMerge`): an alertdialog Escape and the backdrop can't dismiss. Each choice posts its `value` as `resolution` to `url`; the primary (`solid`) choice is last and focused first. |

```ts
interface StorefrontCartLineImage {
  url: string;
  srcset: string | null;
  alt: string;
}

interface StorefrontCartLine {
  id: number;
  name: string;
  // The product page; null once the product is no longer shown.
  url: string | null;
  image: StorefrontCartLineImage | null;
  // "Label: Value" texts summarizing the line's options, joined with " · ".
  options: string[];
  quantity: number;
  // The most one line may hold.
  maxQuantity: number;
  unit: StorefrontMoney;
  total: StorefrontMoney;
  // A free gift from a promotion: "Free", no stepper.
  free: boolean;
  // Why the line can't be bought, or null when it can.
  unsellable: string | null;
  // The line only asks for more than the stock left: keep the stepper so it can be lowered.
  short: boolean;
}

type StorefrontCartShippingState = 'none' | 'free' | 'chosen' | 'checkout';

interface StorefrontCartTotals {
  currency: string;
  subtotal: StorefrontMoney;
  // Each promotion's discount.
  discounts: Array<{ label: string; amount: StorefrontMoney; freeShipping: boolean }>;
  discount: StorefrontMoney;
  shipping: {
    state: StorefrontCartShippingState;
    // The chosen rate's label.
    label: string | null;
    amount: StorefrontMoney;
  };
  tax: {
    amount: StorefrontMoney;
    // "Tax (estimated)" until the engine knows a destination.
    estimated: boolean;
    // Prices include tax.
    inclusive: boolean;
  };
  total: StorefrontMoney;
}

type StorefrontCheckoutBlocked = 'short' | 'unsellable' | null;

interface StorefrontCartSummary {
  lines: StorefrontCartLine[];
  // Units, not lines.
  count: number;
  // Null for an empty cart.
  totals: StorefrontCartTotals | null;
  // The applied coupon code.
  coupon: string | null;
  requiresShipping: boolean;
  checkoutBlocked: StorefrontCheckoutBlocked;
}

interface StorefrontCartFeedback {
  // "Cart updated. Total: $30.00.", for a polite live region.
  announcement: string | null;
  // The line just removed; `undoable` offers "Undo" (POST `cart.undo`).
  removedLine: { name: string; undoable: boolean } | null;
  // The line "Undo" brought back, to move focus to.
  restoredLineId: number | null;
}

interface StorefrontFreeShipping {
  unlocked: boolean;
  // "Add :amount more for free shipping", formatted; null once unlocked.
  remaining: string | null;
  // 0–100.
  percent: number;
}

interface StorefrontCartDrawer extends StorefrontCartSummary {
  freeShipping: StorefrontFreeShipping | null;
  urls: { cart: string | null; checkout: string | null; catalog: string | null };
  feedback: StorefrontCartFeedback;
}

interface StorefrontShippingRate {
  id: string;
  label: string;
  amount: StorefrontMoney;
}

interface StorefrontShippingQuote {
  rates: StorefrontShippingRate[] | null;
  announcement: string;
  // The throttle toast, on a 429 answer only.
  toasts?: StorefrontToast[];
}

interface StorefrontCartEstimate {
  country: string;
  region: string;
  postcode: string;
  selectedRate: string | null;
  format: StorefrontAddressFormat;
}

interface StorefrontCartSection {
  key: string;
  component: string;
  props: Record<string, unknown>;
}

interface CartIndexProps {
  cart: StorefrontCartSummary;
  // Show "Your cart" with the item count.
  showTitle: boolean;
  showCoupon: boolean;
  // Null when nothing in the cart ships.
  estimate: StorefrontCartEstimate | null;
  countries: StorefrontSelectOption[];
  urls: { catalog: string | null; checkout: string | null };
  sections: StorefrontCartSection[];
  // Deferred (group `related`): suggestions by section key.
  relatedProducts?: Record<string, StorefrontRelatedProducts>;
  feedback: StorefrontCartFeedback;
}

type CartIndexPageProps = StorefrontPageProps<CartIndexProps> & {
  ecommerceStorefrontCart?: StorefrontCartDrawer;
};

interface StorefrontCartMerge {
  guestCurrency: string;
  accountCurrency: string;
  url: string;
  choices: Array<{
    value: 'cancel_merge' | 'switch_to_account_currency' | 'keep_guest_currency';
    label: string;
    variant: 'ghost' | 'outline' | 'solid';
  }>;
}
```

A line's quantity is changed with `PATCH cart.lines.update` (`{ quantity }`, 0 removes it) and it is removed with `DELETE cart.lines.destroy`; a refusal comes back as the `quantities.{id}` error. Coupons post `{ code }` to `cart.coupon` and are removed with `DELETE cart.coupon.destroy` (error `code`). The shipping estimate posts `{ country, region?, postcode? }` to `cart.shipping-rates` and gets a `StorefrontShippingQuote` as JSON (422 with `errors.country`, `errors.region` or `errors.rate`; 429 with `rates: null` and the throttle `toasts`); choose a rate with `POST cart.shipping`. See [Routes](routes.md).

### Checkout

`types/checkout.ts`: the checkout page and the payment-driver contract, built by `Inertia\Presenters\CheckoutPagePresenter` from `Support\CheckoutFlow`. Every step posts to its route in `urls` and is redirected back to the checkout on the step to show next (`?step=`), with the step's errors in the shared `errors` prop and the live-region message in `status.announcement`. Guides: [Checkout](../checkout.md) and [Payment drivers](../checkout/payment-drivers.md).

| Type | Description |
| --- | --- |
| `StorefrontCheckoutLayout` | `multi_step` (a progress bar and one open step) or `single_page` (every section, the ones after an unfinished step disabled). |
| `StorefrontCheckoutCoreStep` | A core step key; satellites add their own (`ap.ecommerceStorefrontInertia.checkout.steps`). |
| `StorefrontCheckoutStep` | One checkout step. |
| `StorefrontCheckoutStatus` | What the page says above the steps. |
| `StorefrontCheckoutForms` | What the step forms start from. |
| `StorefrontCheckoutSavedAddress` | A saved address the shopper can pick (signed-in shoppers); the last is "Use a new address" (`id: 'new'`, `address: null`). |
| `StorefrontCheckoutAddressStep` | The address step. Posts `{ shipping, billing, billing_same_as_shipping, saved_shipping, saved_billing, save_to_address_book }` to `urls.address`; errors are keyed `shipping.city`, `billing.postal_code`, … or `address` for the engine's refusal. |
| `StorefrontCheckoutRate` | A quoted shipping rate. |
| `StorefrontCheckoutShippingStep` | The shipping step. Choosing a rate posts `{ rate }` to `urls.shippingRate` (applied straight away, the totals update); continuing posts it to `urls.shipping`. Errors are keyed `rate`. |
| `StorefrontCheckoutReviewStep` | The review step. Posts `{ note, accept_terms, create_account, password }` to `urls.review`; errors are keyed `note`, `accept_terms`, `password`, or `review` (a step before it isn't done). The password is never sent back. |
| `StorefrontCheckoutPaymentMethod` | A payment method card. |
| `StorefrontPaymentSetup` | The payment session the payment driver renders. |
| `StorefrontCheckoutPaymentStep` | The payment step: the last step, where confirming the payment places the order. |
| `StorefrontCheckoutPlacement` | An order placed whose payment isn't finished (the bank asked to confirm it, or it was declined): the payment step shows its payment again. |
| `StorefrontCheckoutUrls` | Where the checkout posts, and the pages it links to (null when a route isn't registered). |
| `CheckoutIndexProps` | Props of `EcommerceStorefront/Checkout/Index`. |
| `PaymentDriverResult` | What a payment driver reports when the shopper pays. - `confirmed`: the provider confirmed the payment session `reference`; the storefront posts it to `urls.paymentConfirmed` with the token, and the server checks it with the gateway and places the order. - `redirect`: leave for the provider's page (`url`); it comes back to `urls.return`. - `failed`: the payment didn't go through; `message` is shown as plain text and the storefront posts to `urls.paymentFailed`. |
| `PaymentDriverContext` | What the storefront gives a payment driver when it mounts it. |
| `PaymentDriver` | The contract a payment driver implements, in either stack. The React or Vue component registered under the driver's key in the `paymentDrivers` registry wraps it: it calls `mount()` once its element is in the page, `confirm()` when the shopper presses pay, and shows `error()`'s message. ```ts const driver: PaymentDriver<{ redirectUrl: string \| null }> = { mount: () => undefined, confirm: async ({ payment }) => payment.props.redirectUrl ? { status: 'redirect', url: payment.props.redirectUrl } : { status: 'failed', message: __("This payment method isn't available.") }, }; ``` |
| `RedirectPaymentDriverProps` | Props of the core `redirect` driver. |
| `StripePaymentElementDriverProps` | Props of the core `stripe-payment-element` driver: what Stripe.js (`@stripe/stripe-js`'s `loadStripe()`) needs to mount the Payment Element. No card data passes through the server. |

```ts
type StorefrontCheckoutLayout = 'multi_step' | 'single_page';

type StorefrontCheckoutCoreStep = 'contact' | 'address' | 'shipping' | 'review' | 'payment';

interface StorefrontCheckoutStep {
  key: StorefrontCheckoutCoreStep | (string & {});
  label: string;
  // A satellite step's client `checkoutSteps` registry key; null for core steps.
  component: string | null;
  // 1-based position.
  number: number;
  complete: boolean;
  current: boolean;
  // Every step before it is done, so it can be opened (`?step=`).
  reachable: boolean;
  // Where a satellite step posts once the shopper has done it; null for core steps.
  completeUrl: string | null;
}

interface StorefrontCheckoutStatus {
  // Why checkout can't be shown (no cart page to send the shopper back to).
  unavailable: string | null;
  // Guest checkout is off: show sign in / register (`urls.login`, `urls.register`) instead of the steps.
  signInRequired: boolean;
  // Guests fill in checkout but must sign in or register before paying.
  needsAccount: boolean;
  isGuest: boolean;
  // The order number, when the order was placed and there is no confirmation page.
  placedOrder: string | null;
  // One message per line starting checkout had to reduce or remove.
  adjustments: string[];
  // For a polite live region ("Step 2 of 5: Address", "Shipping updated. Total: $35.00.").
  announcement: string | null;
}

interface StorefrontCheckoutForms {
  email: string;
  marketingConsent: boolean;
  shipping: StorefrontAddressValues;
  billing: StorefrontAddressValues;
  billingSameAsShipping: boolean;
  // A saved address id, or `new`.
  savedShipping: string;
  savedBilling: string;
  // The chosen shipping rate id.
  rate: string;
  // The chosen gateway key.
  gateway: string;
  note: string;
  acceptTerms: boolean;
  createAccount: boolean;
}

interface StorefrontCheckoutSavedAddress {
  id: string;
  name: string;
  hint: string | null;
  // The address's fields, to fill the form with; the server reads the saved address itself.
  address: StorefrontAddressValues | null;
}

interface StorefrontCheckoutAddressStep {
  // False for carts that don't ship: the step asks only for a billing address.
  ships: boolean;
  savedAddresses: StorefrontCheckoutSavedAddress[];
  // A signed-in shopper may save a new address to their address book.
  canSave: boolean;
  // The forms for the countries in `forms`; ask `urls.addressFormat` when the country changes.
  shippingForm: StorefrontAddressForm | null;
  billingForm: StorefrontAddressForm | null;
}

interface StorefrontCheckoutRate {
  id: string;
  label: string;
  amount: StorefrontMoney;
  // "3–5 business days".
  estimate: string | null;
}

interface StorefrontCheckoutShippingStep {
  // Null until quoted (the step isn't open); empty when nothing ships to the address.
  rates: StorefrontCheckoutRate[] | null;
  // Why the shopper has to choose a rate again.
  notice: string | null;
  // The rate on the cart. `amount` is the rate's own price in minor units; the totals show what is charged (zero under free shipping).
  chosen: { id: string; label: string; amount: number; currency: string } | null;
}

interface StorefrontCheckoutReviewStep {
  // Show the terms checkbox, linking here; null for none.
  termsUrl: string | null;
  // A guest may ask for an account with the order.
  offersAccount: boolean;
  noteMaxLength: number;
  // What the finished review shows under its title; null before review.
  summary: { terms: boolean; account: boolean; note: boolean } | null;
}

interface StorefrontCheckoutPaymentMethod {
  // The gateway key; choosing it posts `{ gateway }` to `urls.gateway`.
  key: string;
  label: string;
  // From `ap.ecommerceStorefrontInertia.checkout.paymentMethod`.
  description: string | null;
  icon: string | null;
}

interface StorefrontPaymentSetup<TProps extends object = Record<string, unknown>> {
  // The gateway key.
  gateway: string;
  // The gateway's name ("Pay with …").
  label: string;
  // The payment session's reference: what the driver reports confirmed.
  reference: string;
  // The driver the gateway's client config names.
  driver: string;
  // The client `paymentDrivers` registry key to render.
  component: string;
  // The driver's props (the PHP registry's props callable, or the gateway's client config).
  props: TProps;
}

interface StorefrontCheckoutPaymentStep {
  // False for a free order: show "Place order" (POST `urls.place` with `{ token }`).
  required: boolean;
  methods: StorefrontCheckoutPaymentMethod[];
  // The driver to render; null until a gateway is chosen, or when the payment can't be set up.
  setup: StorefrontPaymentSetup | null;
  // The one-time token placing the order carries (`payment.confirmed` and `place`).
  token: string | null;
  // The payment is confirmed: show "Place order" instead of the driver.
  confirmed: boolean;
  // A payment arrived that can't place the order: tell the shopper not to pay again.
  stranded: { title: string; message: string } | null;
  // What happened to a placed order's payment, above the driver.
  problem: string | null;
  gatewayLabel: string | null;
}

interface StorefrontCheckoutPlacement {
  number: string;
  order: StorefrontOrderDetails | null;
}

interface StorefrontCheckoutUrls {
  checkout: string | null;
  contact: string | null;
  address: string | null;
  shippingRate: string | null;
  shipping: string | null;
  review: string | null;
  gateway: string | null;
  paymentConfirmed: string | null;
  paymentFailed: string | null;
  paymentPayable: string | null;
  place: string | null;
  return: string | null;
  addressFormat: string | null;
  cart: string | null;
  login: string | null;
  register: string | null;
}

type CheckoutIndexProps = StorefrontPageProps<{
  layout: StorefrontCheckoutLayout;
  // The open step (multi-step) or the one to focus (single page).
  step: string;
  // The open step's number, for the progress bar.
  progress: number;
  steps: StorefrontCheckoutStep[];
  status: StorefrontCheckoutStatus;
  // Null when the steps aren't shown (sign-in required, placed, unavailable).
  forms: StorefrontCheckoutForms | null;
  address: StorefrontCheckoutAddressStep;
  shipping: StorefrontCheckoutShippingStep;
  review: StorefrontCheckoutReviewStep;
  payment: StorefrontCheckoutPaymentStep;
  placement: StorefrontCheckoutPlacement | null;
  // The order summary; null for a placed order (see `placement.order`).
  summary: StorefrontCartSummary | null;
  // Problems setting the open step up (rates that couldn't be quoted, a gateway that can't be shown), keyed like `errors`.
  problems: Record<string, string>;
  // Readable names of the error keys, for the error summary.
  errorLabels: Record<string, string>;
  urls: StorefrontCheckoutUrls;
}>;

type PaymentDriverResult =
  | { status: 'confirmed'; reference: string }
  | { status: 'redirect'; url: string }
  | { status: 'failed'; message: string };

interface PaymentDriverContext<TProps extends object = Record<string, unknown>> {
  // The session to pay and the driver's props.
  payment: StorefrontPaymentSetup<TProps>;
  // Where Stripe-style redirects come back to (`urls.return`).
  returnUrl: string | null;
  // Asks the server whether the session still pays for the order (POST `urls.paymentPayable`), so a total changed in another tab isn't charged. Resolves false when it doesn't; the storefront reloads the payment step.
  stillPayable(): Promise<boolean>;
}

interface PaymentDriver<TProps extends object = Record<string, unknown>> {
  // Sets the provider's UI up in `element` (Stripe's Payment Element mounts here).
  mount(element: HTMLElement | null, context: PaymentDriverContext<TProps>): void | Promise<void>;
  // Takes the payment; resolves how it went.
  confirm(context: PaymentDriverContext<TProps>): Promise<PaymentDriverResult>;
  // Shows a failure the storefront learned of (a refusal from the server).
  error?(message: string): void;
  // Tears the provider's UI down.
  unmount?(): void;
}

interface RedirectPaymentDriverProps {
  // The provider's page; null when missing or not http(s): the method isn't available.
  redirectUrl: string | null;
}

interface StripePaymentElementDriverProps {
  // False without a publishable key or client secret: the method isn't available.
  available: boolean;
  publishableKey: string;
  clientSecret: string;
  // `auto` unless the gateway names one.
  locale: string;
  appearance: Record<string, unknown>;
  // Stripe's `return_url` for payment methods that redirect.
  returnUrl: string | null;
}
```

`shipping.chosen.amount` is the rate's own price in minor units, not what is charged: the totals show the charge, which is zero under free shipping. The step forms post these fields, with errors keyed the same way:

| Step | Posts to | Fields | Error keys |
| --- | --- | --- | --- |
| Contact | `urls.contact` | `email`, `marketing_consent` | `email` |
| Address | `urls.address` | `shipping`, `billing`, `billing_same_as_shipping`, `saved_shipping`, `saved_billing`, `save_to_address_book` | `shipping.city`, `billing.postal_code`, … or `address` |
| Shipping | `urls.shippingRate` (apply now), `urls.shipping` (continue) | `rate` | `rate` |
| Review | `urls.review` | `note`, `accept_terms`, `create_account`, `password` | `note`, `accept_terms`, `password` or `review` |
| Payment method | `urls.gateway` | `gateway` | `gateway` |

A free order (`payment.required` false) is placed by posting `{ token }` to `urls.place`.

A payment driver implements `PaymentDriver`. The component registered under the driver's key in the `paymentDrivers` registry wraps it: it calls `mount()` once its element is in the page, `confirm()` when the shopper pays, and shows `error()`'s message. On `confirmed`, the storefront posts the `reference` with the token to `urls.paymentConfirmed` and the server checks it with the gateway and places the order. On `redirect`, the shopper leaves for `url` and comes back to `urls.return`. On `failed`, `message` is shown as plain text and the storefront posts to `urls.paymentFailed`. `stillPayable()` posts to `urls.paymentPayable` so a total changed in another tab isn't charged.

```ts
import { __, type PaymentDriver } from '@artisanpack-ui/ecommerce-storefront-core';

const driver: PaymentDriver<{ redirectUrl: string | null }> = {
  mount: () => undefined,
  confirm: async ({ payment }) =>
    payment.props.redirectUrl
      ? { status: 'redirect', url: payment.props.redirectUrl }
      : { status: 'failed', message: __("This payment method isn't available.") },
};
```

### Orders

`types/order.ts`: the confirmation page, the guest order lookup and one order's page (the account order detail, or the read-only guest order view a signed link opens), built by `Inertia\Presenters\OrderPresenter` and `OrderShowPresenter`. Guide: [Orders](../usage/orders.md).

| Type | Description |
| --- | --- |
| `StorefrontOrderStatusColor` | The design-system color of an order status's soft badge. |
| `StorefrontOrderStatus` | An order's status badge. The label goes through the `ap.ecommerceStorefrontInertia.order.statusLabel` filter. |
| `StorefrontOrderLine` | One line of a placed order. |
| `StorefrontOrderDownload` | A digital download an order unlocked. |
| `StorefrontOrderTotals` | An order's totals. Discounts are positive amounts, printed with a minus. |
| `StorefrontOrderDetails` | What the shared order-details block draws. |
| `StorefrontShipmentStep` | One step of a shipment's progress. |
| `StorefrontOrderShipment` | A shipment of an order. |
| `StorefrontOrderRefund` | A refund that went through or is on its way. |
| `StorefrontOrderNote` | A note the store shared with the shopper. |
| `StorefrontOrderRow` | An order as a row in a list (the account dashboard and order history). |
| `OrderConfirmationProps` | The confirmation page's props. |
| `OrderConfirmationPageProps` | The confirmation page's props, with the shared ones. |
| `OrderLookupProps` | The guest order lookup's props. Post `email` and `order_number` to `findUrl`; validation errors land on those fields. |
| `OrderLookupPageProps` | The guest order lookup's props, with the shared ones. |
| `AccountOrderShowProps` | One order's page: the account order detail, or (read only) the guest order view a signed link opens. |
| `AccountOrderShowPageProps` | The order page's props, with the shared ones. |

```ts
type StorefrontOrderStatusColor = 'info' | 'success' | 'warning' | 'error' | 'neutral';

interface StorefrontOrderStatus {
  // The engine's system status, such as `processing`.
  key: string;
  label: string;
  color: StorefrontOrderStatusColor;
  // The icon at the badge's start, so the status doesn't rest on color.
  icon: string;
}

interface StorefrontOrderLine {
  id: number;
  name: string;
  variant: string | null;
  // "Label: Value" texts recorded when the order was placed; show `variant` when empty.
  options: string[];
  sku: string | null;
  quantity: number;
  unit: StorefrontMoney;
  // Unit × quantity, before discounts.
  total: StorefrontMoney;
  // A free gift a promotion added: price it "Free".
  free: boolean;
  // Null once the product is gone.
  productId: number | null;
  // The variant's image, else the product's; null shows a placeholder.
  image: StorefrontImage | null;
}

interface StorefrontOrderDownload {
  id: number;
  name: string;
  // Downloads left; null for unlimited.
  remaining: number | null;
  // "Available until" date, formatted; null when it doesn't expire.
  expires: string | null;
}

interface StorefrontOrderTotals {
  currency: string;
  subtotal: StorefrontMoney;
  discounts: Array<{ label: string; amount: StorefrontMoney; freeShipping: boolean }>;
  discount: StorefrontMoney;
  shipping: {
    // `none`: nothing shipped (leave the row out); `free`; `chosen`: the rate's `label` and `amount`.
    state: 'none' | 'free' | 'chosen';
    label: string | null;
    amount: StorefrontMoney;
  };
  tax: { amount: StorefrontMoney; estimated: boolean; inclusive: boolean };
  total: StorefrontMoney;
  // What has been refunded; null when nothing has.
  refunded: StorefrontMoney | null;
}

interface StorefrontOrderDetails {
  id: number;
  number: string;
  // When it was placed, formatted in the shopper's locale.
  date: string;
  status: StorefrontOrderStatus;
  email: string;
  // The shopper's note at checkout.
  customerNote: string | null;
  lines: StorefrontOrderLine[];
  // Units in the order.
  itemCount: number;
  downloads: StorefrontOrderDownload[];
  shippingAddress: StorefrontAddress | null;
  // Null when there is none, or when it is the shipping address (`billingSameAsShipping`).
  billingAddress: StorefrontAddress | null;
  billingSameAsShipping: boolean;
  // The gateway's name; null: "No payment needed".
  paymentMethod: string | null;
  totals: StorefrontOrderTotals;
}

interface StorefrontShipmentStep {
  label: string;
  date: string | null;
  state: 'complete' | 'current' | 'upcoming' | 'error';
}

interface StorefrontOrderShipment {
  id: number;
  carrier: string | null;
  // As the shopper reads it ("In transit").
  status: string;
  tracking: string | null;
  // An http(s) tracking link, else null.
  url: string | null;
  // The ship date, formatted.
  shipped: string | null;
  // Placed, Shipped, In transit (or Delivery problem), Delivered.
  steps: StorefrontShipmentStep[];
}

interface StorefrontOrderRefund {
  id: number;
  amount: StorefrontMoney;
  date: string;
  pending: boolean;
}

interface StorefrontOrderNote {
  id: number;
  body: string;
  date: string;
  // ISO 8601, for the time element.
  datetime: string | null;
}

interface StorefrontOrderRow {
  id: number;
  number: string;
  date: string;
  status: string;
  color: StorefrontOrderStatusColor;
  total: StorefrontMoney;
  // Units in the order.
  items: number;
  // The order's account page; null when the account routes aren't registered.
  url: string | null;
}

interface OrderConfirmationProps {
  order: StorefrontOrderDetails;
  // The signed-in shopper owns the order (else a guest came with a signed token).
  owner: boolean;
  // The order in the owner's account.
  accountUrl: string | null;
  // The owner's downloads page.
  downloadsUrl: string | null;
  // "Create an account", for a guest who isn't signed in.
  registerUrl: string | null;
  // "Look up this order later", for a guest.
  lookupUrl: string | null;
  catalogUrl: string | null;
}

type OrderConfirmationPageProps = StorefrontPageProps<OrderConfirmationProps>;

interface OrderLookupProps {
  findUrl: string;
  // The host's sign-in page, for a guest.
  loginUrl: string | null;
  // Why the last lookup failed; with `notFound`, mark the order number invalid.
  failure: { message: string; notFound: boolean } | null;
}

type OrderLookupPageProps = StorefrontPageProps<OrderLookupProps>;

interface AccountOrderShowProps {
  order: StorefrontOrderDetails & {
    shipments: StorefrontOrderShipment[];
    refunds: StorefrontOrderRefund[];
    notes: StorefrontOrderNote[];
  };
  // A guest viewing through a signed link: no "Buy again", a link back to the lookup.
  readOnly: boolean;
  canBuyAgain: boolean;
  // POST here to add the order's lines to the cart again.
  buyAgainUrl: string | null;
  downloadsUrl: string | null;
  ordersUrl: string | null;
  lookupUrl: string | null;
  storeName: string;
}

type AccountOrderShowPageProps = StorefrontPageProps<AccountOrderShowProps>;
```

The lookup form posts `email` and `order_number` to `findUrl`; validation errors land on those fields. An order status's `label` goes through the `ap.ecommerceStorefrontInertia.order.statusLabel` filter.

### Customer account

`types/account.ts`: the customer account pages, built by the `Http\Controllers\Account\*` controllers and `Inertia\Presenters\AccountShellPresenter`. Every account page carries the `shell` prop; one order's page (`AccountOrderShowProps`, under [Orders](#orders)) carries it too on the account route. Guide: [Customer account](../usage/customer-account.md).

| Type | Description |
| --- | --- |
| `StorefrontAccountNavEntry` | One entry of the account navigation: a core page (`dashboard`, `orders.index`, `addresses`, `downloads`, `profile`, `claim`) or one a satellite registered with the engine's `AccountMenuRegistry` (`satellite-{key}`). |
| `StorefrontAccountShopper` | Who is signed in, for the account sidebar. |
| `StorefrontAccountShell` | The frame around every account page. |
| `AccountShellProps` | The `shell` prop every account page carries. |
| `AccountDashboardProps` | The dashboard's props. |
| `AccountOrdersProps` | The order history's props. Filter with `?status=` and page with `?page=`. |
| `StorefrontAccountAddressForm` | The address form's values in the address book. |
| `StorefrontAccountAddress` | One saved address. |
| `AccountAddressesProps` | The address book's props. Errors come back keyed by field (`city`, `label`). |
| `StorefrontDownloadState` | Whether a file can be downloaded now. |
| `StorefrontAccountDownload` | One downloadable file. |
| `StorefrontLicenseState` | Whether a license key is usable. |
| `StorefrontAccountLicense` | One license key. |
| `StorefrontAccountList` | A paginated list on the downloads page. The pages use the `downloads` and `licenses` query keys. |
| `AccountDownloadsProps` | The downloads page's props. |
| `StorefrontAccountProfile` | The profile form's values. |
| `StorefrontNotificationCategory` | A notification category's label; `locked` ones are always sent. |
| `AccountProfileProps` | The profile page's props. |
| `AccountClaimProps` | The claim page's props. The form posts `order_number` and `postal_code`. |
| `AccountDashboardPageProps` | The dashboard page's props, with the shared ones. |
| `AccountOrdersPageProps` | The order history page's props, with the shared ones. |
| `AccountAddressesPageProps` | The address book page's props, with the shared ones. |
| `AccountDownloadsPageProps` | The downloads page's props, with the shared ones. |
| `AccountProfilePageProps` | The profile page's props, with the shared ones. |
| `AccountClaimPageProps` | The claim page's props, with the shared ones. |
| `AccountOrderPageProps` | One order's page on the account route: the order props plus the shell (the guest order view has no shell). |

```ts
interface StorefrontAccountNavEntry {
  key: string;
  label: string;
  url: string;
  icon: string | null;
  // The current page: mark it `aria-current="page"`.
  active: boolean;
}

interface StorefrontAccountShopper {
  // The user's name, or their email when they have none.
  name: string;
  email: string;
  // Up to two initials for the avatar.
  initials: string;
}

interface StorefrontAccountShell {
  // The page's one h1.
  title: string;
  shopper: StorefrontAccountShopper | null;
  entries: StorefrontAccountNavEntry[];
  // POST here (with the CSRF token) to sign out; null leaves "Sign out" out.
  signOutUrl: string | null;
}

interface AccountShellProps {
  shell: StorefrontAccountShell;
}

interface AccountDashboardProps extends AccountShellProps {
  // The name to greet; the greeting itself is `shell.title`.
  name: string | null;
  // The three latest orders.
  orders: StorefrontOrderRow[];
  shippingAddress: StorefrontAddress | null;
  billingAddress: StorefrontAddress | null;
  // The default billing address is the default shipping one.
  billingSame: boolean;
  // How many downloads are still usable.
  downloads: number;
  // Some details couldn't be loaded.
  failed: boolean;
  // Guest orders under the account's email it may claim; prompt when above 0.
  claimable: number;
  claimUrl: string | null;
  ordersUrl: string | null;
  addressesUrl: string | null;
  downloadsUrl: string | null;
  catalogUrl: string | null;
  // The host's profile and password screens.
  profileUrl: string | null;
  passwordUrl: string | null;
}

interface AccountOrdersProps extends AccountShellProps {
  orders: StorefrontOrderRow[];
  // Null without a customer record or when loading failed.
  pagination: StorefrontPagination | null;
  // The status group shown; `''` for every order.
  status: string;
  filters: StorefrontSelectOption[];
  failed: boolean;
  catalogUrl: string | null;
}

type StorefrontAccountAddressForm = StorefrontAddressValues & {
  label: string;
  is_default_shipping: boolean;
  is_default_billing: boolean;
};

interface StorefrontAccountAddress {
  id: number;
  label: string | null;
  address: StorefrontAddress;
  // Street and city: name the address in its buttons for screen readers.
  summary: string;
  defaultShipping: boolean;
  defaultBilling: boolean;
  // The values to edit it with.
  form: StorefrontAccountAddressForm;
  // PATCH the form here.
  updateUrl: string | null;
  // DELETE here.
  deleteUrl: string | null;
  // POST `{ type: 'shipping' | 'billing' }` here.
  defaultUrl: string | null;
}

interface AccountAddressesProps extends AccountShellProps {
  addresses: StorefrontAccountAddress[];
  failed: boolean;
  // A new address's values, in the store's country.
  blankForm: StorefrontAccountAddressForm;
  // The address form for the blank form's country.
  form: StorefrontAddressForm;
  labelMax: number;
  // POST a new address here.
  storeUrl: string | null;
}

type StorefrontDownloadState = 'available' | 'expired' | 'exhausted';

interface StorefrontAccountDownload {
  id: number;
  product: string;
  file: string;
  version: string | null;
  // The order number.
  order: string | null;
  // Downloads left; null for unlimited.
  remaining: number | null;
  // The formatted expiry date; null for none.
  expires: string | null;
  state: StorefrontDownloadState;
  // Play it in the browser rather than download it.
  streaming: boolean;
  // A signed link, valid for minutes; null when not available.
  url: string | null;
  // POST here for a fresh signed link (a page left open past `url`'s lifetime).
  linkUrl: string | null;
}

type StorefrontLicenseState = 'active' | 'expired' | 'revoked';

interface StorefrontAccountLicense {
  id: number;
  product: string;
  variant: string | null;
  key: string;
  activations: number;
  // Null for unlimited.
  limit: number | null;
  expires: string | null;
  state: StorefrontLicenseState;
}

interface StorefrontAccountList<TItem> {
  items: TItem[];
  pagination: StorefrontPagination | null;
}

interface AccountDownloadsProps extends AccountShellProps {
  downloads: StorefrontAccountList<StorefrontAccountDownload>;
  licenses: StorefrontAccountList<StorefrontAccountLicense>;
  failed: boolean;
  catalogUrl: string | null;
}

interface StorefrontAccountProfile {
  first_name: string;
  last_name: string;
  phone: string;
  accepts_marketing: boolean;
}

interface StorefrontNotificationCategory {
  label: string;
  description: string | null;
  locked: boolean;
}

interface AccountProfileProps extends AccountShellProps {
  profile: StorefrontAccountProfile;
  // Channel => category => on, for the categories a shopper can switch.
  preferences: Record<string, Record<string, boolean>>;
  // The email the shopper signs in with.
  email: string | null;
  // Marketing can only be switched on with consent.
  consented: boolean;
  // Channel => label.
  channels: Record<string, string>;
  // Every category, including the locked transactional one.
  categories: Record<string, StorefrontNotificationCategory>;
  profileUrl: string | null;
  passwordUrl: string | null;
  // PATCH the profile here.
  updateUrl: string | null;
  // PATCH `{ preferences }` here.
  preferencesUrl: string | null;
}

interface AccountClaimProps extends AccountShellProps {
  claimUrl: string | null;
  ordersUrl: string | null;
  // The last claim's result.
  claimed: { count: number; number: string } | null;
  failure: string | null;
}

type AccountDashboardPageProps = StorefrontPageProps<AccountDashboardProps>;
type AccountOrdersPageProps = StorefrontPageProps<AccountOrdersProps>;
type AccountAddressesPageProps = StorefrontPageProps<AccountAddressesProps>;
type AccountDownloadsPageProps = StorefrontPageProps<AccountDownloadsProps>;
type AccountProfilePageProps = StorefrontPageProps<AccountProfileProps>;
type AccountClaimPageProps = StorefrontPageProps<AccountClaimProps>;

type AccountOrderPageProps = StorefrontPageProps<
  AccountOrderShowProps & Partial<AccountShellProps>
>;
```

The order history filters with `?status=` and pages with `?page=`. The downloads page pages its two lists with the `downloads` and `licenses` query keys. Address-book errors come back keyed by field (`city`, `label`). The profile form must send all four of its fields. The claim form posts `order_number` and `postal_code`.

### Visual-editor blocks

`types/blocks.ts`: the commerce blocks' props, built by `Blocks\StorefrontBlock` and `Blocks\StorefrontTemplates`. A block's props reach the client three ways: a server-rendered island (`[data-ec-block]` carrying `data-ec-block-props`, which the React storefront ignores in favor of the `blocks.props` route), a templated page's `ecommerceStorefrontTemplate.blockProps`, or the `blocks.props` JSON route (`{ block }`). The React and Vue storefronts register a component per block name with visual-editor's renderer. Guide: [Blocks](../visual-editor/blocks.md).

| Type | Description |
| --- | --- |
| `StorefrontBlockName` | The commerce block names (`artisanpack-commerce/{slug}`). |
| `StorefrontProductPriceBlockProps` | The Product Price block's props. |
| `StorefrontAddToCartBlockProps` | The Add-to-Cart block's props. `form` is null (with `unavailable` set) for a product that can't be bought online. |
| `StorefrontProductReviewsBlockProps` | The Reviews block's props. |
| `StorefrontProductCatalogBlockProps` | The Product Catalog block's props. On a listing page `header` and `listing` are null: the block shows the page's own props. Elsewhere they carry the whole catalog. |
| `StorefrontCartPreviewLine` | A line of the Cart Contents block's editor preview. |
| `StorefrontCartContentsBlockProps` | The Cart Contents block's props: the cart page's without its title, or in an editor preview a sample (`preview` set, `cart` null). |
| `StorefrontCheckoutStepsBlockProps` | The Checkout Steps block's props. |
| `StorefrontBlockPropsMap` | Each block's props, by name. |
| `StorefrontBlockPresentation` | A block's presentation (`StorefrontBlock::present()`). |
| `StorefrontBlockPropsResponse` | The `blocks.props` JSON route's answer. |
| `StorefrontTemplateBlock` | A block in a visual-editor block tree. |
| `StorefrontTemplate` | The shared `ecommerceStorefrontTemplate` prop: the saved template a page renders through, or null. Commerce blocks in `blocks` carry a `clientId` keying their presentation in `blockProps` (null when a block has nothing to show). |

```ts
type StorefrontBlockName =
  | 'artisanpack-commerce/product-grid'
  | 'artisanpack-commerce/category-grid'
  | 'artisanpack-commerce/related-products'
  | 'artisanpack-commerce/recently-viewed'
  | 'artisanpack-commerce/single-product'
  | 'artisanpack-commerce/product-gallery'
  | 'artisanpack-commerce/product-price'
  | 'artisanpack-commerce/add-to-cart'
  | 'artisanpack-commerce/product-reviews'
  | 'artisanpack-commerce/product-catalog'
  | 'artisanpack-commerce/cart-contents'
  | 'artisanpack-commerce/checkout-steps';

interface StorefrontProductPriceBlockProps {
  price: StorefrontPrice;
  size: 'lg';
}

interface StorefrontAddToCartBlockProps {
  product: { id: number; name: string; url: string | null };
  form: StorefrontPurchaseForm | null;
  showQuantity: boolean;
  // Null for "Add to cart".
  buttonText: string | null;
  unavailable: string | null;
}

interface StorefrontProductReviewsBlockProps {
  product: { id: number; name: string };
  reviews: StorefrontProductReviews;
  showForm: boolean;
}

interface StorefrontProductCatalogBlockProps {
  page: 'catalog' | 'category' | 'tag' | 'search';
  // 2 on a category or tag page that fell back to the shop template.
  headingLevel: 1 | 2;
  header: StorefrontCatalogHeader | null;
  listing: StorefrontCatalogListing | null;
}

interface StorefrontCartPreviewLine {
  name: string;
  image: StorefrontImage | null;
  unit: StorefrontMoney;
  total: StorefrontMoney;
}

type StorefrontCartContentsBlockProps =
  | (CartIndexProps & { preview: null })
  | {
      cart: null;
      showTitle: false;
      showCoupon: boolean;
      preview: {
        lines: StorefrontCartPreviewLine[];
        subtotal: StorefrontMoney;
        showCrossSells: boolean;
      };
    };

interface StorefrontCheckoutStepsBlockProps {
  layout: 'multi_step' | 'single_page';
  // The block's own layout, or null to follow the store's.
  layoutOverride: 'multi_step' | 'single_page' | null;
  steps: Array<{ key: string; label: string }>;
}

interface StorefrontBlockPropsMap {
  'artisanpack-commerce/product-grid': StorefrontProductGrid;
  'artisanpack-commerce/category-grid': StorefrontCategoryGrid;
  'artisanpack-commerce/related-products': StorefrontRelatedProducts;
  'artisanpack-commerce/recently-viewed': StorefrontRecentlyViewed;
  'artisanpack-commerce/single-product': ProductShowProps;
  'artisanpack-commerce/product-gallery': StorefrontGallery;
  'artisanpack-commerce/product-price': StorefrontProductPriceBlockProps;
  'artisanpack-commerce/add-to-cart': StorefrontAddToCartBlockProps;
  'artisanpack-commerce/product-reviews': StorefrontProductReviewsBlockProps;
  'artisanpack-commerce/product-catalog': StorefrontProductCatalogBlockProps;
  'artisanpack-commerce/cart-contents': StorefrontCartContentsBlockProps;
  'artisanpack-commerce/checkout-steps': StorefrontCheckoutStepsBlockProps;
}

interface StorefrontBlockPresentation<
  TName extends StorefrontBlockName = StorefrontBlockName,
> {
  name: TName;
  // The block's attributes, clamped to its schema.
  attributes: Record<string, unknown>;
  // Whether an editor preview fell back to the newest product.
  sample: boolean;
  // Whether the block takes input (hydrated as an island).
  interactive: boolean;
  props: StorefrontBlockPropsMap[TName];
}

interface StorefrontBlockPropsResponse {
  block: StorefrontBlockPresentation | null;
}

interface StorefrontTemplateBlock {
  clientId?: string;
  name: string;
  attributes?: Record<string, unknown>;
  innerBlocks?: StorefrontTemplateBlock[];
}

interface StorefrontTemplate {
  slug: string;
  theme: string;
  blocks: StorefrontTemplateBlock[];
  blockProps: Record<string, StorefrontBlockPresentation | null>;
}
```
