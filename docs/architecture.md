# Architecture of Hyvä Admin Theme Next

Hyvä Admin Theme Next ships as a single Composer package (`hyva-themes/commerce-theme-admin-next`) containing three Magento 2 components: a base reset theme, the actual admin theme, and a companion PHP module. The three components cooperate through Magento's theme inheritance, layout XML, and dependency injection to replace the Magento admin UI without forking Magento itself.

This page explains how those components fit together and which Magento extension points Hyvä Admin Theme Next uses.

## Package structure

All Hyvä Admin Theme Next code lives under one directory, symlinked into `vendor/hyva-themes/commerce-theme-admin-next`. The three components register themselves via separate `registration.php` files declared in [`composer.json`](../composer.json).

| Directory | Magento registration | Purpose |
|---|---|---|
| `src/theme-admin-next-reset/` | `adminhtml/Hyva/theme-admin-next-reset` theme | Strips Magento's legacy admin CSS/JS |
| `src/theme-admin-next/` | `adminhtml/Hyva/theme-admin-next` theme | Tailwind-styled templates and layout overrides |
| `src/admin-theme-next-module/` | `Hyva_AdminThemeNext` module | Theme detection, layout plugins, view models |

When editing code, always edit under `local-src/theme-admin-next/src/` — never in `app/code` or `app/design`. The symlink makes all three components available to Magento at runtime.

## Two-theme inheritance chain

Hyvä Admin Theme Next uses two Magento admin themes that inherit from each other. The distinction matters because each theme has a different responsibility.

### Hyvä Admin Reset theme

The reset theme (`adminhtml/Hyva/theme-admin-next-reset`) has no parent. Its job is to remove Magento's legacy admin assets. It declares:

- `<remove src="css/styles.css"/>` and `<remove src="css/styles-old.css"/>` — strip the legacy admin stylesheet bundle.
- `<remove src="requirejs/require.js"/>` — strip RequireJS entirely.
- Layout handles that remove the `requirejs-config` head block so no admin code attempts to bootstrap RequireJS.

The reset theme contains no positive styling of its own. It is a clean slate that the main theme can build on.

### Hyvä Admin Default theme

The main theme (`adminhtml/Hyva/theme-admin-next`, registered as "Hyvä Admin Default") extends the reset theme. It provides:

- Tailwind CSS v4 build at [`web/tailwind/`](../src/theme-admin-next/web/tailwind/), compiling to `web/css/admin.css`.
- Alpine.js loaded from CDN via [`Magento_Theme/templates/root.phtml`](../src/theme-admin-next/Magento_Theme/templates/root.phtml), with the `@alpinejs/collapse` plugin.
- Tailwind-styled template overrides under `Magento_<Module>/templates/`, covering Backend (menu, header, sidebar), Config (system config tabs), AdminNotification, Catalog, CMS, Sales, ImportExport, Customer, PageBuilder, MediaGallery, and Inventory.
- Layout overrides that restructure the admin page into an `app` container with sidebar, header, and main-content regions.

The main theme is what admins select in `Stores → Configuration → General → Design`. Selecting it activates both themes automatically via the inheritance chain.

## Hyva_AdminThemeNext module

The PHP module at [`src/admin-theme-next-module/`](../src/admin-theme-next-module/) provides services that the themes cannot express in pure XML or templates. It is registered as `Hyva_AdminThemeNext` and autoloads the PSR-4 namespace `Hyva\AdminThemeNext\`.

### CurrentTheme service

[`Service/CurrentTheme.php`](../src/admin-theme-next-module/Service/CurrentTheme.php) detects whether the active admin theme is a Hyvä theme. It checks the runtime `DesignInterface::getDesignTheme()` first, falling back to the `admin/system_admin_design/active_theme` config value when the design object hasn't been applied yet (early in the request lifecycle).

!!! note "Why the runtime check first"
    The runtime check respects per-request theme overrides made by the admin theme switcher plugin (see [Legacy admin compatibility](legacy-compatibility.md)). The config-based fallback is only used during request bootstrapping before any request-specific overrides are applied.

Other module code — observers, plugins, view models — calls `CurrentTheme::isHyvaAdminTheme()` to gate behaviour. The call is cheap (in-memory after first use) so it can be invoked from hot paths.

### Layout handle prefixing

The admin theme needs to add Hyvä-specific layout updates only when the Hyvä theme is active. To support this, two observers cooperate to inject `hyva_`-prefixed layout handles.

- [`Observer/AddLayoutHandles.php`](../src/admin-theme-next-module/Observer/AddLayoutHandles.php) binds to `layout_load_before`. For every active handle, it adds a matching `hyva_<handle>` version. A page rendering `customer_index_edit` therefore also loads `hyva_customer_index_edit`.
- [`Observer/AddLayoutHandleUpdates.php`](../src/admin-theme-next-module/Observer/AddLayoutHandleUpdates.php) binds to a custom event `load_file_layout_updates_xml_after`. For every `<update handle="X"/>` directive in the loaded layout XML, it clones the directive with `handle="hyva_X"` so handle-forwarding also picks up the Hyvä prefix.

Both observers exit early when `CurrentTheme::isHyvaAdminTheme()` returns false, so non-Hyvä admin themes see no side effects.

### Layout\Merge preference

The custom `load_file_layout_updates_xml_after` event is dispatched by a preference on `Magento\Framework\View\Model\Layout\Merge`, defined at [`Framework/View/Model/Layout/Merge.php`](../src/admin-theme-next-module/Framework/View/Model/Layout/Merge.php). The override calls the parent `_loadFileLayoutUpdatesXml()` method and then dispatches the event with the merged layout XML as payload. This gives the `AddLayoutHandleUpdates` observer a hook to transform the XML before block generation.

### TolerantUiComponentFactory preference

[`Framework/View/Element/TolerantUiComponentFactory.php`](../src/admin-theme-next-module/Framework/View/Element/TolerantUiComponentFactory.php) is a preference on `Magento\Framework\View\Element\UiComponentFactory`. It catches exceptions during child-component creation and returns `null` instead of propagating them. This stops a single broken UI component child (for example an `htmlContent` wrapper that depends on layout-registered blocks the Hyvä renderer never creates) from aborting the whole form render.

The tolerant factory does not silence the error — it logs it at debug level — so coverage gaps remain inventoriable in `var/log/debug.log`.

### AutoUiComponentPlugin

[`Plugin/Framework/View/Layout/Generator/AutoUiComponentPlugin.php`](../src/admin-theme-next-module/Plugin/Framework/View/Layout/Generator/AutoUiComponentPlugin.php) is a `beforeProcess` plugin on `Magento\Framework\View\Layout\Generator\Block::process()`. When the Hyvä admin theme is active, it walks the scheduled structure and rewrites every `TYPE_UI_COMPONENT` element whose name ends in `_form` into a `TYPE_BLOCK` element backed by `Hyva\AdminThemeNext\Block\Adminhtml\Form\FormRenderer`.

The plugin preserves any `arguments` / `attributes` / `actions` already attached by earlier readers, so a `<referenceBlock name="customer_form">` in a theme layout file merges cleanly into the auto-discovered block. See [Adding and customising admin forms](forms.md) for the full mechanism.

## FormRenderer and ListGrid blocks

[`Block/Adminhtml/Form/FormRenderer.php`](../src/admin-theme-next-module/Block/Adminhtml/Form/FormRenderer.php) and [`Block/Adminhtml/Grid/ListGrid.php`](../src/admin-theme-next-module/Block/Adminhtml/Grid/ListGrid.php) are the two blocks that replace Magento's UI component wrappers.

Both blocks accept a `namespace` data argument identifying a UI component (for example `customer_form` or `sales_order_grid`). They delegate instantiation + structural extraction to [`Component/ComponentResolver.php`](../src/admin-theme-next-module/Component/ComponentResolver.php), which calls `UiComponentFactory::create($namespace)` once per request and returns a normalised `ResolvedForm` / `ResolvedListing` value object. The blocks read those value objects and emit Tailwind-styled HTML. This sidesteps Magento's runtime component rendering entirely while reusing its configuration and data providers.

- `FormRenderer` reads form UI components and exposes fieldsets, fields, toolbar buttons, form data, and tab structure.
- `ListGrid` reads listing UI components and exposes columns, rows, filters, and mass actions.
- `FormRenderer` resolves per-`formElement` templates from an injected `fieldTemplateMap` argument in [`src/admin-theme-next-module/etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml), so template-type mappings are configurable via DI instead of hardcoded in the block class.

### FormRenderer collaborators

FormRenderer composes three further building blocks at render time, each with a single concern:

- [`Component/ComponentResolver.php`](../src/admin-theme-next-module/Component/ComponentResolver.php) — request-agnostic structural extraction. Walks the merged UI config + the instantiated component tree and emits `ResolvedForm` (fieldsets, fields, buttons, htmlContent stubs with `block_class`, primary field, label) and `ResolvedListing` (columns, filters, mass actions, toolbar buttons). No request reads, no rendering. See [ADR-0003](adr/0003-component-resolver.md).
- [`Block/Adminhtml/Form/TabOverrideRenderer.php`](../src/admin-theme-next-module/Block/Adminhtml/Form/TabOverrideRenderer.php) — request-aware rendering of htmlContent stubs. Takes the section list from `FormRenderer::getAllSections()` plus the layout-XML `tab_overrides` map and folds in the rendered HTML for each tab. Auto-derives a `{ type: 'block', block_class }` synthesised override for any stub that has a non-empty `block_class` and no explicit override (ADR-0002 Phase 1). Handles `current_customer_id` registry seeding, `{paramName}` placeholder substitution, and visibility gating (`canShowTab()` / `isHidden()`). See [ADR-0004](adr/0004-tab-override-renderer.md).
- [`Block/Adminhtml/Rule/Conditions.php`](../src/admin-theme-next-module/Block/Adminhtml/Rule/Conditions.php) — Hyvä Alpine implementation of the legacy Prototype `varienRulesForm` widget. Wired into catalog price rule's Conditions tab via `tab_overrides` ([`Magento_CatalogRule/layout/catalog_rule_promo_catalog_edit.xml`](../src/theme-admin-next/Magento_CatalogRule/layout/catalog_rule_promo_catalog_edit.xml)). Exposes the rule's conditions tree, available attributes + per-attribute metadata (operators, value options, chooser types), and a category-tree + product-search chooser modal. Hidden inputs mirror Alpine state into the legacy POST shape `rule[conditions][PATH][FIELD]`, so the existing save controller's `loadPost()` parses unchanged. The cart-rule conditions/actions trees reuse this widget — see [`.scratch/forms-audit/issues/04-cart-price-rule-trees-and-coupons.md`](../.scratch/forms-audit/issues/04-cart-price-rule-trees-and-coupons.md).

## Tailwind CSS v4 setup

The Tailwind build lives at [`src/theme-admin-next/web/tailwind/`](../src/theme-admin-next/web/tailwind/). It compiles [`tailwind-source.css`](../src/theme-admin-next/web/tailwind/tailwind-source.css) to [`../css/admin.css`](../src/theme-admin-next/web/css/admin.css).

### Source scanning

The Tailwind v4 entry point uses `source(none)` with explicit `@source` directives. This disables Tailwind's default file-scanning heuristics and requires each source path to be listed explicitly. Current sources include:

- Every `.phtml` template under `src/theme-admin-next/**`
- Every layout `.xml` under `src/theme-admin-next/**`
- Additional directories declared in [`hyva.config.json`](../src/theme-admin-next/web/tailwind/hyva.config.json), which currently adds the `Hyva_AdminThemeNext` module's own templates.

This configuration means classes used in PHP view models, JavaScript, or module templates are only picked up if the source path is listed.

### Design tokens

[`hyva.config.json`](../src/theme-admin-next/web/tailwind/hyva.config.json) defines design tokens consumed by Tailwind's `@theme` layer. Tokens include colour palettes (in OKLCH colour space), typography scales, form element styles, and an `app` surface palette for light and dark mode. The Hyvä build tool generates [`hyva-tokens.css`](../src/theme-admin-next/web/tailwind/hyva-tokens.css) from the JSON config.

### CSS layer order

The compiled `admin.css` uses Tailwind's cascade layers in this order:

```css
@import "tailwindcss" source(none);
/* base layer: preflight, typography, print */
@layer base { @import "./base/..."; }
/* components layer: structure, buttons */
@layer components { @import "./components/..."; }
/* theme layer: design tokens */
@layer theme { @import "./theme/..."; }
/* utilities layer: custom utilities */
@layer utilities { @import "./utilities/..."; }
```

## Layout structure of an admin page

Hyvä Admin Theme Next restructures Magento's default admin layout at [`src/theme-admin-next/Magento_Backend/layout/default.xml`](../src/theme-admin-next/Magento_Backend/layout/default.xml). The final DOM shape is an app shell container with three children:

- `sidebar` — admin menu, logo, search.
- `header` — user block, store switcher, notifications, breadcrumbs.
- `main-content` — the page body moved in via `<move element="page.wrapper" destination="main-content"/>`.

Every admin page renders inside this shell regardless of which `page layout` attribute the original Magento layout file specified. If a page renders with content but without the shell, layout XML merge has failed silently — check `var/log/exception.log` for an `AbstractBlock` generation error.

## Template overrides

Template overrides follow standard Magento theme conventions under `<theme>/Magento_<Module>/templates/`. Hyvä Admin Theme Next currently overrides templates in:

- `Magento_Backend` — menu, header, sidebar, content, logo, user, store switcher, cache grid.
- `Magento_Config` — system config tabs, fieldset, field.
- `Magento_Theme` — root template (CDN script loading, Alpine-compatible `<html>` attributes).
- `Magento_Ui` — form edit template, toolbar partial, field renderers.
- `Magento_AdminNotification` — notification toolbar.
- `Magento_Catalog`, `Magento_Cms`, `Magento_Sales`, `Magento_Customer`, `Magento_ImportExport`, `Magento_PageBuilder`, `Magento_MediaGallery`, `Magento_Inventory` — page-specific chrome and admin widgets.

All overrides use Tailwind utility classes. None depend on RequireJS.

## Request lifecycle

When an admin user hits `/admin/customer/index/edit/id/1/`, Hyvä Admin Theme Next interacts with Magento at these points:

1. **Routing** — Magento resolves the action to `Magento\Customer\Controller\Adminhtml\Index\Edit`. Unmodified.
2. **Theme switching** — `ThemeAdminhtmlSwitcherPlugin` checks the route against `fallbackRoutes`; if not listed, sets the design theme to `Hyva/theme-admin-next`.
3. **Layout loading** — Magento loads layout XML for the active handles. `AddLayoutHandles` observer adds `hyva_`-prefixed handles.
4. **Layout merge** — The `Layout\Merge` preference dispatches `load_file_layout_updates_xml_after`, giving `AddLayoutHandleUpdates` a chance to mutate the merged XML.
5. **Block generation** — Magento iterates the scheduled structure. `AutoUiComponentPlugin::beforeProcess` fires on the Block generator and rewrites `*_form` uiComponent elements into FormRenderer blocks.
6. **Rendering** — Templates render. `FormRenderer::getFieldsets()` reads the UI component and emits Tailwind-styled HTML. The legacy admin `styles.css` is absent from the response.

This flow reuses Magento's controllers, data providers, ACLs, and save/delete endpoints. Only the rendering layer is replaced.

## Related topics

- **[Hyvä Admin Theme Next overview](overview.md)** — what the theme is and who it's for.
- **[Adding and customising admin forms](forms.md)** — how the auto-discovery plugin hooks into the layout generator.
- **[Customising Hyvä Admin Theme Next](customization.md)** — design tokens, template overrides, build commands.
- **[Legacy admin compatibility](legacy-compatibility.md)** — fallback routes, theme switcher, and the legacy JS global shim.
