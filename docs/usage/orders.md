---
title: Orders
menu_order: 30
meta_description: The order confirmation page, guest order lookup, signed order links, who may open an order, and keeping order pages private.
---

# Orders

What a shopper sees after placing an order, and how a guest gets back to it later: the confirmation page, the guest order lookup and the signed order view. All three only read the order, so reloading them changes nothing.

| Path | Route name | Page |
| --- | --- | --- |
| `/shop/orders/{order}/confirmation` | `confirmation` | `EcommerceStorefront/Order/Confirmation` |
| `/shop/order-lookup` (GET) | `lookup` | `EcommerceStorefront/Order/Lookup` |
| `/shop/order-lookup` (POST) | `lookup.find` | None (redirect) |
| `/shop/order/{token}` | `order-view` | `EcommerceStorefront/Account/OrderShow` |

The signed-in shopper's own orders are in their account. See [Customer account](customer-account.md).

## Who may open an order

`ArtisanPackUI\EcommerceStorefrontInertia\Support\OrderAccess` decides:

- **The owner.** A signed-in shopper whose engine customer the order belongs to, and whom the engine's order policy allows to `view` it (`OrderAccess::owned()`).
- **Anyone with a signed link.** A valid order-view token from the engine's `OrderViewToken` names the order (`OrderAccess::signed()`). Tokens are `{id}-{expiry}-{signature}`, signed with the app key.

Anyone else gets a 404, not a 403, so an order's existence isn't given away. Orders are referenced by id in URLs; the order number is what the shopper reads.

## Order confirmation

The page a shopper lands on after placing an order, and can come back to. It shows "Thank you for your order", the order number, date and status, the lines, totals, addresses, payment method and any downloads the order unlocked.

Checkout sends the owner to `confirmation` with the order id. A guest gets the same URL with a signed `token` query string, valid for the engine's `checkout.order_view_ttl_days` (90 by default). Without one of the two, the page is a 404.

| Prop | Holds |
| --- | --- |
| `order` | The order's details (`StorefrontOrderDetails` in `-core`). |
| `owner` | `true` when the signed-in shopper owns the order. |
| `accountUrl` | The order in the owner's account. |
| `downloadsUrl` | The owner's downloads page. |
| `registerUrl` | "Create an account", for a guest who isn't signed in (`auth.register_route`). |
| `lookupUrl` | "Look up this order later", for a guest. |
| `catalogUrl` | "Continue shopping". |

URLs are `null` when they don't apply or their route isn't registered.

## Guest order lookup

A guest enters the email the order was placed with and its number. The form posts `email` and `order_number` to `lookup.find`:

- **A match** opens the order's signed page (`order-view`), with a token that stops working after `order_lookup.link_ttl_minutes` (60).
- **Any failure** (no such order, the wrong email, an anonymized order) gets one message, "We couldn't find an order with that email address and order number.", so the form can't tell anyone which order numbers exist. The order number field is marked invalid.
- **Rate limits.** Every attempt counts against the engine's `ecommerce.lookup.attempt` limiter, and the engine locks out an order number or email after repeated failures. A locked-out shopper is told how long to wait ("Too many attempts. Try again in 5 minutes.").

| Prop | Holds |
| --- | --- |
| `findUrl` | Where the form posts. |
| `loginUrl` | The host's sign-in page, for a guest (`auth.login_route`). |
| `failure` | The last attempt's failure: `message`, and `notFound` (mark the order number invalid). `null` otherwise. |

Validation errors land on the `email` and `order_number` fields.

## Signed order view

`order-view` shows an order opened with a signed token: from a lookup, or from a link in a guest's confirmation email. A malformed, tampered or expired token is a 404. It renders the account's order page (`Account/OrderShow`) with `readOnly` set: no **Buy again**, and a link back to the lookup instead. When the signed-in owner opens the link, they see the order as they would in their account.

The page's props:

| Prop | Holds |
| --- | --- |
| `order` | The order's details, plus `shipments` (each with its tracking and progress steps), `refunds` and `notes` (the notes the store shared with the customer). |
| `readOnly` | `true` for a guest viewing through a signed link. |
| `canBuyAgain`, `buyAgainUrl` | **Buy again**, for the owner. |
| `downloadsUrl`, `ordersUrl`, `lookupUrl` | Links back. |
| `storeName` | The store's name. |

The account's order route adds the account `shell` prop; the guest order view has none.

### Links in guest emails

The engine's guest emails link to its `checkout.order_view_url`. When you haven't set one, the storefront sets it to its `order-view` route when it boots, built from `app.url` (not the request, since the engine puts it into queued emails). So:

- set `APP_URL` correctly in each environment;
- to send guests somewhere else, set the engine's `artisanpack.ecommerce.checkout.order_view_url` yourself, and the storefront leaves it alone;
- with `storefront.routes_enabled` off, the storefront doesn't set it.

Email links last the engine's `checkout.order_view_ttl_days`.

## Order status labels

The status a shopper reads comes from the order's system status: "Awaiting payment", "Processing", "Completed", "Cancelled", "Refunded" or "Payment failed", shown with a color and an icon. Change the label with the `ap.ecommerceStorefrontInertia.order.statusLabel` filter. It gets the label and the order, and must return a non-empty string; anything else keeps the default:

```php
use ArtisanPackUI\Ecommerce\Models\Order;

addFilter( 'ap.ecommerceStorefrontInertia.order.statusLabel', function ( string $label, Order $order ): string {
	return 'processing' === $order->system_status ? __( 'Being packed' ) : $label;
} );
```

The label is used on the confirmation, the order pages and the account's order history.

## Private pages and browser history

The confirmation, lookup and order pages are private, like the cart, checkout and account pages. Their responses are sent with:

| Header | Value |
| --- | --- |
| `Cache-Control` | `no-store, private` |
| `X-Robots-Tag` | `noindex, nofollow` |
| `Referrer-Policy` | `same-origin` |

The referrer policy keeps a guest's signed URL out of the `Referer` header sent to other sites. The pages also carry `<meta name="robots" content="noindex, nofollow">`.

Inertia restores Back and Forward visits from the browser's history state without asking the server. So these pages are rendered with `Inertia::encryptHistory()`: without it, a guest's order, addresses and email would come back for the next person on a shared computer, even after the session or signed link had ended.

> **Note:** Clear that history when a shopper signs out. Call `Inertia::clearHistory()` in your logout action, so the encrypted pages can't be read with the new session's key.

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

Your own routes that show order data can use the same helper, `ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages`: `PrivatePages::render()` renders an Inertia page as private, and `PrivatePages::keep()` adds the headers to any response.
