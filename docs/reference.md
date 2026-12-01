---
title: Reference
menu_order: 85
meta_description: Configuration keys, hooks, commands, routes, middleware, PHP classes and TypeScript exports of the Inertia ecommerce storefront.
---

# Reference

## Configuration

`config/artisanpack/ecommerce-storefront-inertia.php`, read under `artisanpack.ecommerce-storefront-inertia`. The keys match ecommerce-storefront-livewire's, except that `storefront.layout` (a Blade layout) is replaced by the `inertia` block, and both route groups take a `route_name_prefix`.

| Key | Default | What it does |
|---|---|---|
| `storefront.routes_enabled` | `true` | Set to false to register the storefront and account routes yourself. |
| `storefront.route_prefix` | `shop` | The path every storefront route sits under. |
| `storefront.route_name_prefix` | `artisanpack.ecommerce.storefront.` | The prefix of every storefront route name. Change it only to run beside the Livewire storefront. |
| `storefront.middleware` | `[ 'web' ]` | Middleware on every storefront route. |
| `storefront.rtl_locales` | `[ 'ar', 'he', 'fa', 'ur' ]` | Languages written right to left; the root view sets `dir="rtl"` for them. |
| `storefront.tagline` | `null` | The line under the store name in the footer. |
| `storefront.nav_categories` | `3` | Top-level categories the header and footer list after "Shop all". |
| `inertia.stack` | `react` | The front end the pages are written in: `react` or `vue`. |
| `inertia.root_view` | `ecommerce-storefront-inertia::app` | The Blade view storefront pages render into. |
| `inertia.entry` | `resources/js/ecommerce-storefront.tsx` | The Vite entry the root view loads. |
| `account.route_prefix` | `account` | The path every account route sits under. |
| `account.route_name_prefix` | `artisanpack.ecommerce.account.` | The prefix of every account route name. |
| `account.middleware` | `[ 'web', 'auth' ]` | Middleware on every account route; add `verified` here when needed. |
| `account.claim_requires_verified_email` | `true` | Only verified users may claim guest orders placed with their email. |
| `auth.login_route` | `login` | The host's sign-in route name. |
| `auth.register_route` | `register` | The host's registration route name. |
| `auth.logout_route` | `logout` | The route the account's "Sign out" posts to. |
| `auth.profile_route` | `settings.profile` | The host's profile page. |
| `auth.password_route` | `settings.password` | The host's password page. |
| `auth.create_account_action` | `Actions\CreateCustomerAccount` | Creates accounts at checkout (implements `Contracts\CreatesCustomerAccounts`). |
| `catalog.per_page` | `24` | Products per page. |
| `catalog.per_page_values` | `[ 12, 24, 48 ]` | The page sizes a shopper can pick. |
| `catalog.default_sort` | `newest` | The default sort. |
| `catalog.show_stock_count` | `false` | Low-stock products say "Only 3 left". |
| `catalog.filter_attributes` | `null` | Attribute keys shoppers can filter by; null offers every attribute. |
| `catalog.description` | `null` | The line under the catalog's title. |
| `search.keyboard_shortcut` | `true` | "/" jumps to the header search box; false drops the shortcut. |
| `reviews.per_page` | `5` | Approved reviews per page on the product page. |
| `related.limit` | `4` | Related products, upsells and cross-sells to suggest (1–12). |
| `cart.after_add` | `drawer` | After "Add to cart": `drawer`, `toast` or `none`. |
| `cart.free_shipping_threshold` | `null` | The cart drawer's free-shipping meter target (minor units, or per-currency amounts). |
| `product.variation_select_after` | `8` | Values a variation attribute can have and still be drawn as swatches. |
| `checkout.layout` | `multi_step` | `multi_step` or `single_page`. |
| `checkout.terms_url` | `null` | The terms page shoppers accept before placing an order. |
| `order_lookup.link_ttl_minutes` | `60` | How long the order link a guest lookup opens keeps working. |
| `payments.drivers` | `[]` | Extra payment drivers, keyed by the `driver` a gateway's client config names. |
| `performance.cache_ttl` | `600` | Seconds the category tree and filter counts stay cached (0: off). |
| `visual_editor.blocks` | `true` | Registers the commerce blocks when visual-editor is installed. |
| `visual_editor.templates` | `false` | Renders storefront pages through visual-editor templates. |

## Hooks

### Server hooks

Filters fired with `applyFilters()` from `artisanpack-ui/hooks`. They keep the Livewire storefront's names, with the `ap.ecommerceStorefrontInertia.` prefix. Each feature area adds its hooks here as it is ported.

| Hook | Arguments | Returns | When |
|---|---|---|---|
| `ap.ecommerceStorefrontInertia.sharedProps` | `array $props`, `Request $request` | `array` | Builds the `ecommerceStorefront` prop every page receives. |
| `ap.ecommerceStorefrontInertia.layout.viteEntries` | `array $entries` | `array` | The Vite entries the root view loads (`[ inertia.entry ]`). |
| `ap.ecommerceStorefrontInertia.layout.navigation` | `array $links` | `array` | The header's store navigation: a list of `label`, `url` and `current`. Incomplete links and unsafe URLs are dropped. |
| `ap.ecommerceStorefrontInertia.layout.footerLinks` | `array $columns` | `array` | The footer's columns: key => `[ title, links ]` (`shop`, `help`, `account`). Empty columns, incomplete links and unsafe URLs are dropped. |
| `ap.ecommerceStorefrontInertia.header.actions` | `array $actions` | `array` | The header's action slots: key => client component key (`currency`, `account`, `cart`), rendered from the `headerActions` client registry. |
| `ap.ecommerceStorefrontInertia.catalog.productCard` | `array $card`, `Product $product` | `array` | A product card's fields, in the Livewire card's shape (`price` a `DisplayPrice`, `stock` a `StockStatus`; `actions` are `productCardActions` client keys). Values of the wrong type fall back to the default. |
| `ap.ecommerceStorefrontInertia.address.regions` | `array $regions` | `array` | Regions per country: `[ 'US' => [ 'CA' => 'California', … ] ]`. |
| `ap.ecommerceStorefrontInertia.address.postcodePatterns` | `array $patterns` | `array` | Postcode regexes per country; a country with one requires a postcode. |
| `ap.ecommerceStorefrontInertia.address.postcodeExamples` | `array $examples` | `array` | Example postcodes per country, for the "For example: …" hint. |
| `ap.ecommerceStorefrontInertia.catalog.sorts` | `array $sorts` | `array` | The listing's sort options, key => label. Keys must be engine sorts (`CatalogQuery::SORTS`); `relevance` is offered on the search page only. |
| `ap.ecommerceStorefrontInertia.catalog.filters` | `array $filters`, `array $context` | `array` | The listing's filter groups, key => definition; `$context` holds the `category`, `tag` and `featured` scope (and `search`, the term, on the search page). Unset a core key (`category`, `tag`, `price`, `attributes`, `in_stock`, `on_sale`, `rating`) to remove it, restrict the attribute groups with `attributes.only`, or add a group: `[ 'type' => 'options'\|'toggle', 'label', 'options' => value => label, 'apply' => fn ( CatalogQuery $query, array\|bool $value ) ]`, read from `f[{key}]`. Custom groups are left off the search page. |
| `ap.ecommerceStorefrontInertia.product.sections` | `array $sections`, `Product $product` | `array` | The sections below the product summary: key => `[ component, position, params ]`; `component` is a `productSections` client key, `params` its props (scalars and arrays only). Defaults: `reviews` (10), `upsells` (20) and `related` (30). |
| `ap.ecommerceStorefrontInertia.product.highlights` | `array $highlights`, `Product $product` | `array` | The highlights under the purchase form: `[ icon, title, description ]` rows. The default is "Free shipping over …" when `cart.free_shipping_threshold` is set. |
| `ap.ecommerceStorefrontInertia.product.shippingReturns` | `string $html`, `Product $product` | `string` | The "Shipping & returns" content (HTML, made safe before it is sent). |
| `ap.ecommerceStorefrontInertia.product.soldOut` | `string\|null $component`, `Product $product`, `?ProductVariant $variant` | `string\|null` | The sold-out notice's `productSections` client key (`sold-out`), or null for none. Left out while the form offers the back-in-stock signup. |
| `ap.ecommerceStorefrontInertia.product.addToCartActions` | `array $actions`, `Product $product` | `array` | Extra buttons beside "Add to cart": `addToCartActions` client keys. |
| `ap.ecommerceStorefrontInertia.product.backInStockEnabled` | `bool $enabled`, `Product $product` | `bool` | Whether a sold-out product offers the "Notify me" signup (engine 1.4+). |
| `ap.ecommerceStorefrontInertia.recentlyViewed.productIds` | `array $ids`, `int $limit`, `?Customer $customer`, `?Product $product` | `array` | The shopper's recently viewed product ids, most recent first (answered by ecommerce-recently-viewed). |

### Client hooks

Fired with `@artisanpack-ui/hooks-js` by the React and Vue storefronts. The names are in `HOOKS` from `@artisanpack-ui/ecommerce-storefront-core`.

| Constant | Hook | Kind | Arguments |
|---|---|---|---|
| `HOOKS.register` | `ap.ecommerceStorefront.register` | Action | `registries: EcommerceStorefrontRegistries` (`productForms`, `paymentDrivers`, `headerActions`, `productCardActions`, `addToCartActions`, `productSections`) |
| `HOOKS.pageProps` | `ap.ecommerceStorefront.pageProps` | Filter | `props`, `pageName` |
| `HOOKS.toast` | `ap.ecommerceStorefront.toast` | Filter | `toast: StorefrontToast`; return null to drop it |

## Artisan commands

| Command | Options | What it does |
|---|---|---|
| `ecommerce-storefront-inertia:install` | `--stack=react\|vue`, `--force` | Publishes the config and root view for a stack, prints the front-end setup, and checks the sign-in routes and payment gateways. |

## Routes

Every storefront route sits under `storefront.route_prefix`, is named under `storefront.route_name_prefix` and runs `storefront.middleware`, then `HandleStorefrontInertiaRequests`. The account routes do the same with the `account.*` keys. Each feature area adds its routes here as it is ported.

| Method | Path | Name | Page |
|---|---|---|---|
| GET | `/shop` | `artisanpack.ecommerce.storefront.catalog` | `EcommerceStorefront/Catalog/Index` |
| POST | `/shop/currency` | `artisanpack.ecommerce.storefront.currency` | Switches the shopper's currency (`currency`), re-pricing the cart (`ecommerce.cart.mutate` limiter), and goes back with a toast. |
| GET | `/shop/address-format?country=US` | `artisanpack.ecommerce.storefront.address-format` | JSON: a country's address format (`StorefrontAddressFormat`), for the address form. A `country` that isn't a two-letter code gets the generic format. |
| GET | `/shop/category/{path}` | `artisanpack.ecommerce.storefront.category` | `EcommerceStorefront/Catalog/CategoryShow`. `{path}` is the slug chain (`clothing/shirts`); another chain ending in a known slug redirects (301) to the canonical one, keeping the query string; an unknown slug is a 404. |
| GET | `/shop/tag/{tag}` | `artisanpack.ecommerce.storefront.tag` | `EcommerceStorefront/Catalog/TagShow`; an unknown slug is a 404. |
| GET | `/shop/search?q=` | `artisanpack.ecommerce.storefront.search` | `EcommerceStorefront/Search/Index`, sent with `X-Robots-Tag: noindex, follow`. Each search counts against the engine's `ecommerce.catalog.read` limit. |
| GET | `/shop/search/suggest?q=` | `artisanpack.ecommerce.storefront.search.suggest` | JSON: the header search box's suggestions (`StorefrontHeaderSearchResults`); counts against `ecommerce.catalog.read`. |
| GET | `/shop/products/{product}` | `artisanpack.ecommerce.storefront.product` | `EcommerceStorefront/Product/Show` (`?variant=`, `?review-rating=`, `?reviews-page=`); a hidden product or one whose type is uninstalled is a 404. |
| POST | `/shop/products/{product}/cart` | `artisanpack.ecommerce.storefront.product.add` | Adds what the purchase form chose (the form's own fields, validated by its rules; `ecommerce.cart.mutate` limiter) and goes back with the `cart.after_add` feedback. |
| POST | `/shop/products/{product}/options` | `artisanpack.ecommerce.storefront.product.options` | JSON: the purchase form redrawn for the posted state (`options`, or `selected` and `changed`): `{ component, props }`. At most 100 entries each in `options` and `selected`; only the form's own fields come back in `values`. |
| POST | `/shop/products/{product}/notify` | `artisanpack.ecommerce.storefront.product.notify` | The back-in-stock signup (`email`, and `variant_id` / `selected` for a variant; `ecommerce.backInStock.subscribe` limiter). |
| POST | `/shop/products/{product}/reviews` | `artisanpack.ecommerce.storefront.product.reviews.store` | Files a review (`rating`, `title`, `body`, and for guests `author_name`, `author_email`; `ecommerce.review.submit` limiter). A refusal lands on `review`. A hidden product, or one whose page leaves out the reviews section (`product.sections`), is a 404; an ineligible shopper is refused on `review` before the fields are checked. |
| POST | `/shop/cart/add` | `artisanpack.ecommerce.storefront.cart.add` | A product card's quick add (`product_id`, optional `quantity`); goes back with the `cart.after_add` feedback or an error toast. |
| GET | `/shop/recently-viewed` | `artisanpack.ecommerce.storefront.recently-viewed` | JSON: the shopper's recently viewed products (`StorefrontRecentlyViewed`); `product`, `limit`, `columns`, `heading`. |

The catalog, category, tag and search pages read the listing from the query string: `sort`, `per_page`, `page`, `category`, `tag`, `price_min`, `price_max`, `price_currency`, `attr[{key}][]`, `in_stock`, `on_sale`, `rating` and `f[{key}]` (plus `q` on search). Malformed values fall back to the defaults instead of failing.

## Middleware

| Class | Alias | What it does |
|---|---|---|
| `Http\Middleware\HandleStorefrontInertiaRequests` | `ecommerce-storefront.inertia` | Renders into `inertia.root_view` and shares the `ecommerceStorefront` prop. |

The routes name the middleware by class; the alias is there for hosts that register the routes themselves.

## Publish tags

| Tag | Publishes to |
|---|---|
| `ecommerce-storefront-inertia-config` | `config/artisanpack/ecommerce-storefront-inertia.php` |
| `ecommerce-storefront-inertia-views` | `resources/views/vendor/ecommerce-storefront-inertia` |
| `ecommerce-storefront-inertia-lang` | `lang/vendor/ecommerce-storefront` |

## PHP classes

All under `ArtisanPackUI\EcommerceStorefrontInertia`.

| Class | Use |
|---|---|
| `EcommerceStorefrontInertiaServiceProvider` | `VERSION`, `PACKAGE_NAME`, `CONFIG_KEY`, `VIEW_NAMESPACE`, `LANG_NAMESPACE`, `satelliteDescriptor()` |
| `Inertia\Pages` | Page name constants (`PREFIX`, `CATALOG_INDEX`, `CATALOG_CATEGORY_SHOW`, `CATALOG_TAG_SHOW`, `SEARCH_INDEX`, `PRODUCT_SHOW`) and `isStorefrontPage( $name )` |
| `Support\StorefrontRoutes` | `STOREFRONT`, `ACCOUNT`, `prefix( $group )`, `name( $name, $group )`, `has( $name, $group )`, `url( $name, $parameters, $absolute, $group )`, `pathPrefix( $group )`, `middleware( $group )` |
| `Support\SharedProps` | `KEY`, `FILTER`, `resolve( $request )` |
| `Inertia\Presenters\LayoutPresenter` | `present( $user )`: the layout keys of the shared prop; `headerActions()`, `account( $user )`, `auth()` |
| `Inertia\Presenters\CurrencySwitcherPresenter` | `present()`: the currency switcher |
| `Inertia\Presenters\MoneyPresenter` | `present( $amount, $currency, $locale, $equivalent, $equivalentCurrency )`, `MINUS` |
| `Inertia\Presenters\PricePresenter` | `present( ?DisplayPrice $price, $showTax, $locale )`, `percentOff( $price )`, `taxNote( $price )` |
| `Inertia\Presenters\StockStatusPresenter` | `present( StockStatus\|Product\|ProductVariant\|null $stock, $showCount )`, `status()`, `label()`, `STATES` |
| `Inertia\Presenters\RatingSummaryPresenter` | `present( $rating, $count, $href )`, `format( $rating )` |
| `Inertia\Presenters\ProductCardPresenter` | `present( $product, $currency, $price, $stock, $quickAdd, $headingLevel )`, `fields()`, `relations()`, `quickAddable( $product )`, `FILTER` |
| `Inertia\Presenters\CategoryGridPresenter` | `present( $parent, $limit, $columns, $showCounts, $showImages, $heading )` |
| `Inertia\Presenters\GalleryPresenter` | `present( $images, $name, $active, $thumbnails, $zoom )` |
| `Inertia\Presenters\OptionsPresenter` | `swatches( $options )`, `swatch( $swatch )` (a stored swatch as a safe `{ color, image }`), `chosenLabel( $swatches )`, `choiceCards( $options )`, `selectOptions( $options, $valueKey, $labelKey )` |
| `Inertia\Presenters\AddressPresenter` | `present( $address, $showPhone )` |
| `Inertia\Presenters\AddressFormPresenter` | `present( $country, $withName, $requireName )`, `fields()`, `format( $country )`, `FIELDS` |
| `Inertia\Presenters\PriceRangePresenter` | `present( $min, $max, $currency, $step, $from, $to )` |
| `Inertia\Presenters\Catalog\CatalogListing` | `new CatalogListing( $scope, $query )`: a product listing narrowed by `category`, `tag`, `featured` or `ids` (and `heading`, `filterable`), read from a query string; `props()`, `state()`, `pagination( $paginator )`, `MAX_ATTRIBUTE_FILTERS`, `MAX_ATTRIBUTE_VALUES` |
| `Inertia\Presenters\Catalog\SearchListing` | The search page's listing: `new SearchListing( $scope, $query )`, `props()`, `state()`, `normalizeTerm( $term )`, `MAX_TERM_LENGTH`, `MAX_RESULTS` |
| `Inertia\Presenters\Catalog\CatalogPagePresenter` | `catalog()`, `category( $category )`, `tag( $tag )`: the pages' headers and breadcrumbs |
| `Inertia\Presenters\Catalog\ProductGridPresenter` | `present( $options )`: a fixed product grid for blocks (`source`, `category`, `tag`, `ids`, `sort`, `limit`, `columns`, `showPrice`, `showRating`, `showAddToCart`, `heading`); `SOURCES`, `SORTS`, `MAX_LIMIT` |
| `Inertia\Presenters\Catalog\HeaderSearchPresenter` | `present( $term )`: the header search suggestions; `highlight( $text, $term )`, `MIN_LENGTH`, `LIMIT` |
| `Support\SafeHtml` | `clean( $html )`: rich text (category and product descriptions, filtered HTML) through `kses()` with the storefront's allow list |
| `Support\ProductViewGuard` | `shouldRecord( $request )`: whether a product page request records a view (not partial reloads, prefetches, same-page query visits or the load after a write); `skipNext()`, `SESSION_KEY` |
| `Support\DisplayData` | `for( $product )`: a copy of a product with its display relations loaded |
| `Inertia\Presenters\ProductPagePresenter` | `present( $product, $request )`, `find( $slug )`, `variant( $product, $value )`, `sections( $product, $request )`, `showsReviews( $product )`, `related( $product, $sections )`, `soldOut( $product, $variant, $form )`, `defaultSections()` |
| `Inertia\Presenters\ReviewsPresenter` | `present( $product, $request )`, `eligibility( $product )`, `reasonMessage( $reason )`, `normalizedRating( $value )`, `perPage()`, `PAGE_NAME`, `RATING_PARAMETER` |
| `Inertia\Presenters\RelatedProductsPresenter` | `present( $product, $type, $limit, $heading, $columns )`, `heading( $type )` |
| `Inertia\Presenters\RecentlyViewedPresenter` | `present( $product, $limit, $columns, $heading )`, `MAX_IDS` |
| `Registries\ProductFormRegistry` | `register( $typeKey, $formClass )`, `has()`, `all()`, `keyFor( $product )`, `for( $product )`, `OPTIONS_FORM` |
| `Forms\PurchaseForm` | The base of a purchase form (extend it for a product type): `props( $state )`, `present( $state )`, `prepare( $input )`, `rules()`, `messages()`, `attributes()`, `lines( $input )`, `blockedReason()`, `outOfStock()`, `offersBackInStock()`, `notifyVariant()`, `addToCartActions()`, `addedDetails( $items )`, `backInStockEnabled( $product )`, `money( $money )` |
| `Forms\SimpleForm`, `VariableForm`, `GroupedForm`, `BundledForm`, `DigitalForm`, `OptionsForm` | The core purchase forms |
| `Support\CartAdditions` | `add( $lines )`: adds lines under `ecommerce.cart.mutate`, keeping each refusal on its field; `feedback( $name, $details )`: the `cart.after_add` feedback; `pull()` |
| `Support\StorefrontNavigation` | `header()`, `footer()`, `mark( $name )` |
| `Support\StorefrontCart` | The shopper's cart (scoped): `current( $create )`, `remember()`, `refresh()`, `count()`, `customer()`, `subject()`, `currency()`, `rememberCurrency( $code )` |
| `Support\StorefrontContext` | The page being rendered and its product, category, tag or order (scoped) |
| `Support\StorefrontRateLimits` | `attempt( $policy, $callback, $subject, &$retryAfter )`: runs an action through an engine rate limit, queueing a "Slow down" toast when throttled |
| `Support\CategoryPaths` | The category tree (scoped): `nodes()`, `node()`, `bySlug()`, `ancestry()`, `path()`, `url()`, `children()`, `descendants()`, `subtreeTotals()` |
| `Support\StorefrontCache` | The category and filter count cache: `remember()`, `key()`, `flush()`, `ttl()` |
| `Support\GridColumns` | `clamp( $columns )` |
| `Support\ProductImages` | `card()`, `gallery()`, `withVariants()`, `media()`, `preload()`, `preloadCards()`, `safeUrl()`, `safeSrcset()`, `dimensions()`, `fake()` |
| `Support\AddressFormats` | `regions()`, `regionName()`, `postcodeLabel()`, `postcodeHint()`, `postcodePattern()`, `postcodeIsValid()` |
| `Support\Countries` | `name( $code, $locale )`, `options( $locale )` |
| `Support\CurrencyNames` | `name()`, `symbol()`, `label()` |
| `Support\SafeUrl` | `href( $url )`: the URL when its scheme is safe for a link |
| `Support\ToastPayload` | `make( $color, $title, $description, $options )`, `isValid( $toast )` |
| `Support\TextDirection` | `for( $locale )`: `rtl` or `ltr` from `storefront.rtl_locales` |
| `Support\Toasts` | `success()`, `warning()`, `error()`, `push( $color, $title, $description, $options )`, `pull()` |
| `Support\Translations` | `catalogue( $locale )`, `json( $locale )`, `direction( $locale )`, `htmlLang( $locale )`, `flush()` |
| `Testing\DemoStore` | `OPTIONS`, `seed( $fresh )`: the fixed demo store shared by tests, stories and the parity gates |

## TypeScript exports

From `@artisanpack-ui/ecommerce-storefront-core`.

### Pages

| Export | Kind | What it is |
|---|---|---|
| `ECOMMERCE_STOREFRONT_PAGE_PREFIX` | Constant | `'EcommerceStorefront/'` |
| `isEcommerceStorefrontPage(name)` | Function | Whether a page name is the storefront's |
| `createPageResolver(pages, options?)` | Function | Builds `(name) => Promise<page>` from loaders; `options.base` strips a folder from the keys |
| `EcommerceStorefrontPageNotFoundError` | Class | Thrown for an unknown page; has `pageName` |
| `PageLoader<TPage>` | Type | A page module loader |
| `PageResolverOptions` | Type | `{ base?: string }` |

### Translations

| Export | Kind | What it is |
|---|---|---|
| `__(key, replace?)` | Function | Translates a string |
| `trans_choice(key, count, replace?)` | Function | Translates a string with plural forms |
| `loadTranslations(root?, locale?)` | Function | Reads the translations the root view embedded |
| `setTranslations(translations, locale?)` | Function | Sets the translations (tests, stories, server rendering) |
| `getLocale()` | Function | The locale plural rules follow |
| `makeReplacements(line, replace?)` | Function | Replaces `:name`, `:Name` and `:NAME` |
| `choose(line, count, locale)` | Function | Picks a plural form, as Laravel's `MessageSelector` |
| `pluralIndex(locale, count)` | Function | The plural form index for a locale |
| `TRANSLATIONS_ELEMENT_ID` | Constant | `'ecommerce-storefront-translations'` |
| `Replacements` | Type | Placeholder values |

### Money

| Export | Kind | What it is |
|---|---|---|
| `subunit(currency)` | Function | Minor-unit digits of a currency |
| `toDecimal(value, scale, trimZeros?)` | Function | Scaled integer to a decimal string |
| `fromDecimal(input, scale)` | Function | Typed text to a scaled integer |
| `toMajor(minor, currency)` | Function | Minor units to a major-unit string |
| `toMinor(major, currency)` | Function | Typed major units to minor units |
| `formatMoney(minor, currency, locale?)` | Function | Formats an amount, with U+2212 for negatives |
| `PERCENT_SCALE` | Constant | `7` |
| `MINUS` | Constant | `'−'` |
| `InvalidAmountError` | Class | Thrown for text that isn't a valid amount |

### Hooks and registries

| Export | Kind | What it is |
|---|---|---|
| `HOOKS` | Constant | The client hook names |
| `CLIENT_HOOK_PREFIX` | Constant | `'ap.ecommerceStorefront.'` |
| `createRegistries()` | Function | The registries handed to `HOOKS.register` |
| `createClientRegistry()` | Function | A keyed, ordered registry |
| `RegistryError` | Class | Thrown for an invalid registration |
| `ClientRegistry`, `EcommerceStorefrontRegistries`, `RegistryEntry`, `RegisterOptions` | Types | The registry contracts (`productForms`, `paymentDrivers`, `headerActions`, `productCardActions`, `addToCartActions`, `productSections`) |
| `EcommerceStorefrontHookName` | Type | A client hook name |

### Prop types

| Export | What it is |
|---|---|
| `EcommerceStorefrontSharedProps` | The `ecommerceStorefront` prop |
| `StorefrontPageProps<TProps>` | A page's props plus the shared ones |
| `StorefrontRouteGroup` | One route group's `namePrefix` and `base` |
| `StorefrontToast` | A queued toast (`title`, `description`, `color`, and optionally `variant`, `id`, `icon`, `action`) |
| `StorefrontLayout`, `StorefrontNavLink`, `StorefrontFooterColumn`, `StorefrontFooterLink`, `StorefrontHeaderAction` | The layout keys of the shared prop |
| `StorefrontMoney`, `StorefrontPrice`, `StorefrontPriceKind`, `StorefrontStockStatus`, `StorefrontStockStatusKey`, `StorefrontRatingSummary`, `StorefrontStatusColor` | Money, price, stock and rating |
| `StorefrontProductCard`, `StorefrontProductCardCta`, `StorefrontImage` | A product card |
| `StorefrontCategoryGrid`, `StorefrontCategoryTile` | A category grid |
| `StorefrontGallery`, `StorefrontGalleryItem` | A product gallery |
| `StorefrontSwatchOption`, `StorefrontChoiceCardOption`, `StorefrontSelectOption` | Choice options |
| `StorefrontAddress`, `StorefrontAddressForm`, `StorefrontAddressFormat`, `StorefrontAddressFormField`, `StorefrontAddressFieldName`, `StorefrontAddressValues` | Addresses and the address form |
| `StorefrontPriceRange` | The price filter |
| `StorefrontCatalogListing`, `StorefrontSearchListing`, `StorefrontListingState`, `StorefrontListingOption`, `StorefrontPagination`, `StorefrontSearchEmptyState` | A product listing and the search page's |
| `StorefrontFilterGroup`, `StorefrontChoiceFilterGroup`, `StorefrontOptionsFilterGroup`, `StorefrontToggleFilterGroup`, `StorefrontPriceFilterGroup`, `StorefrontFilterOption`, `StorefrontActiveFilter` | The listing's filters |
| `StorefrontCatalogHeader`, `StorefrontCategoryHeader`, `StorefrontTagHeader`, `StorefrontSubcategory`, `StorefrontBreadcrumb` | The catalog, category and tag pages' headers |
| `StorefrontProductGrid` | A product grid block |
| `StorefrontHeaderSearchResults`, `StorefrontSearchProductSuggestion`, `StorefrontSearchCategorySuggestion`, `StorefrontHighlightPart` | The header search box's suggestions |
| `CatalogIndexPageProps`, `CatalogCategoryShowPageProps`, `CatalogTagShowPageProps`, `SearchIndexPageProps` | The catalog, category, tag and search pages' props |
| `StorefrontCurrencySwitcher`, `StorefrontCurrencyItem` | The currency switcher |
| `StorefrontEmptyStateProps`, `StorefrontQuantityProps`, `StorefrontRatingInputProps`, `StorefrontSearchBoxProps`, `StorefrontSkeletonProps`, `StorefrontFieldProps`, `StorefrontFieldControl` | The options of the components with no server data |
| `ProductShowProps`, `ProductShowPageProps`, `StorefrontProductSection` | The product page (`EcommerceStorefront/Product/Show`) |
| `StorefrontPurchaseForm`, `StorefrontPurchaseFormProps`, `StorefrontPurchaseFormBase`, `StorefrontPurchaseFormRedraw`, `StorefrontBackInStock` | A purchase form, its shared props and the "Notify me" signup |
| `StorefrontSimpleFormProps`, `StorefrontVariableFormProps`, `StorefrontVariationGroup`, `StorefrontVariationOption`, `StorefrontVariantRow`, `StorefrontGroupedFormProps`, `StorefrontGroupedRow`, `StorefrontBundledFormProps`, `StorefrontDigitalFormProps`, `StorefrontOptionsFormProps`, `StorefrontOptionField`, `StorefrontOptionFieldType`, `StorefrontOptionChoice` | The core purchase forms |
| `StorefrontProductReviews`, `StorefrontReview` | The reviews section |
| `StorefrontRelatedProducts`, `StorefrontRecentlyViewed` | Related products and the recently viewed row |

`TOASTER_PLACEMENTS` (constant): the toaster's placements, `top-end` from 768px (`desktopQuery`) and `bottom` below.

### Stylesheet

`@artisanpack-ui/ecommerce-storefront-core/storefront.css`: the storefront's `ec-*` styles, the same as ecommerce-storefront-livewire's.
