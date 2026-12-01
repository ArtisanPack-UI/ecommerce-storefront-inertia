---
title: Extending
menu_order: 50
meta_description: How satellites and host apps add purchase forms, page sections, checkout steps, menu entries and client components to the Inertia storefront.
---

# Extending

Other packages (satellites) and host applications extend the storefront from PHP, through registries and filters, and from JavaScript, through client hooks and registries. Nothing here requires publishing views or forking the React or Vue pages.

## In this section

- [Navigation](extending/navigation.md): change the header navigation, the footer's link columns and the header's action slots.
- [Catalog and product cards](extending/catalog.md): add badges and actions to product cards, and change the catalog's sorts and filters.
- [Product forms](extending/product-forms.md): add the purchase form for your own product type.
- [Product page](extending/product-page.md): add sections, highlights, buttons beside "Add to cart" and the sold-out notice.
- [Cart sections](extending/cart-sections.md): add a section below the cart.
- [Checkout steps](extending/checkout-steps.md): add a step to the checkout.
- [Account menu](extending/account-menu.md): add an entry to the account navigation, and an account page of your own.
- [Addresses](extending/addresses.md): change the regions, postcode formats and postcode examples of the address forms.
- [Client hooks](extending/client-hooks.md): register React or Vue components and filter page props and toasts from JavaScript.

Payment drivers have their own page: [Payment drivers](checkout/payment-drivers.md). The commerce blocks have their own section: [Visual editor](visual-editor.md).

Every server filter and action the storefront fires is listed in the [hooks reference](reference/hooks.md). Every public PHP class and method is in the [PHP API reference](reference/php-api.md), and every `-core` export in the [TypeScript reference](reference/typescript.md).

## Three kinds of extension point

**Server registries** are singletons. Resolve one from the container and register in your service provider's `boot()`. A registry entry names the key of the client component that draws it:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;

public function boot(): void
{
	app( ProductFormRegistry::class )->register( 'subscription', SubscriptionForm::class );
}
```

| Registry | Adds |
| --- | --- |
| `ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry` | The purchase form for a product type. See [Product forms](extending/product-forms.md). |
| `ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry` | The payment UI for a gateway's client-render `driver`. See [Payment drivers](checkout/payment-drivers.md). |
| `ArtisanPackUI\Ecommerce\Registries\AccountMenuRegistry` (engine) | An entry in the account navigation. See [Account menu](extending/account-menu.md). |

**Server filters and actions** use `artisanpack-ui/hooks`. Every storefront hook starts with `ap.ecommerceStorefrontInertia.`. Register them with `addFilter()` and `addAction()`, usually in `boot()`. Filters change what the server sends: the navigation, product cards, catalog sorts and filters, product page and cart sections, checkout steps, SEO tags, the commerce blocks and more.

```php
use ArtisanPackUI\Ecommerce\Models\Product;

addFilter( 'ap.ecommerceStorefrontInertia.catalog.productCard', function ( array $card, Product $product ): array {
	if ( $product->created_at?->isAfter( now()->subDays( 14 ) ) ) {
		$card['badges'][] = __( 'New' );
	}

	return $card;
} );
```

A filter receives the value first and must return it. Every extra argument is passed to the callback, so declare only the ones you need. What happens to a value of the wrong type depends on the filter. Some fall back to the storefront's own value, such as the product card or an order's status label. Lists such as the navigation, the footer links, and the product and cart sections become empty, so returning `null` from `layout.navigation` leaves the header with no navigation links (`StorefrontNavigation::header()` returns an empty list). Entries in a list that don't match the documented shape are dropped. Always return the value you received, changed or not.

**Client hooks and registries** use `@artisanpack-ui/hooks-js`. The React and Vue storefronts fire the hooks named in `HOOKS` from `@artisanpack-ui/ecommerce-storefront-core`. `HOOKS.register` hands you the client registries, where you register the React or Vue component for each key your server side names:

```ts
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS } from '@artisanpack-ui/ecommerce-storefront-core';
import SubscriptionForm from './SubscriptionForm';

addAction(HOOKS.register, (registries) => {
  registries.productForms.register('subscription', SubscriptionForm);
});
```

Most extensions use both halves: the server decides whether a form, section, step or button applies to the page and sends its props, and the client registry says which component draws it. See [Client hooks](extending/client-hooks.md).

## Coming from the Livewire storefront

The extension points match `ecommerce-storefront-livewire`'s, with these differences:

- **Hooks are named `ap.ecommerceStorefrontInertia.*`** on the server, in place of `ap.ecommerceStorefrontLivewire.*`. The arguments and value shapes are the same unless a page here says otherwise. Client hooks are named `ap.ecommerceStorefront.*`.
- **Hooks that took a Blade view name or HTML now take a client component key.** That is `header.actions`, `product.sections`, `product.soldOut`, `product.addToCartActions`, the product card's `actions` and `cart.sections`. Register the component under that key in the matching client registry.
- **Purchase forms are PHP classes, not Livewire components.** A form builds props and turns a submission into cart lines; its React or Vue component draws it. See [Product forms](extending/product-forms.md).
- **There are no Blade components to reuse.** The React and Vue storefronts are built from the ArtisanPack UI design system's components ([React](https://docs.artisanpackui.dev/react/home), [Vue](https://docs.artisanpackui.dev/vue/home)) and the storefront's stylesheet. Build your components from the same pieces and they match. `-core` also gives you the storefront's translations (`__()`, `trans_choice()`), money helpers (`formatMoney()`, …) and prop types.

## Other filters

These filters are documented with the feature they change:

| Filter | Changes | See |
| --- | --- | --- |
| `ap.ecommerceStorefrontInertia.sharedProps` | The `ecommerceStorefront` prop every page receives | [Shared props](frontend/shared-props.md) |
| `ap.ecommerceStorefrontInertia.layout.viteEntries` | The Vite entries the root view loads | [Root view](frontend/root-view.md) |
| `ap.ecommerceStorefrontInertia.seo.meta`, `.seo.schema` | The page's meta tags and JSON-LD | [SEO](seo.md) |
| `ap.ecommerceStorefrontInertia.blocks`, `.patterns`, `.templates` | The commerce blocks, patterns and default templates | [Blocks](visual-editor/blocks.md), [Templates and patterns](visual-editor/templates.md) |
| `ap.ecommerceStorefrontInertia.checkout.paymentMethod` | A payment method card's description and icon | [Payment drivers](checkout/payment-drivers.md) |
| `ap.ecommerceStorefrontInertia.order.statusLabel` | The order status a shopper reads | [Hooks reference](reference/hooks.md) |
| `ap.ecommerceStorefrontInertia.recentlyViewed.productIds` | The shopper's recently viewed products (the recently-viewed satellite fills it) | [Hooks reference](reference/hooks.md) |

The storefront also fires three actions during checkout: `ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder`, `.checkout.marketingConsentPending` and `.checkout.paymentMismatch`. See [Checkout](checkout.md) and the [hooks reference](reference/hooks.md).

## Rules every extension follows

- **Register your client component under the key the server names.** A server entry whose key has no client component draws nothing. Register in `HOOKS.register`, which fires once before the first storefront page renders.
- **Decide on the server.** Whether a section, button or step shows for this shopper, and what it shows, is decided on the server. Hiding something on the client is never a check, and every route your component calls must check its own rules.
- **Send plain values.** Section and step props are sent to the browser as they are. The storefront drops anything that isn't a scalar, `null` or an array of them, but never send secrets or internal records.
- **Translate labels per request.** Build labels with `__()` inside the filter callback (or pass a closure where a registry takes one), so they follow the request's locale. On the client, translate with `__()` from `-core`.
- **A later registration with the same key replaces an earlier one,** on the server and in the client registries. The storefront registers its core product forms and payment drivers only for keys nobody registered first, so a satellite's registration wins either way. The exception is a driver listed in the `payments.drivers` config: the storefront registers it when it boots, over any registration of the same key made before then, and without a props builder. Leave a satellite's driver out of `payments.drivers`.
- **Write back with a redirect.** A component that changes data should post to a route that ends with a redirect back, so the page sends fresh props. Queue a toast with `ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts` to tell the shopper what happened. See [Toasts](frontend/toasts.md).
