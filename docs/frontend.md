---
title: Front End
menu_order: 40
meta_description: The contract between the Composer package and the React or Vue storefront pages: page names, the root view, shared props and toasts.
---

# Front End

The Composer package renders Inertia pages by name, and `@artisanpack-ui/ecommerce-storefront-react` or `@artisanpack-ui/ecommerce-storefront-vue` draws them. This section describes the contract between the two halves: what a page is called and where its props come from, where it renders, what every page receives, and how a controller sends a message to the next page.

- [Pages](frontend/pages.md): every page name, the route and controller behind it, how pages get their props, and the resolver convention the front-end packages follow.
- [Root View](frontend/root-view.md): the Blade view every storefront page renders into, its search-engine tags and embedded translations, private pages, and what a root view of your own must keep.
- [Shared Props](frontend/shared-props.md): the `ecommerceStorefront` prop every page receives, key by key, the optional cart drawer and template props, and how to add your own.
- [Toasts](frontend/toasts.md): queuing toasts from a controller, actions such as "Undo", how the next page shows them, and how to change them in the browser.

Extending the pages from JavaScript (client registries, the `pageProps` and `toast` filters) is covered in [Extending](extending.md), the storefront's strings in [Localization](localization.md), and the search-engine tags in [SEO](seo.md).
