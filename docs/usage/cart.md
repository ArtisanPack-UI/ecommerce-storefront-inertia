---
title: Cart
menu_order: 20
meta_description: The cart page, the cart drawer, what happens after Add to cart, coupons, shipping estimates and the cart merge prompt.
---

# Cart

The cart page (`/shop/cart`, route `cart`, page `EcommerceStorefront/Cart/Index`), the cart drawer that opens from any page, and the prompt shown when a shopper signs in with a guest cart in another currency. Every change runs on the engine's `StorefrontCartService`.

## The cart page

- "Your cart" with the number of items, then the lines with their image, name, options, unit price, a quantity stepper, line total and a "Remove" button, then "Continue shopping".
- The order summary beside the lines on wide screens (below them on phones).
- A coupon field, the engine's message under it, and the applied coupon as a chip with a remove button.
- Totals: subtotal, each promotion's discount, shipping (the chosen estimate, "Free", or "Calculated at checkout"), tax (marked estimated until the engine knows a destination) and total.
- A shipping estimate by country, region and postcode, in an "Estimate shipping" disclosure. The rate chosen here carries into checkout.
- "Checkout", the cart's one primary button.
- Sections below the cart: cross-sells by default.

Each line's options read as a short summary ("Size: 16 × 20 in · Frame: Black oak"). With engine 1.4 the rows come from the engine's `LineOptionDescriber`, so a product type that implements `DescribesLineOptions` supplies its own labels. The cart drawer and the checkout summary show the same summary.

Lines that can't be bought are flagged with the reason and a "Remove" button. A line asking for more than the stock left says so ("Only 2 are left in stock.") and keeps its stepper so it can be lowered. Until those lines are removed or lowered, "Checkout" is disabled and says why (the `checkoutBlocked` prop is `unsellable` or `short`). A free gift from a promotion shows "Free" and has no stepper.

## Changing the cart

Each change is a form post that redirects back. A refusal from the engine comes back as a validation error on the field it concerns.

| Route | Method | Sends | Does |
| --- | --- | --- | --- |
| `cart.lines.update` | PATCH | `quantity` | Changes a line's quantity. `0` removes it. Errors are keyed `quantities.{line}`. |
| `cart.lines.destroy` | DELETE | Nothing | Removes a line and keeps it for "Undo". |
| `cart.undo` | POST | Nothing | Adds the line removed last back. |
| `cart.coupon` | POST | `code` | Applies a coupon. Errors are keyed `code`. |
| `cart.coupon.destroy` | DELETE | `code` | Removes a coupon. |
| `cart.shipping-rates` | POST | `country`, `region`, `postcode` | Quotes shipping rates (JSON, below). |
| `cart.shipping` | POST | The destination and `rate` | Chooses a rate. |

Changes count against the engine's `ecommerce.cart.mutate` limiter; coupons count against `ecommerce.coupon.attempt`. Each redirect brings the page's `feedback` prop: an `announcement` for a polite live region ("Cart updated.", "Coupon applied."), the line just removed, and the id of a line just restored, so the page can move focus there.

**Remove and undo.** Removing a line queues an inverse toast, "{name} was removed from your cart.", with an **Undo** action. The action posts to `cart.undo`: a toast action with `method: 'post'` is sent as a form post rather than a link. Every removal toast shares one id, so the newest replaces the last and Undo always restores the line removed last. See [Toasts](../frontend/toasts.md).

**Shipping quotes.** `cart.shipping-rates` changes nothing, so it answers JSON instead of redirecting:

```json
{
    "rates": [
        {
            "id": "standard",
            "label": "Standard",
            "amount": { "amount": 500, "currency": "USD", "formatted": "$5.00", "magnitude": "$5.00", "negative": false, "equivalent": null }
        }
    ],
    "announcement": "1 shipping option found."
}
```

The rate `id` is whatever the engine's rate gives. An empty `rates` list comes with "No shipping options for this address."

Bad input is a `422` with `errors.country`, `errors.region` or `errors.rate`. A rate provider that fails is a `422` on `rate`, since the shopper can still check out. Over the rate limit, the answer is a `429` with `rates: null` and the "Slow down" toast in `toasts`, for the page to show. The `StorefrontShippingQuote` type in `-core` describes the answer.

## Sections below the cart

The `ap.ecommerceStorefrontInertia.cart.sections` filter lists the sections below the cart, each with a `component` key in the `cartSections` client registry and its `props`. The built-in `related-products` section shows the cart's cross-sells, which arrive as the deferred `relatedProducts` prop (group `related`), so they don't hold up the page. See [Extending](../extending.md) for adding a section.

## The cart drawer

The drawer lives in the layout and opens from any page. Its lines aren't sent with every page. They come in the optional top-level `ecommerceStorefrontCart` prop, which the drawer asks for with a partial reload when it opens:

```ts
import { router } from '@inertiajs/react'; // or '@inertiajs/vue3'

router.reload({ only: ['ecommerceStorefront', 'ecommerceStorefrontCart'] });
```

That reload also refreshes the header cart count. Changes made in the drawer ask for the same props, so their redirect back brings the drawer up to date. Right after an add that opens the drawer, the prop comes with the page.

The drawer shows the lines with a quantity stepper and "Remove", the subtotal, "View cart" and "Checkout" links, and a free-shipping meter ("Add {amount} more for free shipping") when there is a threshold. The meter's threshold is `cart.free_shipping_threshold`: an amount in minor units in the base currency (`15000`), or a map of amounts per currency (`[ 'USD' => 15000, 'EUR' => 14000 ]`), as the engine's free-shipping method takes it. With `null`, the meter shows only when a promotion has made shipping free.

The header cart button links to the cart page, with a count badge. Where the drawer is on the page, it opens the drawer instead.

## After "Add to cart"

On the product page and a product card's quick add, `cart.after_add` decides what happens:

| Value | Result |
| --- | --- |
| `drawer` (default) | The next page opens the cart drawer (`ecommerceStorefront.cart.open`, and the product page's `feedback.openCart`). |
| `toast` | An "Added to your cart" toast naming the product, with a "View cart" action. |
| `none` | Only the cart count updates. |

**Buy again** on an account order opens the drawer the same way.

## Cart merge prompt

When a shopper signs in with a guest cart in one currency and an account cart in another, the engine doesn't merge them on its own. It parks the merge in the session, and the layout's `ecommerceStorefront.cartMerge` prop asks what to do. Same-currency carts are merged by the engine without asking.

The prompt is an alert dialog that Escape and the backdrop can't dismiss. Each choice posts its value as `resolution` to the prop's `url` (route `cart.merge`):

| Choice | Value | Result |
| --- | --- | --- |
| Keep {guest currency} | `keep_guest_currency` | The carts are combined in the guest cart's currency. |
| Switch to {account currency} | `switch_to_account_currency` | The carts are combined in the account cart's currency, which also becomes the shopper's display currency. |
| Don't merge | `cancel_merge` | The account cart is left as it was. |

Lines are re-priced in the kept currency; a line with no price in it is dropped. If the guest cart expired before the shopper chose, the prompt closes with "Your guest cart has expired." and the account cart is left unchanged. Once answered, `cartMerge` is `null` and the prompt closes. See [Guest checkout](../checkout/guest-checkout.md#cart-merge-on-sign-in).
