---
title: Pages
menu_order: 10
meta_description: Every Inertia page name the storefront renders, the route and controller behind it, how its props are built, and the resolver convention.
---

# Pages

Every storefront page is a controller action that renders one Inertia page by name. The names are stack-neutral: they carry no file extension and no framework, so the same controller serves the React and the Vue storefront.

## Naming

Every page name is `EcommerceStorefront/` followed by the page's path. The path mirrors the ecommerce-storefront-livewire component the page ports, so `Livewire\Catalog\Index` becomes `EcommerceStorefront/Catalog/Index`.

In PHP the names are constants on `ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages`, and `Pages::isStorefrontPage()` tells them apart from your own pages. In TypeScript, `ECOMMERCE_STOREFRONT_PAGE_PREFIX` and `isEcommerceStorefrontPage()` from `@artisanpack-ui/ecommerce-storefront-core` do the same:

```ts
import { isEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-core';

isEcommerceStorefrontPage('EcommerceStorefront/Product/Show'); // true
isEcommerceStorefrontPage('EcommerceStorefront/'); // false: the prefix alone is not a page
isEcommerceStorefrontPage('Dashboard'); // false
```

## Every page

Route names are shown without their group's prefix: `storefront.route_name_prefix` (`artisanpack.ecommerce.storefront.`) or `account.route_name_prefix` (`artisanpack.ecommerce.account.`). Every route is listed in [Routes](../reference/routes.md), and what each page does in [Pages](../usage/pages.md) under Usage. Private pages are described under [Root View](root-view.md#private-pages-and-history-encryption).

| Page name | `Pages` constant | Controller action | Route name | Private | Props type |
|---|---|---|---|---|---|
| `EcommerceStorefront/Catalog/Index` | `CATALOG_INDEX` | `CatalogController@index` | `catalog` | No | `CatalogIndexPageProps` |
| `EcommerceStorefront/Catalog/CategoryShow` | `CATALOG_CATEGORY_SHOW` | `CatalogController@category` | `category` | No | `CatalogCategoryShowPageProps` |
| `EcommerceStorefront/Catalog/TagShow` | `CATALOG_TAG_SHOW` | `CatalogController@tag` | `tag` | No | `CatalogTagShowPageProps` |
| `EcommerceStorefront/Search/Index` | `SEARCH_INDEX` | `SearchController@index` | `search` | No | `SearchIndexPageProps` |
| `EcommerceStorefront/Product/Show` | `PRODUCT_SHOW` | `ProductController@show` | `product` | No | `ProductShowPageProps` |
| `EcommerceStorefront/Cart/Index` | `CART_INDEX` | `CartController@index` | `cart` | Yes | `CartIndexPageProps` |
| `EcommerceStorefront/Checkout/Index` | `CHECKOUT_INDEX` | `CheckoutController@show` | `checkout` | Yes | `CheckoutIndexProps` |
| `EcommerceStorefront/Order/Confirmation` | `ORDER_CONFIRMATION` | `OrderController@confirmation` | `confirmation` | Yes | `OrderConfirmationPageProps` |
| `EcommerceStorefront/Order/Lookup` | `ORDER_LOOKUP` | `OrderLookupController@show` | `lookup` | Yes | `OrderLookupPageProps` |
| `EcommerceStorefront/Account/OrderShow` | `ACCOUNT_ORDER_SHOW` | `OrderController@view` (a signed order link) | `order-view` | Yes | `AccountOrderShowPageProps` |
| `EcommerceStorefront/Account/OrderShow` | `ACCOUNT_ORDER_SHOW` | `Account\OrderController@show` | `orders.show` (account) | Yes | `AccountOrderPageProps` |
| `EcommerceStorefront/Account/Dashboard` | `ACCOUNT_DASHBOARD` | `Account\DashboardController@show` | `dashboard` (account) | Yes | `AccountDashboardPageProps` |
| `EcommerceStorefront/Account/Orders` | `ACCOUNT_ORDERS` | `Account\OrderController@index` | `orders.index` (account) | Yes | `AccountOrdersPageProps` |
| `EcommerceStorefront/Account/Addresses` | `ACCOUNT_ADDRESSES` | `Account\AddressController@index` | `addresses` (account) | Yes | `AccountAddressesPageProps` |
| `EcommerceStorefront/Account/Downloads` | `ACCOUNT_DOWNLOADS` | `Account\DownloadController@index` | `downloads` (account) | Yes | `AccountDownloadsPageProps` |
| `EcommerceStorefront/Account/Profile` | `ACCOUNT_PROFILE` | `Account\ProfileController@show` | `profile` (account) | Yes | `AccountProfilePageProps` |
| `EcommerceStorefront/Account/Claim` | `ACCOUNT_CLAIM` | `Account\ClaimController@show` | `claim` (account) | Yes | `AccountClaimPageProps` |

Controllers are under `ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\`. The props types come from `@artisanpack-ui/ecommerce-storefront-core`; see [TypeScript](../reference/typescript.md).

`Account/OrderShow` serves two routes. On the account route the page also gets the account `shell` prop and lets the owner buy the order again. On the signed `order-view` route, a guest sees the order read-only (`readOnly` is `true`) with no shell; the signed-in owner sees it as in their account.

The Livewire storefront's sub-components (the cart drawer, header cart button, cart merge prompt, header search, currency switcher, purchase forms, payment drivers, reviews, related and recently viewed products) are not pages here. They are parts of the layout or of the page above them: their data arrives in that page's props, in a [shared prop](shared-props.md), or from a JSON route the page calls, and their components are registered on the client. See [Extending](../extending.md).

The other routes are form posts that redirect back with a [toast](toasts.md), JSON routes (search suggestions, address formats, recently viewed products, shipping quotes, the payment check, block props), or plain downloads.

## How pages get their props

Each controller builds its page's props with a presenter from `ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\`, such as `ProductPagePresenter`, `CartPagePresenter` or `CheckoutPagePresenter`. A presenter turns engine models into plain arrays: amounts in minor units with their text already formatted for the shopper's currency and locale, labels already translated, and every URL the page needs (`updateUrl`, `buyAgainUrl` and so on), so the front end never builds a route itself. Presenters pass their data through the `ap.ecommerceStorefrontInertia.*` filters, so a satellite changes the props on the server and both front ends see the change. See [Extending](../extending.md).

How a page is rendered depends on the page:

- **Public pages** (catalog, category, tag, search, product) render with `Inertia::render()`, and set the page's search-engine tags through `StorefrontSeo`. See [SEO](../seo.md).
- **Private pages** (cart, checkout, order confirmation, order lookup, the signed order view) render with `PrivatePages::render()`, which marks them `noindex`, sends no-cache headers and encrypts their Inertia history. See [Root View](root-view.md#private-pages-and-history-encryption).
- **Account pages** render with `AccountPages::render()`, a private page with the account shell (`shell`: the page title and the account menu) added to its props.

Some props load after the page:

| Page | Prop | How it loads |
|---|---|---|
| `Product/Show`, `Cart/Index` | `relatedProducts` | A deferred prop in the `related` group: the page renders first, and Inertia fetches the suggestions straight after. |
| Every page | `ecommerceStorefrontCart` | An optional shared prop, loaded with a partial reload when the cart drawer opens. See [Shared Props](shared-props.md#ecommercestorefrontcart). |

Every page also receives the shared props: `ecommerceStorefront`, `ecommerceStorefrontTemplate`, and Inertia's `errors`. Form errors come back in `errors` after a failed post, keyed by field, as in any Inertia form.

## The resolver convention

`@artisanpack-ui/ecommerce-storefront-react` and `@artisanpack-ui/ecommerce-storefront-vue` each export `resolveEcommerceStorefrontPage(name)`, built with `createPageResolver()` from `-core`:

```ts
import { createPageResolver } from '@artisanpack-ui/ecommerce-storefront-core';

export const resolveEcommerceStorefrontPage = createPageResolver(import.meta.glob('./pages/**/*.tsx'), {
  base: './pages/',
});
```

The rules every front-end package follows:

- **A page file sits at its name's path.** `EcommerceStorefront/Product/Show` is `pages/Product/Show.tsx` (React) or `pages/Product/Show.vue` (Vue). The resolver strips the `base` folder and the file extension (`.js`, `.jsx`, `.ts`, `.tsx`, their `.c`/`.m` forms, or `.vue`) from each key. Keys may include or leave out the `EcommerceStorefront/` prefix.
- **Each page module default-exports its component.** The resolver unwraps `default`. A module with no default export is returned as it is.
- **An unknown name rejects with `EcommerceStorefrontPageNotFoundError`**, whose `pageName` property holds the name and whose message is `No ecommerce storefront page is registered as "…".`, instead of rendering nothing.
- **Pages set their own layout** (the header, footer, cart drawer and toaster), so a host's resolver needs no storefront-specific layout code.

## Combining it with your own pages

When the storefront boots from the entry the install command prints, `resolveEcommerceStorefrontPage` is the whole resolver. When it boots from your app's own Inertia entry, send storefront names to it and everything else to your resolver:

```ts
import { isEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-core';
import { resolveEcommerceStorefrontPage } from '@artisanpack-ui/ecommerce-storefront-react';

createInertiaApp({
  resolve: (name) =>
    isEcommerceStorefrontPage(name) ? resolveEcommerceStorefrontPage(name) : resolveAppPage(name),
  // ...
});
```

Import from `@artisanpack-ui/ecommerce-storefront-vue` instead for Vue. The full setup, including the root view, is in [Your Own Inertia Entry](../installation/own-inertia-entry.md).
