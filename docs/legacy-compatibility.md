# Legacy admin compatibility

Hyvä Admin Theme Next replaces part of the Magento admin UI but does not replace all of it at once. Some admin pages are not yet migrated and still need to render through the legacy `Magento/backend` theme. This page explains the mechanisms that let Hyvä and legacy admin coexist in the same Magento installation: route-level theme fallback, legacy JavaScript globals shimming, and selective RequireJS reintroduction.

## Route-level theme fallback

Hyvä Admin Theme Next uses a configurable fallback list to force the legacy `Magento/backend` theme on routes that haven't been migrated yet. The mechanism is implemented by `ThemeAdminhtmlSwitcherPlugin` and configured in [`etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml).

### How fallback routes work

The Hyvä module ships a plugin [`Plugin/ThemeAdminhtmlSwitcherPlugin.php`](../src/admin-theme-next-module/Plugin/ThemeAdminhtmlSwitcherPlugin.php) that wraps `Magento\Theme\Model\View\Design::setDesignTheme()`. On each admin request, the plugin checks the route's `<full_action_name>` against the configured `fallbackRoutes` list:

- If the route is listed, the plugin forces `Magento/backend` as the active theme for that request. Hyvä observers and plugins exit early because `CurrentTheme::isHyvaAdminTheme()` returns false.
- If the route is not listed, the plugin lets the Hyvä theme apply normally.

This is per-request, not per-session — a merchant can edit a CMS page (Hyvä) and then click through to edit a product (legacy fallback) without changing configuration. Each page loads in the right theme automatically.

### Configuring fallback routes

Add routes to the `fallbackRoutes` argument in [`etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml):

```xml title="src/admin-theme-next-module/etc/adminhtml/di.xml"
<type name="Hyva\AdminThemeNext\Plugin\ThemeAdminhtmlSwitcherPlugin">
    <arguments>
        <argument name="fallbackRoutes" xsi:type="array">
            <item name="catalog_product_edit" xsi:type="string">catalog_product_edit</item>
            <item name="catalog_product_new" xsi:type="string">catalog_product_new</item>
            <item name="catalog_product_set_edit" xsi:type="string">catalog_product_set_edit</item>
        </argument>
    </arguments>
</type>
```

The route name matches the controller's `<full_action_name>` — the same value `$this->getRequest()->getFullActionName()` returns. Common values:

- `catalog_product_edit` — Edit product page.
- `catalog_product_new` — New product page.
- `customer_index_edit` — Edit customer page.
- `cms_page_edit` — Edit CMS page.

### Removing a route from fallback

When migrating an admin page to Hyvä, the fallback entry needs to be removed. Both the `edit` and `new` actions typically need removal, even when `NewAction::execute()` forwards to `edit`. The switcher plugin checks the original action name on the request before any `_forward()` happens.

!!! tip "Forwarded new actions need their own layout file"
    When `NewAction::execute()` calls `_forward('edit')`, Magento does not chase the forward when resolving layout handles. Add a small layout file at `<theme>/Magento_<Module>/layout/<new_handle>.xml` that imports the edit handle:

    ```xml
    <page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
          xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
        <update handle="<edit_handle>"/>
    </page>
    ```

## Legacy admin JavaScript globals shim

Magento admin controllers emit `on_click` strings on buttons that call global JavaScript helpers — `deleteConfirm`, `confirmSetLocation`, `setLocation`. These helpers are normally defined by `Magento_Backend/mage/adminhtml/globals.js`, loaded through RequireJS. The Hyvä reset theme strips RequireJS, so without a shim those helper names throw `Uncaught ReferenceError: deleteConfirm is not defined` when buttons are clicked.

### How the legacy JS shim works

Hyvä Admin Theme Next ships [`src/theme-admin-next/web/js/admin-legacy-compat.js`](../src/theme-admin-next/web/js/admin-legacy-compat.js), loaded directly from [`Magento_Theme/templates/root.phtml`](../src/theme-admin-next/Magento_Theme/templates/root.phtml) via a plain `<script>` tag. The shim registers three global functions matching the legacy signatures:

- `setLocation(url)` — navigates to the URL.
- `confirmSetLocation(message, url)` — shows a confirmation dialog; navigates on OK.
- `deleteConfirm(message, url, data)` — shows a confirmation dialog; on OK, submits a synthetic hidden-field POST form to the URL with `data` as hidden inputs.

The shim is synchronous and does not depend on Alpine or any other library being ready. It wires up before any button `on_click` can fire.

!!! info "Why root.phtml, not layout XML"
    Layout XML `<script src="..."/>` declarations emit through `$headContent` in the `root.phtml` template. In the Hyvä admin reset theme, the `requirejs-config` head block is removed, and with it the wiring that normally loads admin scripts through `$headContent`. Registering the shim directly in `root.phtml` bypasses that broken path and guarantees load order.

### Confirmation dialog UI

The shim's confirmation dialog renders through the [fylgja/alpinejs-dialog](https://github.com/fylgja/alpinejs-dialog) plugin wrapping the native `<dialog>` element. A single reusable `<dialog x-htmldialog>` is mounted at the end of `<body>` in `root.phtml`, bound to a global Alpine store `$store.adminConfirm` with an `ask(message): Promise<boolean>` method.

Native `<form method="dialog">` semantics handle OK/Cancel:

- OK button sets the dialog's return value to `ok`; the shim resolves the promise to `true`.
- Cancel, Escape key, or backdrop click close the dialog with `cancel`; the shim resolves to `false`.

The shim falls back to native `window.confirm()` if a click arrives before Alpine has hydrated — rare but defensive.

### Button templates require no changes

The toolbar partial and any form/grid button templates do not special-case delete or confirmation buttons. They render the provider's `on_click` verbatim. The shim handles the rest. A button provider that emits `onclick="deleteConfirm('Delete this?', 'url/to/delete/id/1')"` works identically in Hyvä and legacy admin.

## Selective RequireJS reintroduction

Some legacy admin functionality is hard to reproduce without RequireJS and KnockoutJS — for example the Conditions editor in promotional rules, the coupon code generator, the inline editors in some listings, or the Page Builder stage. For these pages, full Hyvä migration requires an Alpine.js rewrite that is not always prioritised.

### Current approach: fall back to legacy theme

The practical compromise today is to keep these pages in the fallback list. They render with the legacy `Magento/backend` theme, RequireJS loads normally, and the interactive admin works. Merchants see a less consistent UI when navigating between Hyvä and legacy pages, but no functionality is lost.

### Future approach: tactical RequireJS shim

A future iteration may introduce a per-page opt-in mechanism that loads a minimal RequireJS bundle on specific Hyvä pages (for example the sales rule form with Conditions editor). This would let most of the form render through Hyvä while preserving legacy interactivity for the non-migrated sections. No implementation exists today.

## Known incompatibilities

### Custom dashboard widgets

Dashboard widgets loaded through `Magento\Backend\Model\View\Page\Config\Dashboard` rely heavily on Chart.js bundled via RequireJS. The dashboard page currently falls back to the legacy theme for this reason.

### WYSIWYG editors

The TinyMCE 5 / PageBuilder WYSIWYG uses RequireJS-based module loading and custom admin button adapters. Forms that embed a WYSIWYG field (CMS block content, CMS page content, product description) either fall back to the legacy theme or render the field as a plain textarea in Hyvä. Full migration requires embedding the editor through an Alpine-compatible wrapper — work not yet done.

### Inline grid editors

Some listings declare `editor` components that replace a column's cell with an inline-edit input when clicked. These editors use KnockoutJS bindings and do not render under Hyvä. The cells fall back to plain text display; the admin must click through to the edit page to change values. No data loss — just a UX regression for affected columns.

## Coexistence verification

After configuring or updating `fallbackRoutes`, verify theme switching works correctly across the admin:

1. **Visit a migrated page** (for example `/admin/cms/block/edit/block_id/1`) — should render with Hyvä chrome (Tailwind styles, Alpine interactions).
2. **Visit a fallback page** (for example `/admin/catalog/product/edit/id/1`) — should render with legacy chrome (RequireJS loaded, `styles.css` applied).
3. **Click a link from Hyvä to legacy** — theme switches cleanly; no half-rendered chrome.
4. **Click a link from legacy to Hyvä** — theme switches cleanly; Hyvä assets load.
5. **Check browser console on every page** — no `ReferenceError: deleteConfirm is not defined` or similar legacy-global errors on Hyvä pages.

## Related topics

- **[Architecture of Hyvä Admin Theme Next](architecture.md)** — `CurrentTheme` service, layout observers, and theme gating.
- **[Adding and customising admin forms](forms.md)** — removing a form's route from `fallbackRoutes` when migrating.
- **[Troubleshooting Hyvä Admin Theme Next](troubleshooting.md)** — common coexistence issues and fixes.
