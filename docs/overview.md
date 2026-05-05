# Hyvä Admin Theme Next Overview

Hyvä Admin Theme Next is a modern replacement for the Magento 2 admin panel UI, built on Tailwind CSS v4 and Alpine.js. It runs inside Magento as part of the Hyvä Commerce ecosystem and targets the `adminhtml` area — the merchant back office — not the storefront.

The Magento 2 default admin ships with a UI stack based on RequireJS, KnockoutJS, jQuery UI, and ExtJS. That stack is heavy to load, difficult to customise, and rarely updated. Hyvä Admin Theme Next strips that legacy chrome and renders the same admin workflows through Alpine.js components styled with Tailwind CSS v4 utility classes.

## What Hyvä Admin Theme Next replaces

Hyvä Admin Theme Next ships two Magento themes plus a companion PHP module. Together they replace specific parts of the Magento admin:

- Stylesheets: `styles.css` and `styles-old.css` are removed. Tailwind CSS v4 provides layout and component styles.
- Scripts: the entire RequireJS runtime is stripped, along with the `requirejs-config` head block and its dependencies (KnockoutJS, underscore.js, jQuery UI).
- UI component rendering: admin forms (`<uiComponent name="*_form"/>`) and admin listings (`<uiComponent name="*_listing"/>`) are rendered through Hyvä's own blocks (`FormRenderer`, `ListGrid`) instead of Magento's `Magento\Ui\Component\Wrapper\UiComponent`.
- Admin chrome: the sidebar menu, header, user block, store switcher, notification toolbar, and main-content wrapper are rewritten into a clean app-shell layout.

Everything Magento provides that is NOT rendering — authentication, ACLs, controllers, data providers, config persistence, save/delete flows — is reused unchanged.

## Benefits of Hyvä Admin Theme Next

!!! tip "At a glance"
    - Faster admin page loads
    - Tailwind CSS v4 utility classes instead of hand-rolled LESS overrides
    - Simpler templates — no RequireJS dependency graphs to trace
    - Automatic rendering of third-party admin forms through the Hyvä pipeline

### Faster page loads

Legacy admin pages load 70+ JavaScript modules through RequireJS before the UI hydrates. Hyvä Admin Theme Next loads Alpine.js once from a CDN and ships the page as server-rendered HTML with Alpine directives. The RequireJS bundle does not load at all in the reset theme.

### Simpler customisation

Styling a legacy admin element usually means finding the right LESS file inside `module-backend` or `module-ui`, overriding a mixin, and rebuilding static content. In Hyvä Admin Theme Next, styling happens with Tailwind utility classes applied directly in `.phtml` templates. Design tokens for colours, spacing, and typography live in [hyva.config.json](../src/theme-admin-next/web/tailwind/hyva.config.json) and are consumed by Tailwind's `@theme` layer.

### Third-party form compatibility

Hyvä Admin Theme Next auto-discovers any `<uiComponent name="*_form"/>` in the admin layout and swaps it to a `FormRenderer` block. A vendor module that ships a custom admin form gets Hyvä-themed rendering automatically, with no layout XML in either the vendor module or the theme. See [Adding and customising admin forms](forms.md) for details.

### Familiar Magento contract

Hyvä Admin Theme Next does not fork Magento. All data providers, ACLs, save URLs, and button providers continue to work. Migrating a form typically means removing a fallback-route entry and, if needed, adding a small override layout XML with design-specific metadata (column placement, tab mappings).

## Who Hyvä Admin Theme Next is for

Hyvä Admin Theme Next is relevant to three audiences:

- **Merchants / operators** — want a faster, cleaner admin. Install the package, select the theme in `Stores → Configuration → General → Design`, and Hyvä takes over on every supported page.
- **Extension developers** — want their module's admin form or grid to render through Hyvä automatically. Auto-discovery means no theme-level wiring required.
- **Theme contributors** — want to extend the admin: add new pages, override toolbars, add design tokens. See [Architecture](architecture.md) and [Customising Hyvä Admin Theme Next](customization.md).

## Current coverage

Hyvä Admin Theme Next is under active development. Some legacy admin pages still fall back to the Magento/backend theme per-route (see `fallbackRoutes` in [`etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml)). Auto-discovery covers form UI components; listing grids require layout XML per page today. The [migration status](migration-status.md) page lists what is done and what is pending.

!!! warning "Known limitations"
    - **Custom RequireJS / KnockoutJS interactivity is lost.** Third-party forms that wire `mage-init` or `data-bind` lose that behaviour when rendered through Hyvä. The initial HTML renders; the interactive parts do not. Migration to Alpine.js is the fix.
    - **Product edit, attribute edit, and some complex pages still route through the legacy theme.** The theme switcher plugin selectively falls back to `Magento/backend` for routes listed in `fallbackRoutes`.

## Related topics

- **[Architecture of Hyvä Admin Theme Next](architecture.md)** — how the two-theme inheritance chain, the companion PHP module, and the layout plugins fit together.
- **[Adding and customising admin forms](forms.md)** — how auto-discovery works and when to write a `<referenceBlock>` override.
- **[Customising Hyvä Admin Theme Next](customization.md)** — design tokens, template overrides, and extending the admin shell.
- **[Legacy admin compatibility](legacy-compatibility.md)** — how fallback routes and the legacy JS shim let Hyvä coexist with unmigrated admin pages.
