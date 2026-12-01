# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). The Composer package and `@artisanpack-ui/ecommerce-storefront-core` share one version and one changelog.

## [Unreleased]

### Added

- The package scaffold: service provider, config (`artisanpack.ecommerce-storefront-inertia`), storefront route group and Inertia middleware, the Inertia root view, the install command, the satellite descriptor and the demo-store fixture seeder.
- `@artisanpack-ui/ecommerce-storefront-core`: page names and resolver, translations, money helpers, client hook names, registry contracts, prop types and the storefront stylesheet.
- The storefront layout and shared components (#3): the layout's shared props (store, header and footer navigation, header actions, account and auth links, search, cart count, currency switcher), the currency switcher route, the `address-format` JSON route, toasts with the Livewire toaster's payload, presenters for the shared `ec-*` components, and their `-core` prop types.
- The catalog, category, tag and search pages (#4): query-string listings with sorting, paging and faceted filters (`catalog.sorts`, `catalog.filters`), the header search suggestions JSON route, the product grid presenter, the uninstalled-type listing filter, and their `-core` prop types.
- The product page (#5): `EcommerceStorefront/Product/Show` with the gallery, summary, details, highlights, sections and deferred related products; the purchase forms (simple, variable, grouped, bundled, digital and the storefront-options form) behind a server-side `ProductFormRegistry`; the add-to-cart, quick-add (`cart.add`), form redraw, back-in-stock and review routes; the recently viewed JSON route; the `product.*` and `recentlyViewed.productIds` hooks; and the `-core` product types and the `addToCartActions` and `productSections` client registries.
