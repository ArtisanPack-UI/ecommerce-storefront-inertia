# @artisanpack-ui/ecommerce-storefront-core

Shared code for the ArtisanPack UI ecommerce storefront's React and Vue front ends:

- **Page names and the resolver convention:** `isEcommerceStorefrontPage()`, `createPageResolver()`
- **Translations:** `__()`, `trans_choice()` and `loadTranslations()`, using the storefront's own strings
- **Money helpers:** minor units, `fromDecimal()` / `toDecimal()` for inputs, `formatMoney()`
- **Client hook names** for `@artisanpack-ui/hooks-js` (`HOOKS`)
- **Client registry contracts** for product forms (keyed by product type) and payment drivers (keyed by driver)
- **Prop types** for every storefront page
- **The storefront stylesheet:** `@artisanpack-ui/ecommerce-storefront-core/storefront.css`

It is published from the [`artisanpack-ui/ecommerce-storefront-inertia`](https://github.com/ArtisanPack-UI/ecommerce-storefront-inertia) repo and shares its version number with the Composer package and with `@artisanpack-ui/ecommerce-storefront-react` and `@artisanpack-ui/ecommerce-storefront-vue`. You normally install it alongside one of those.

Matches `ecommerce-storefront-livewire` 2.0.0 design.

## Installation

```bash
npm install @artisanpack-ui/ecommerce-storefront-core
```

## Usage

```ts
import '@artisanpack-ui/ecommerce-storefront-core/storefront.css';
import { __, loadTranslations, trans_choice } from '@artisanpack-ui/ecommerce-storefront-core';

loadTranslations();

__('Add to cart');
trans_choice(':count item|:count items', 3);
```

See the [documentation](https://github.com/ArtisanPack-UI/ecommerce-storefront-inertia/tree/main/docs) for the page names, the resolver convention and the full reference.

## License

MIT
