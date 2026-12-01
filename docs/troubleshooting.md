---
title: Troubleshooting
menu_order: 99
---

# Troubleshooting

## "Unable to locate file in Vite manifest"

The root view loads `inertia.entry`, which isn't built. Add the entry to the `input` array of the `laravel()` plugin in `vite.config.js` and run `npm run build` (or `npm run dev`).

## "No ecommerce storefront page is registered as …"

The page package doesn't have that page, usually because `-react` or `-vue` is on a different version from the Composer package. Install the same version of all four packages.

## The storefront shows English strings in another locale

The root view embeds the translations. A custom root view (`inertia.root_view`) needs the `ecommerce-storefront-translations` element; see [Front End](frontend.md#the-root-view). Also check that the entry calls `loadTranslations()`, or uses the React or Vue package's app setup, which does.

## An Arabic or Hebrew page reads left to right

Add the language to `storefront.rtl_locales`. Only the language part of the locale counts, so `ar_EG` follows `ar`.

## The storefront links point to the Livewire storefront's pages

Both storefronts use the same route names. Give this one its own `route_name_prefix` and `route_prefix` in the `storefront` and `account` groups; see [Running beside the Livewire storefront](installation.md#running-beside-the-livewire-storefront).
