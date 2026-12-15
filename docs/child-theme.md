# Create an admin child theme

Use a child theme for branding, template overrides and layout changes specific to one installation. The parent for native admin pages is `Hyva/admin`. Magento resolves missing files through `Hyva/admin`, `Hyva/admin-reset` and finally `Magento/backend`. Use a [compatibility module](compatibility-playbook.md#ship-it-as-a-compatibility-module) when an extension needs PHP behavior or an addition that should also appear on the compatibility shell.

## Register the theme

Create `app/design/adminhtml/Acme/operations` in the Magento project. In this directory, create `registration.php`.

```php
<?php
use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(ComponentRegistrar::THEME, 'adminhtml/Acme/operations', __DIR__);
```

Add `theme.xml` beside it.

```xml
<?xml version="1.0"?>
<theme xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
       xsi:noNamespaceSchemaLocation="urn:magento:framework:Config/etc/theme.xsd">
    <title>Acme Operations</title>
    <parent>Hyva/admin</parent>
</theme>
```

Magento discovers locally registered themes in this directory. For a separately distributed theme, include a `magento2-theme` Composer package with `registration.php` in `autoload.files` and require the compatible admin package. [Magento admin theme registration](https://developer.adobe.com/commerce/frontend-core/guide/themes/create-admin)

## Add something visible

To add a team label beside the footer links, create `Magento_Backend/layout/hyva_default.xml` inside the child theme.

```xml
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <referenceContainer name="hyva.admin.footer.links">
            <block class="Magento\Backend\Block\Template" name="acme.operations.footer.label"
                   template="Magento_Backend::operations/footer-label.phtml"/>
        </referenceContainer>
    </body>
</page>
```

Create `Magento_Backend/templates/operations/footer-label.phtml`.

```php
<span><?= $escaper->escapeHtml(__('Acme Operations')) ?></span>
```

To replace existing markup, match its Magento template identifier. For example, the native theme's `Magento_Backend::admin/brand.phtml` delegates to `Hyva_AdminShell::admin/brand.phtml`. Copy the [shell template](../src/AdminShell/view/adminhtml/templates/admin/brand.phtml) to `Hyva_AdminShell/templates/admin/brand.phtml` in the child. Keep the permission check, accessible label and navigation hooks when changing the mark. Module-provided templates follow the same rule, for example `Hyva_AdminCompatibility/templates/grid/cell/text.phtml`.

## Translate a label

The footer uses Magento’s `__()` phrase helper. For a German label that works on both registered and discovered pages, add the following row to `i18n/de_DE.csv` in an enabled module, for example `Vendor_ItemsHyva`.

```csv
"Acme Operations","Acme-Betrieb"
```

A child theme can also supply `i18n/de_DE.csv`. That works when the child is active as Magento loads the dictionary, as on the native Operations dashboard. A discovered UI listing can switch to the child later in the request, so use the module dictionary for labels shared across these pages. Keep placeholders such as `%1` in each translation. For JavaScript-driven controls, pass translated labels from the template using `escapeHtmlAttr()` and read them from the DOM. [Configuration search template](../src/AdminImprovements/view/adminhtml/templates/config/search.phtml)

Deploy static assets for the locale, clean the `translate` cache and select the matching interface locale in the admin account to check the result.

## Select and verify

With the standard legacy admin design active, run these commands from the Magento root. Include every deployed admin locale in your static-content deployment.

```sh
bin/magento setup:upgrade
bin/magento config:set admin/hyva_admin/theme Acme/operations
bin/magento config:set admin/hyva_admin/enabled 1
bin/magento setup:static-content:deploy -f --area adminhtml --theme Acme/operations en_US
bin/magento cache:clean config layout block_html
```

Open a native page such as a supported Products listing. Confirm the footer label and the child theme path in its static asset URLs. Use **Original Magento page** to check the legacy view. The compatibility shell renders on the active legacy theme, so put shared layout contributions in an enabled module. Select the child with `admin/hyva_admin/theme` only: Mage-OS's **Admin Design** select does not list Hyvä Admin themes, and its theme applies to the pages Hyvä Admin opens in the original admin. To switch back, restore the previous `admin/hyva_admin/theme` value and clean the same caches.

## What a child theme can change

- **Templates**: any template by its Magento identifier, such as `Hyva_AdminShell/templates/...`, `Hyva_AdminCompatibility/templates/...` or `Magento_Backend/templates/...`.
- **Layout**: `hyva_<handle>.xml` files under a module folder, which load after the regular page layout on native pages.
- **Named styles**: the classes of buttons, inputs, panels, dialogs, menus, section frames and the other shared parts, in `Hyva_AdminShell/layout/hyva_admin_styles.xml`. [Change the admin's look with layout XML](theme-styles.md)
- **Icons**: the shared SVGs under `Hyva_AdminFoundation/web/svg/`, which follow Magento's theme fallback.
- **Translations**: `i18n/<locale>.csv`, with the limits described above.
- **Static CSS**: for a few theme-specific rules, add a file under the child's `web/css` and reference it with a layout `<head><css src="css/operations.css"/></head>`.

## Build the child's stylesheet

Each admin theme has its own compiled stylesheet. Tailwind classes in the child's templates and layout files are included: the build scans the `templates`, `layout`, `page_layout` and `ui_component` folders of the child and of every theme between it and `Hyva/admin`. For utilities shared between themes, keep the templates or class sources in a module with a `view/adminhtml/tailwind/hyva-admin.json` manifest instead.

Build it with `bin/magento hyva:admin:build --theme Acme/operations`, or let static-content deployment build it for the selected theme. Otherwise the first admin page builds it. The compiled files are written under `pub/static/_cache/admin`. [Admin styles](../src/AdminShell/view/adminhtml/tailwind/README.md)
