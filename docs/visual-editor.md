---
title: Visual Editor
menu_order: 60
meta_description: The storefront's commerce blocks, patterns and templates for artisanpack-ui/visual-editor, how they reach the React or Vue pages, and how to turn them on.
---

# Visual Editor

When `artisanpack-ui/visual-editor` is installed, the storefront adds twelve commerce blocks and three block patterns to the editor. With `artisanpack-ui/cms-framework`'s site editor installed too, it can also render its pages through editor templates. Both packages are optional: without them the storefront works the same, and nothing here runs.

## In this section

- [Blocks](visual-editor/blocks.md): every commerce block, its attributes and props, which blocks are islands, and the `blocks.props` route.
- [Templates and patterns](visual-editor/templates.md): the default storefront templates, how a page picks one, the `ecommerceStorefrontTemplate` prop, and the block patterns.

## What you need

| Feature | Needs |
| --- | --- |
| Commerce blocks and patterns | `artisanpack-ui/visual-editor` 1.8 or later, and `visual_editor.blocks` on (the default) |
| Storefront templates | The above, `artisanpack-ui/cms-framework` (its site editor's template resolver), and `visual_editor.templates` on |
| Drawing blocks and templates in React or Vue | `@artisanpack-ui/visual-editor-renderer-react` or `-vue`, which the React and Vue storefronts use |

Neither package is a Composer dependency of the storefront. Install them yourself:

```bash
composer require artisanpack-ui/visual-editor artisanpack-ui/cms-framework
```

See the [visual-editor docs](https://docs.artisanpackui.dev/visual-editor/home) and the [cms-framework docs](https://docs.artisanpackui.dev/cms-framework/home).

## Configuration

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'visual_editor' => [
	'blocks'    => true,
	'templates' => false,
],
```

| Key | Default | Does |
| --- | --- | --- |
| `visual_editor.blocks` | `true` | Registers the commerce blocks and patterns when visual-editor is installed |
| `visual_editor.templates` | `false` | Offers the default templates to the site editor, and renders storefront pages through saved templates |

Templates are off by default, so installing visual-editor doesn't change an existing store's pages. Turning `blocks` off turns everything here off, templates included, and the `blocks.props` route answers 404.

## When blocks are registered

The blocks are registered only when all of these hold:

- `visual_editor.blocks` is `true`;
- the class `ArtisanPackUI\VisualEditor\VisualEditor` exists and has `registerServerBlock()` (visual-editor 1.8 or later);
- that service is bound in the container.

Registration waits until every service provider has booted, so a block that depends on another satellite (Recently Viewed) sees it. Each block is registered with `VisualEditor::registerServerBlock()`: the editor builds the inspector from the block's attributes and previews it through the server, so the blocks need no JavaScript build of their own.

When blocks are available the storefront also:

- adds its block names to visual-editor's `enabled_blocks` allow-list, when you use one (an empty list already allows every block);
- maps `products` to the engine's `Product` model in visual-editor's resources (the `ap.visualEditor.resources` filter), unless you mapped that key yourself, so a preview can name the product being edited;
- offers its block patterns through `ap.visualEditor.patterns`, and, with `visual_editor.templates` on, its default templates through `ap.visualEditor.templates`.

`ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlocks` does this work. `StorefrontBlocks::available()` tells you whether blocks are on.

## How blocks reach the page

The server builds each block's props, the same props the matching storefront page or component gets, and the React or Vue storefront draws them. The props travel three ways:

1. **Islands.** When visual-editor renders a block on the server (its editor canvas, or a renderer's dynamic-block fallback), the storefront prints the block as a `data-ec-block` element that carries its props as JSON around a plain-HTML fallback. The storefront's client hydrates it.
2. **Templates.** A storefront page rendered through a saved template gets the template's block tree and each commerce block's props in the shared `ecommerceStorefrontTemplate` prop.
3. **The `blocks.props` route.** A block the client draws from saved content that has neither (a post or page body, say) fetches its props as JSON.

See [Blocks](visual-editor/blocks.md) for the markup and the route, and [Templates and patterns](visual-editor/templates.md) for the prop.

## Block names

Every block is named `artisanpack-commerce/{slug}`, for example `artisanpack-commerce/product-grid`. They appear in the editor's `widgets` inserter category, with the keywords "commerce", "shop" and "store". `StorefrontBlockName` in `-core` lists them.

## Related

- [Blocks](visual-editor/blocks.md)
- [Templates and patterns](visual-editor/templates.md)
- [Configuration reference](reference/configuration.md)
