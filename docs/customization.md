# Customising Hyvä Admin Theme Next

Hyvä Admin Theme Next is designed to be customised at three levels: design tokens (colours, spacing, typography), template overrides (changing markup), and module extensions (adding new behaviour). This page covers each level and the build commands needed to rebuild CSS after token changes.

For detailed guidance on adding an admin form or grid through the theme, see [Adding and customising admin forms](forms.md) and [Rendering admin grids](grids.md).

## Customising design tokens

Design tokens in Hyvä Admin Theme Next live in [`src/theme-admin-next/web/tailwind/hyva.config.json`](../src/theme-admin-next/web/tailwind/hyva.config.json). This JSON file drives Tailwind CSS v4 theme variables through the Hyvä build tool, which generates `hyva-tokens.css` consumed by the `@theme` layer.

### Structure of hyva.config.json

The config file declares token groups for colours, typography, spacing, and form element styling. Colour values use the OKLCH colour space for perceptual uniformity across light and dark modes. The `app` palette drives surface colours (backgrounds, borders, elevation states) and is referenced throughout component templates.

!!! example "Changing the primary colour"
    ```json title="src/theme-admin-next/web/tailwind/hyva.config.json"
    {
        "colors": {
            "primary": {
                "500": "oklch(0.55 0.25 280)",
                "600": "oklch(0.50 0.25 280)"
            }
        }
    }
    ```

    After editing, regenerate tokens and rebuild CSS:

    ```sh
    cd src/theme-admin-next/web/tailwind/
    npm run generate    # regenerates hyva-tokens.css from hyva.config.json
    npm run build       # rebuilds admin.css with new tokens
    ```

Tokens flow from `hyva.config.json` → `hyva-tokens.css` → Tailwind's `@theme` layer → utility class output (for example `bg-primary-500`, `text-primary-600`).

### Adding a new token group

Add a new top-level key to [`hyva.config.json`](../src/theme-admin-next/web/tailwind/hyva.config.json), rerun `npm run generate` to regenerate `hyva-tokens.css`, and use the new tokens via Tailwind utility classes. The [Hyvä build tool documentation](https://docs.hyva.io/) covers the full JSON schema for token groups.

## Building Tailwind CSS

All Tailwind commands run from the `src/theme-admin-next/web/tailwind/` directory and require Node 20 or higher.

### Production build

```sh
cd src/theme-admin-next/web/tailwind/
npm ci                # install exact dependencies from package-lock.json
npm run build         # produces ../css/admin.css (minified)
```

The production build scans every file listed in the Tailwind source directives and `hyva.config.json` `content` key, tree-shakes unused utility classes, and writes the final CSS to [`../css/admin.css`](../src/theme-admin-next/web/css/admin.css).

### Development watch mode

During active theme development, use watch mode so CSS rebuilds on every file save:

```sh
cd src/theme-admin-next/web/tailwind/
npm install
npm run watch
```

!!! tip "Watch mode and static content"
    Watch mode outputs directly to [`../css/admin.css`](../src/theme-admin-next/web/css/admin.css) inside the source theme. When Magento is in `production` mode you will also need to rerun `bin/magento setup:static-content:deploy` so the updated CSS is copied into `pub/static/`. In `developer` mode, Magento serves the source file directly and no static-content redeploy is needed.

### Regenerating Hyvä token CSS

The `hyva-source.css` and `hyva-tokens.css` files are generated artifacts — do not edit them directly. Regenerate after any change to `hyva.config.json` or after running `bin/magento hyva:config:generate`:

```sh
npm run generate
```

## Overriding templates

Hyvä Admin Theme Next uses standard Magento theme template overrides. Place a `.phtml` file at `<theme>/Magento_<Module>/templates/<relative-path>.phtml` to override the same-named template from the source module. The theme's existing overrides live under [`src/theme-admin-next/Magento_<Module>/templates/`](../src/theme-admin-next/).

### Override precedence

Magento resolves templates in this order:

1. The active theme (`Hyva/theme-admin-next`)
2. Any parent theme (`Hyva/theme-admin-next-reset`)
3. The original module template (in `vendor/magento/module-<name>/view/adminhtml/templates/`)

This means adding a `.phtml` in the main Hyvä theme automatically shadows the vendor template — no XML required.

### Using view models

When a template needs structured data, pull it from a view model rather than hardcoding logic in the template.

!!! tip "Use the Hyvä View Model Registry"
    Templates rendered under the Hyvä admin theme have `$viewModels` available automatically via the Hyvä View Model Registry. Call `$viewModels->require(ViewModelClass::class)` instead of declaring view models in layout XML.

    ```php title="src/theme-admin-next/Magento_Customer/templates/tab/view.phtml"
    use Hyva\Theme\Model\ViewModelRegistry;
    use Hyva\AdminThemeNext\ViewModel\Customer\CustomerView;

    /** @var ViewModelRegistry $viewModels */
    $customerView = $viewModels->require(CustomerView::class);
    ```

    Do not pass view models as block data arguments in layout XML when the template uses the registry.

### When to use an override.base file

The default `<theme>/Magento_<Module>/layout/<handle>.xml` path *extends* the base module's layout file — blocks from the module layout persist through the merge. To *replace* a module layout file entirely, place it at `<theme>/Magento_<Module>/layout/override/base/<handle>.xml` instead. Use the override path sparingly; extension is almost always the right choice.

## Adding a new admin page

Hyvä Admin Theme Next expects new admin pages to go through Magento's standard flow: register a route, add a controller, declare a layout XML that references UI components or custom blocks. No theme-level wiring is required — if the page renders UI components, auto-discovery (for `*_form` names) handles the Hyvä integration.

!!! info "Example admin page flow"
    A module adds a new admin route `vendor/module/index/edit`.

    1. Controller extends `Magento\Backend\App\Action`.
    2. Layout XML at `view/adminhtml/layout/vendor_module_index_edit.xml` declares `<uiComponent name="vendor_module_form"/>`.
    3. The UI component XML at `view/adminhtml/ui_component/vendor_module_form.xml` declares fieldsets, a data source, and buttons.
    4. When Hyvä Admin Theme Next is active, `AutoUiComponentPlugin` swaps the `<uiComponent>` element to a `FormRenderer` block automatically. The page renders through the Hyvä pipeline with no theme-level layout file.

## Customising the admin shell

The admin shell — sidebar, header, main-content wrapper — is declared at [`src/theme-admin-next/Magento_Backend/layout/default.xml`](../src/theme-admin-next/Magento_Backend/layout/default.xml). Modifications to the shell typically belong in this file.

### Adding a header widget

Add a block to the `header` container in a layout file. The `default.xml` layout already moves the core user block and store switcher into `header` and `header.right` children. A new widget follows the same pattern:

```xml title="app/design/adminhtml/Vendor/custom-theme/Magento_Backend/layout/default.xml"
<referenceContainer name="header">
    <block class="Vendor\Module\Block\Adminhtml\HeaderAlert"
           name="vendor.header.alert"
           template="Vendor_Module::header/alert.phtml"/>
</referenceContainer>
```

Use Tailwind utility classes in the template. No JavaScript framework required unless the widget needs interactivity — in which case use Alpine.js directives (`x-data`, `x-show`, `@click`) rather than RequireJS.

### Adding a sidebar menu entry

Sidebar menu entries use the standard Magento `menu.xml` configuration; they are not theme-specific. Hyvä's sidebar template reads the same menu tree as the legacy admin, so a new `adminhtml/menu.xml` entry appears in both themes automatically.

## Customising Alpine.js components

Alpine.js is loaded from a CDN in [`Magento_Theme/templates/root.phtml`](../src/theme-admin-next/Magento_Theme/templates/root.phtml) along with the `@alpinejs/collapse` plugin. Templates use Alpine directives inline:

```html
<div x-data="{ open: false }">
    <button @click="open = !open">Toggle</button>
    <div x-show="open" x-collapse>Content</div>
</div>
```

For shared state across components, use Alpine stores declared in `root.phtml` or a dedicated module script. Current Alpine stores include `$store.adminConfirm` (used by the legacy JS global shim — see [Legacy admin compatibility](legacy-compatibility.md)).

## Build commands summary

After any change to theme assets, run the relevant commands depending on what changed:

| Changed | Command | Notes |
|---|---|---|
| Layout XML, `.phtml` template, or module PHP | `bin/magento cache:flush` | Flush layout/config cache. |
| Module `di.xml` plugin or preference | `rm -rf generated/metadata generated/code && bin/magento cache:flush` | Clear compiled DI metadata so the new plugin is discovered. |
| `hyva.config.json` (design tokens) | `npm run generate && npm run build` (from `web/tailwind/`) | Regenerates tokens and rebuilds CSS. |
| `.css` source file | `npm run build` (from `web/tailwind/`) | Rebuilds `admin.css`. |
| Module class file (new class) | `bin/magento setup:di:compile` | Only needed in production mode; developer mode autoloads automatically. |
| New module | `bin/magento setup:upgrade` | Registers the new module. |

!!! warning "DI metadata cache after adding a plugin"
    After adding a new plugin in `etc/di.xml` or `etc/adminhtml/di.xml`, `bin/magento cache:flush` alone is not enough — Magento caches the compiled plugin list under `generated/metadata/`. Delete that directory and flush cache before the new plugin takes effect, even in developer mode.

## Related topics

- **[Architecture of Hyvä Admin Theme Next](architecture.md)** — two-theme chain, layout observers, and how the PHP module fits in.
- **[Adding and customising admin forms](forms.md)** — auto-discovery and layout XML overrides.
- **[Rendering admin grids](grids.md)** — the ListGrid block and listing UI components.
- **[Troubleshooting Hyvä Admin Theme Next](troubleshooting.md)** — common rendering issues and their fixes.
