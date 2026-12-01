# ArtisanPack UI Ecommerce Storefront (Inertia)

The ArtisanPack UI ecommerce storefront for Inertia apps, with React and Vue front ends. It is the Inertia port of [`ecommerce-storefront-livewire`](https://github.com/ArtisanPack-UI/ecommerce-storefront-livewire) and keeps the same pages, designs, routes and configuration.

Matches `ecommerce-storefront-livewire` 2.0.0 design.

The storefront ships as four packages that share one version number:

| Package | Registry | What it holds |
|---|---|---|
| `artisanpack-ui/ecommerce-storefront-inertia` | Composer (this repo) | Routes, controllers, props, registries, JSON routes, the install command, the root view and the satellite descriptor |
| `@artisanpack-ui/ecommerce-storefront-core` | npm (this repo, `packages/ecommerce-storefront-core`) | Prop types, the storefront stylesheet, translations, money helpers, client hook names and registry contracts |
| `@artisanpack-ui/ecommerce-storefront-react` | npm ([ecommerce-storefront-react](https://github.com/ArtisanPack-UI/ecommerce-storefront-react)) | The React pages, built on `@artisanpack-ui/react` |
| `@artisanpack-ui/ecommerce-storefront-vue` | npm ([ecommerce-storefront-vue](https://github.com/ArtisanPack-UI/ecommerce-storefront-vue)) | The Vue pages, built on `@artisanpack-ui/vue` |

## Requirements

- PHP 8.3+, Laravel 12 or 13
- `artisanpack-ui/ecommerce` 1.1+
- Optional: `artisanpack-ui/visual-editor` and `artisanpack-ui/cms-framework` for the storefront blocks and templates
- `inertiajs/inertia-laravel` 2.x or 3.x

## Installation

```bash
composer require artisanpack-ui/ecommerce-storefront-inertia
php artisan ecommerce-storefront-inertia:install --stack=react
```

The install command publishes the config and the root view, and prints the npm packages, the Vite entry and the page-resolver lines to add. See the [documentation](https://docs.artisanpackui.dev/ecommerce-storefront-inertia/home) (source in [`docs/`](docs/home.md)).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## License

MIT. See [LICENSE](LICENSE).
