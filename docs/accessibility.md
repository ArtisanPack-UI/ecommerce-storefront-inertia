---
title: Accessibility
menu_order: 70
meta_description: The storefront's WCAG 2.2 AA target, what the server and -core provide for it, what the React and Vue pages must keep, and how to report a problem.
---

# Accessibility

The storefront targets **WCAG 2.2 AA**, the same target and the same design as ecommerce-storefront-livewire 2.0. Every shopper flow (browsing, choosing options, the cart, checkout, the account and order lookup) is meant to work by keyboard and with a screen reader. The work is split between the packages: this Composer package and `-core` supply the text, labels, state and helpers, and the React and Vue packages render the markup. This page says what each part provides, what is known not to be covered, and how to report a problem.

## What the storefront provides

The pages port the Livewire storefront's behavior:

- **Skip link.** The layout's first tab stop is "Skip to content", which moves focus to the main content.
- **Cart drawer focus.** When the drawer opens (after "Add to cart" or from the header cart button), focus moves to its title, so screen readers announce "Your cart (n items)". Escape or "Close cart" closes it, and focus returns to the control that opened it.
- **Checkout focus.** After each step, focus moves to the next step's heading. A failed step shows an error summary ("There are 3 problems to fix:") with `role="alert"`, and focus moves to it. Each error links to its field.
- **Error summaries on other forms.** The review form, the address form, the profile, order lookup and guest-order claim show the same summary after a failed submit, and focus moves to it.
- **Refused add to cart.** When "Add to cart" is refused, the reason is announced as an alert. A missing variant choice is an error on that group ("Choose a size to add this to your cart."), linked with `aria-describedby`, its inputs marked `aria-invalid`, and focus moves to it.
- **Toasts.** Confirmations are announced politely (`role="status"`) and errors assertively (`role="alert"`). Every toast has a labeled "Dismiss notification" button. A toast with an action ("Undo" after a removal, "View cart" after an add) stays until it is dismissed, so there is time to use it.
- **Focus kept when a control goes away.** Removing a cart line moves focus to "Undo", and "Undo" moves it back to the restored line. Deleting an address moves focus to "Add an address".
- **Live regions.** Polite live regions announce cart updates, the result count when a filter changes, checkout step changes, what changed when a variant is chosen, header search results, and the gallery's current image ("Image 2 of 4: Mug from the side").
- **Header search.** The search box is a combobox: the arrow keys move through the suggestions (`aria-activedescendant`), Enter opens the highlighted one or submits the search, and Escape closes the list. Pressing "/" outside a text field jumps to the box; set `search.keyboard_shortcut` to `false` to turn that single-key shortcut off (WCAG 2.1.4).
- **Swatches and ratings.** Option swatches are native radio groups (checkboxes for multi-select filters) inside a `fieldset` with a `legend`. A disabled option says why. The review form's stars are labeled radios ("4 stars").
- **Prices read correctly.** A sale price is read as one sentence, "Sale price: was $25.00, now $19.00", and a range as "From $10.00 to $20.00".
- **Status in text, not color.** Stock status is always written out ("In stock", "Low stock", "Out of stock"), and so are order statuses. Color only tints the icon or badge.
- **Ratings in text.** Star ratings are read as "Rated 4.5 out of 5, 12 reviews". Each row of the reviews breakdown is a button named for the whole row.
- **Product cards.** The product name is the card's only link and stretches over the whole card, so there is one link per product.
- **Field errors.** On every form, an invalid field is marked `aria-invalid="true"`, and its error and hint are linked to it with `aria-describedby`.
- **Repeated buttons.** In the address book, "Edit", "Delete" and "Use for shipping" carry the address in screen-reader text, so each button has its own name.
- **Target size.** Filter options and suggestion rows are at least 24px tall.
- **New tabs.** The terms link at checkout, which opens a new tab, says so to screen readers.
- **Language and direction.** `<html lang>` follows the application locale, and `dir` is `rtl` for the languages in `storefront.rtl_locales`. See [Localization](localization.md#right-to-left-languages).

## What the server sends for it

Much of the above depends on data the Composer package puts in the props, so a page or component of your own can use the same pieces:

| Piece | Where |
|---|---|
| Live-region messages: "Cart updated. Total: $30.00.", "Step 2 of 5: Address" | `feedback.announcement` (cart and product pages, the cart drawer), `status.announcement` (checkout) |
| The catalog's result count, for its live region | `listing.resultsLabel` |
| A rating as one sentence | `spokenLabel` on every rating summary |
| Stock status as text | `label` on every stock status |
| A readable name for every checkout error key, for the error summary | `errorLabels` on the checkout page |
| Field errors | Inertia's `errors` prop |
| An address's street and city, to name its buttons | `summary` on each saved address |
| The current account page, for `aria-current="page"` | `active` on each `shell.entries` item |
| Whether "/" focuses the header search | `ecommerceStorefront.search.shortcut` |
| The page's language and direction | `<html lang>` and `<html dir>` from the root view, and `ecommerceStorefront.locale` and `direction` |
| Every visible string, error summary and announcement, translated | The embedded catalog, read with `__()` and `trans_choice()` |

The shared props are described in [Shared props](frontend/shared-props.md).

## What a custom root view or page must keep

- A root view of your own must set `lang` and `dir` on `<html>` and embed the translations element. Without them, screen readers announce the wrong language and right-to-left pages don't mirror. See [Root view](frontend/root-view.md).
- Keep a skip link to the content in your own layout.
- A component you register in a client registry (a header action, product section, checkout step or payment driver) renders inside a storefront page and should follow the same patterns: labeled controls, errors tied to their fields, status in text, and focus kept or returned after an action.
- The storefront draws every color from the design system's tokens, in its light and dark themes. If you change the tokens or add a theme, keep text at 4.5:1 against the surfaces it sits on, including muted secondary text and the text on primary buttons.

## Known limitations

- **Tests in this repository are server-side.** The Composer package's test suite checks the props, translations, labels and direction the pages receive, not the rendered markup. Rendering, focus handling and automated axe checks belong to the React and Vue packages.
- **Automated checks see the initial state.** An axe run checks a page as it first renders. Content that appears after an action (an open drawer or dialog, the review form, an error summary) needs its own checks.
- **Not a screen-reader test.** Automated checks catch missing names, roles and contrast. They don't prove the reading order, the wording of announcements, or that a flow makes sense by ear. Those are checked by hand.
- **Payment providers' own UI.** A provider's embedded form, such as Stripe's Payment Element, runs in the provider's iframe. Its accessibility is the provider's.

## Reporting an issue

Open an issue on the [GitHub repository](https://github.com/ArtisanPack-UI/ecommerce-storefront-inertia/issues) with:

- the page and what you were doing;
- whether you use the React or the Vue storefront, and the package versions;
- the assistive technology, browser and operating system;
- what you expected and what happened.
