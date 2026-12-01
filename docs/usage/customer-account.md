---
title: Customer Account
menu_order: 40
meta_description: The customer account pages, their routes and menu, the host's sign-in links, downloads, profile saves and claiming guest orders.
---

# Customer Account

The signed-in shopper's own pages: a dashboard, order history, an address book, downloads and license keys, a profile with notification preferences, and a page to claim guest orders. They live at `/account` (`account.route_prefix`), under route names starting `artisanpack.ecommerce.account.` (`account.route_name_prefix`).

## Routes

| Path | Method | Route name | Page or result |
| --- | --- | --- | --- |
| `/` | GET | `dashboard` | `Account/Dashboard` |
| `/orders` | GET | `orders.index` | `Account/Orders` |
| `/orders/{order}` | GET | `orders.show` | `Account/OrderShow` |
| `/orders/{order}/buy-again` | POST | `orders.buy-again` | Back, with the cart drawer open |
| `/addresses` | GET | `addresses` | `Account/Addresses` |
| `/addresses` | POST | `addresses.store` | Back |
| `/addresses/{address}` | PATCH | `addresses.update` | Back |
| `/addresses/{address}` | DELETE | `addresses.destroy` | Back |
| `/addresses/{address}/default` | POST | `addresses.default` | Back |
| `/downloads` | GET | `downloads` | `Account/Downloads` |
| `/downloads/{download}/link` | POST | `downloads.link` | A fresh signed link |
| `/downloads/{download}` | GET | `downloads.file` | The file, as an attachment (signed) |
| `/downloads/{download}/stream` | GET | `downloads.stream` | The file, for the browser's player (signed) |
| `/profile` | GET | `profile` | `Account/Profile` |
| `/profile` | PATCH | `profile.update` | Back |
| `/profile/preferences` | PATCH | `profile.preferences` | Back |
| `/claim` | GET | `claim` | `Account/Claim` |
| `/claim` | POST | `claim.store` | Back |

Writes are form posts that redirect back with a toast. Their errors come back in the page's `errors` prop.

## Configuration

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'account' => [
	'route_prefix'                  => 'account',
	'route_name_prefix'             => 'artisanpack.ecommerce.account.',
	'middleware'                    => [ 'web', 'auth' ],
	'claim_requires_verified_email' => true,
],
```

The account routes always need a signed-in user. Add `verified` to `middleware` if your app verifies emails and you want only verified users in. `claim_requires_verified_email` is described under [Claiming guest orders](#claiming-guest-orders). See [Configuration](../reference/configuration.md) for every key.

## Your app's sign-in and profile screens

The storefront doesn't own sign-in, registration, sign-out, or the email and password screens. It links to your routes, named in the `auth` config:

| Key | Default | Used for |
| --- | --- | --- |
| `auth.login_route` | `login` | "Sign in" links in the header, checkout and order lookup |
| `auth.register_route` | `register` | "Create an account" links at checkout and on the confirmation |
| `auth.logout_route` | `logout` | The account menu's "Sign out", which posts to it |
| `auth.profile_route` | `settings.profile` | The dashboard and profile's link to the email screen |
| `auth.password_route` | `settings.password` | The dashboard and profile's link to the password screen |

A route name that doesn't exist hides its link. See [Orders](orders.md#private-pages-and-browser-history) for clearing the encrypted browser history on sign-out.

## The account shell

Every account page carries a `shell` prop, built by `AccountShellPresenter`. The React and Vue pages draw it as the frame around the page:

| Key | Holds |
| --- | --- |
| `title` | The page's one `h1` (the greeting on the dashboard, "Order {number}" on an order). |
| `shopper` | Who is signed in: `name`, `email` and up to two `initials`. |
| `entries` | The account menu: `key`, `label`, `url`, `icon` and `active`. |
| `signOutUrl` | Where "Sign out" posts, or `null` to leave it out. |

The menu lists the storefront's own pages first, at positions 10 to 60: dashboard, orders, addresses, downloads, profile, and "Claim an order", which only shoppers who may claim see. Then it adds the entries satellites register with the engine's `AccountMenuRegistry` that the shopper may see, sorted by `position`. The engine's own `ecommerce.account.*` entries for these pages are left out, since the storefront has its own. An order's page keeps "Orders" active.

## Dashboard

A greeting (the page's heading), the three latest orders, the default shipping and billing addresses, how many downloads are still usable, links to the other account pages and to your profile and password screens. When the account's email has unclaimed guest orders and the shopper may claim them, it prompts them to (`claimable`, `claimUrl`). If the engine fails, the page still renders with `failed` set.

## Orders

Order history lists the shopper's orders newest first, ten to a page (`?page=`), with the number, date, status, total and item count. Filter with `?status=open`, `completed` or `cancelled`; any other value shows every order.

An order's page shows the lines, totals, addresses, payment method, shipments with their tracking and progress (Placed, Shipped, In transit, Delivered), refunds, the notes the store shared, and downloads. An order that isn't the shopper's (another customer's, or a guest's) is a 404.

**Buy again** posts to `orders.buy-again`. It adds the lines that can still be bought, at today's prices, skips free gifts, and opens the cart drawer. A toast names the lines that couldn't be added. It counts against the `ecommerce.cart.mutate` limit.

## Addresses

One card per address with its default badges. The page sends each address with its form values, so the client edits in a dialog and posts back:

- `addresses.store` (POST) and `addresses.update` (PATCH) take the address fields, `label`, `is_default_shipping` and `is_default_billing`.
- `addresses.destroy` (DELETE) deletes an address.
- `addresses.default` (POST) takes `type`, `shipping` or `billing`.

The shopper's first address becomes the default for both. Errors come back keyed by field (`city`, `postal_code`, `label`). An address that isn't the shopper's is a 404. Writes go through the engine's `CustomerAddressService` and count against the `ecommerce.cart.mutate` limit for the signed-in shopper.

## Downloads and license keys

The downloads page lists each file the shopper may download, with its version, downloads left, expiry and order, and a download button (or a play button for a streaming-only file), or an "Expired" or "No downloads left" state. License keys follow, with their product, state and activations. Both lists page separately (`?downloads=` and `?licenses=`).

The file routes are plain responses, not Inertia pages, and only accept temporary signed links, so another site can't build a link that spends a download:

| Route | Link lasts | An expired or altered link |
| --- | --- | --- |
| `downloads.file` | 10 minutes | Goes back to the downloads page with a toast. |
| `downloads.stream` | 4 hours | Is a 403, since a media player can't follow a redirect. |

The page signs fresh links on each visit. When it has been open longer than that, **Download** posts to `downloads.link`, which signs a new link and sends the browser there. Another customer's file is a 404; one that is expired or used up goes back to the downloads page with a toast saying why.

To link to a file from your own page, sign the URL yourself:

```php
use Illuminate\Support\Facades\URL;

$url = URL::temporarySignedRoute( 'artisanpack.ecommerce.account.downloads.file', now()->addMinutes( 10 ), [ 'download' => $download->id ] );
```

> **Note:** A request to a valid `downloads.file` or `downloads.stream` link with the shopper's session counts as a download. Prefetches, from the browser or Inertia's `<Link prefetch>` (both send `Purpose` or `Sec-Purpose: prefetch`), get an empty 204 answer and spend nothing. Render the links as a plain `<a>` anyway: a prefetch that sends neither header, from a browser extension or your own `fetch()`, would still count.

## Profile

The profile is the engine customer's first and last name, phone and marketing consent. Email and password stay on your app's screens, linked from here.

`profile.update` (PATCH) must send all four fields, `first_name`, `last_name`, `phone` and `accepts_marketing`. A save that leaves one out is refused, so a partial form can't blank the shopper's names or withdraw their consent. Withdrawing consent also switches marketing off on every channel.

`profile.preferences` (PATCH) sends `preferences`, a switch per channel and category. Order and account messages are always sent, and marketing can't be switched on without consent.

Both saves count against the `ecommerce.cart.mutate` limit for the signed-in shopper.

## Claiming guest orders

The shopper gives one guest order's number and the postcode it was shipped to (`order_number` and `postal_code`, posted to `claim.store`). When they match an unclaimed guest order under the account's email, the engine moves every unclaimed guest order under that email into the account. The page's `claimed` prop then names the order and how many were claimed. Any miss gives one message, `failure`, so a guess can't tell a wrong number from a wrong postcode or someone else's order. Attempts count against `ecommerce.claim.attempt` and the engine's own failed-attempt cap.

Because one claim takes every guest order under the email, only an account that has proved it owns that email may claim (`OrderAccess::canClaim()`):

- With `account.claim_requires_verified_email` on (the default), the user model must implement `MustVerifyEmail` and the user must have verified.
- With it off, only an unverified `MustVerifyEmail` user is refused. Turn it off only when your user model doesn't verify emails and you accept that any account can claim orders placed with its address.

The customer record's email must also be the user's current, verified email.

## Users without a customer record

A signed-in user with no engine customer record yet sees empty pages, and gets a record on their first save (an address or their profile). When the user model implements `MustVerifyEmail`, the record is created only once their email is verified.
