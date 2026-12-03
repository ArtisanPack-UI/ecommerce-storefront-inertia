# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). The Composer package and `@artisanpack-ui/ecommerce-storefront-core` share one version and one changelog.

## [Unreleased]

## [1.0.1] - 2026-12-03

### Fixed

- The "Dismiss notification" string, which the React storefront's toaster uses for its close button, is in all nine catalogs, so `Translations::catalogue()` sends it and the button is translated (#25).
- The Add to Cart block's `showQuantity` attribute can only hide a purchase form's quantity stepper. It no longer brings back one the form leaves out, such as the grouped form's, and a form's own falsy or `null` `showQuantity` stays off (#25).
- The SSR entries `install --ssr` prints call `loadPageTranslations(page)` in `render`, right before `renderToString()`, instead of in `setup`. Inertia awaits between the two, so another request could load its own language in that gap (#25).

### Documentation

- The `productSections` built-ins list the React storefront's `recently-viewed`, and the island markup notes that the React storefront ignores `data-ec-block-props` and fetches props from the `blocks.props` route until islands are signed (#24).
- Server-side rendering, localization and troubleshooting describe loading translations in `render`, with a warning for Vue's asynchronous `renderToString()`.

## [1.0.0] - 2026-12-01

### Added

- The package scaffold: service provider, config (`artisanpack.ecommerce-storefront-inertia`), storefront route group and Inertia middleware, the Inertia root view, the install command, the satellite descriptor and the demo-store fixture seeder.
- `@artisanpack-ui/ecommerce-storefront-core`: page names and resolver, translations, money helpers, client hook names, registry contracts, prop types and the storefront stylesheet.
- The storefront layout and shared components (#3): the layout's shared props (store, header and footer navigation, header actions, account and auth links, search, cart count, currency switcher), the currency switcher route, the `address-format` JSON route, toasts with the Livewire toaster's payload, presenters for the shared `ec-*` components, and their `-core` prop types.
- The catalog, category, tag and search pages (#4): query-string listings with sorting, paging and faceted filters (`catalog.sorts`, `catalog.filters`), the header search suggestions JSON route, the product grid presenter, the uninstalled-type listing filter, and their `-core` prop types.
- The product page (#5): `EcommerceStorefront/Product/Show` with the gallery, summary, details, highlights, sections and deferred related products; the purchase forms (simple, variable, grouped, bundled, digital and the storefront-options form) behind a server-side `ProductFormRegistry`; the add-to-cart, quick-add (`cart.add`), form redraw, back-in-stock and review routes; the recently viewed JSON route; the `product.*` and `recentlyViewed.productIds` hooks; and the `-core` product types and the `addToCartActions` and `productSections` client registries.
- The cart (#6): the cart page (`EcommerceStorefront/Cart/Index`) with line quantity, remove and undo, coupons, shipping estimates (the `cart.shipping-rates` JSON quote and `cart.shipping`) and the cart-merge prompt (`cart.merge`, the `cartMerge` layout prop); the cart drawer's data as the optional `ecommerceStorefrontCart` shared prop; the `ap.ecommerceStorefrontInertia.cart.sections` hook and the `cartSections` client registry; and their `-core` types.
- Checkout and the payment-driver contract (#7): `EcommerceStorefront/Checkout/Index` in the multi-step and single-page layouts, with the contact, address, shipping, review and payment steps as Form-Request routes; placing the order exactly once with action tokens; the payment confirmed, failed and payable routes; `checkout.return` for redirect gateways; stranded-payment handling; `PaymentDriverRegistry` with props callables and client component keys, and the `-core` `PaymentDriver` contract and `paymentDrivers` and `checkoutSteps` registries; the checkout layout and terms-page settings; account creation through the `CreatesCustomerAccounts` contract; and the marketing-consent order meta.
- The order pages (#8): order confirmation (`EcommerceStorefront/Order/Confirmation`), guest order lookup (`Order/Lookup`, rate-limited) and the signed order view, `OrderAccess`, the `ap.ecommerceStorefrontInertia.order.statusLabel` filter, `order_lookup.link_ttl_minutes`, and the automatic `checkout.order_view_url`.
- The customer account (#9): the dashboard, orders, buy again, address book, downloads (re-signed links served as plain responses), profile and notification preferences, and claiming guest orders, with the `shell` prop and account menu; `CreateCustomerAccount`; and their `-core` types.
- The visual-editor blocks and templates (#10): the 12 `artisanpack-commerce/*` blocks, their patterns and templates, the `ecommerceStorefrontTemplate` shared prop, server-rendered islands carrying each block's props, the `blocks.props` JSON route for saved content that has neither, and the `ap.ecommerceStorefrontInertia.blocks`, `.patterns` and `.templates` filters. Visual-editor and cms-framework stay optional.
- Server-side rendering and SEO (#11): `StorefrontSeo` writes the title, description, canonical URL, robots, Open Graph tags and JSON-LD into the root view's head (with or without SSR, marked for both the Inertia 2 and 3 head managers) and the `ecommerceStorefront.seo` prop, with the `seo.meta` and `seo.schema` filters; `StorefrontSsr`, the `inertia.ssr` config and `install --ssr`; `PrivatePages`, which keeps the cart, checkout, order and account pages out of search engines and caches and encrypts their history state; and the `-core` `seoHeadTags()`, `seoDocumentTitle()`, `jsonLdText()` and `loadPageTranslations()`.
- The documentation (#12), written to the org docs standard: installation for React and Vue (and SSR), usage, checkout, the front end, extending, SEO, the visual-editor blocks, localization, accessibility, and a full reference of configuration, hooks, commands, routes, the PHP API and the `-core` exports. Matches `ecommerce-storefront-livewire` 2.0.0 design.

[Unreleased]: https://github.com/ArtisanPack-UI/ecommerce-storefront-inertia/compare/v1.0.1...HEAD
[1.0.1]: https://github.com/ArtisanPack-UI/ecommerce-storefront-inertia/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/ArtisanPack-UI/ecommerce-storefront-inertia/releases/tag/v1.0.0
