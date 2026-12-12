# Start here: third-party developers

This page is for agencies and extension vendors. You want your own module or admin theme to work in Hyvä Admin and to look your way, without plugins, preferences or class rewrites. Each section names the task and links to the guide that covers it. The [documentation index](README.md) lists every guide. Upgrading from `v4`: [What changed in this release for extension developers](changes-for-extension-developers.md).

## What you install

The `hyva-themes/magento2-admin-theme` package has five modules:

- `Hyva_AdminFoundation` picks the admin theme per request, holds the route registry and builds the admin stylesheet.
- `Hyva_AdminShell` is the `Hyva/admin` theme: navigation, header, sign-in pages, Appearance and the named styles.
- `Hyva_AdminCompatibility` translates Magento's grids, forms and Configuration sections into native pages.
- `Hyva_AdminImprovements` adds Quick Search, Configuration search and the Media Gallery.
- `Hyva_AdminHyvaGrid` styles grids built with the optional upstream Hyvä Admin grid module.

Hyvä Commerce features need the separate `hyva-themes/commerce-admin-theme-compat` package. Installation and settings are in the [README](../README.md#installation).

## Make your module's admin pages work

Most pages need nothing. The translation layer reads your module's UI component XML and legacy PHP blocks, and keeps Magento's original page for anything it does not understand.

1. Open each of your admin pages in developer mode.
2. If a page shows Magento's original screen, read the report: filter the browser console for `[Hyvä Admin]`. It names the control that stopped translation. [Diagnose a page that falls back](architecture.md#diagnose-a-page-that-falls-back)
3. Describe that one control in `etc/adminhtml/di.xml`. Do not rebuild the page.

[What is automatic](compatibility-playbook.md#what-is-automatic) lists what needs no code. [Where each kind of change goes](compatibility-playbook.md#where-each-kind-of-change-goes) maps each blocker to its DI type. Name layout files `hyva_<ui_component_name>.xml` or `hyva_<action_handle>.xml`; they load only when the page renders natively. [Layout file names](compatibility-playbook.md#layout-file-names)

To ship support for someone else's extension as a separate module, see [Build a compatibility module](../src/AdminShell/docs/compatibility-modules.md).

## Change the look

Every shared class list (buttons, inputs, cards, menus, dialogs, grid parts) is a named style such as `control.input` or `section-frame.card`. Change it in `hyva_admin_styles.xml`:

- in a child theme, at `Hyva_AdminShell/layout/hyva_admin_styles.xml`, for one installation's look;
- in a module, at `view/adminhtml/layout/hyva_admin_styles.xml`, for changes that ship with your extension.

Find names with `bin/magento hyva:admin:styles:list "<pattern>"`. [Change the admin's look with layout XML](theme-styles.md) covers replace, add and remove. [Create an admin child theme](child-theme.md) covers templates, icons and translations.

## Reuse a component

Before you build a card, picker, row editor or file field, check the [shared UI components index](ui-components.md#index). Each entry shows how to print it, its options, its named styles and its script events.

## Extend grids

A translated grid takes [presentation options](ui-components.md#grid-presentation-options): the primary column, compact columns, status tones, column order, the pager's noun, a [row menu](ui-components.md#row_menu) and [icon columns](ui-components.md#icon_columns). Set them in `etc/adminhtml/di.xml` or as block arguments in a `hyva_<handle>.xml` layout file.

In developer mode, an unknown option name or a `row_menu` or `icon_columns` value in the wrong shape throws an error that names the nearest valid option. In production it is logged and the grid leaves the bad option out.

To render one cell differently, see [Register the native cell](../src/AdminShell/docs/compatibility-modules.md#register-the-native-cell). Filters, columns, bulk actions, exports, pre-made views and report pages that discovery cannot read alone are in [Extend a Magento admin grid](grid-extensions.md).

## Extend forms

Custom controls, validators, value adapters, RequireJS mixins, panels beside a form and legacy PHP forms are covered in [Extend a Magento admin form](form-extensions.md).

To hook your scripts into the admin's own, use the shared helpers and events in [Scripts: shared helpers and events](scripts.md).

## What you can rely on

Hyvä Admin is in alpha, so [extension points can still change](../README.md#alpha-status). Build on these, not on internals:

- **Named style names**, as `hyva:admin:styles:list` prints them, and their aliases.
- **Documented options**: grid presentation options, `FieldExtensions`, `Compatibility` and `LegacyFormExtensions` arguments as the guides describe them.
- **The `window.hyvaAdmin*` globals** documented in [ui-components.md](ui-components.md), [theme-styles.md](theme-styles.md#in-scripts) and [form-extensions.md](form-extensions.md), such as `hyvaAdminStyles` and `hyvaAdminProductSelector`.
- **View models** required through `$viewModels->require(...)`, such as `Hyva\AdminShell\Ui\Styles`.

Style holder classes (`ControlClasses`, `SectionFrame` and the other `Ui` classes) define the defaults. Read their values through `$styles->get('<name>')`, not as class constants, or a theme cannot restyle your markup. Static helpers such as `FileField::attribute()`, `PickerConfig::classes()` and `ImageRow::removeButton()` take `$styles` as their last argument. Calling them without it is deprecated.

## Check your work

- Open every route your module touches in developer mode. No `[Hyvä Admin]` report should remain, and an unknown style name throws there too.
- Run `bin/magento hyva:admin:styles:list --overridden` to see each style your module or theme changes, next to its default. Add `--theme Vendor/theme` for a child theme.
- Run the styles codemod from the Magento root to find templates that still print class constants. Without `--write` it changes nothing and reports what it would convert, and what needs a manual change:

  ```sh
  php vendor/hyva-themes/magento2-admin-theme/dev/styles-codemod.php app/code/Acme/Points
  ```

- Follow [Verifying a change](compatibility-playbook.md#verifying-a-change): save round-trips, a role without save permission, and the original page for comparison.

## Example: a grid option and a style override

Module `Acme_Points` has a UI listing named `acme_points_listing`. It names the row by customer, shows the status as a pill and restyles primary buttons. No PHP is needed.

`etc/adminhtml/di.xml`:

```xml
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework:ObjectManager/etc/config.xsd">
    <type name="Hyva\AdminCompatibility\Model\Grid\DiscoveredListing">
        <arguments>
            <argument name="presentation" xsi:type="array">
                <item name="acme_points_listing" xsi:type="array">
                    <item name="primary_column" xsi:type="string">customer_name</item>
                    <item name="status_tones" xsi:type="array">
                        <item name="status" xsi:type="array">
                            <item name="active" xsi:type="string">success</item>
                            <item name="expired" xsi:type="string">neutral</item>
                        </item>
                    </item>
                    <item name="record_noun" xsi:type="string">points entries</item>
                </item>
            </argument>
        </arguments>
    </type>
</config>
```

`view/adminhtml/layout/hyva_admin_styles.xml`:

```xml
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <referenceBlock name="hyva.admin.styles">
            <arguments>
                <argument name="styles" xsi:type="array">
                    <item name="button.primary" xsi:type="array">
                        <item name="remove" xsi:type="string">bg-action border-action</item>
                        <item name="add" xsi:type="string">bg-ink border-ink</item>
                    </item>
                </argument>
            </arguments>
        </referenceBlock>
    </body>
</page>
```

`view/adminhtml/tailwind/hyva-admin.json`, so the stylesheet build compiles the new classes:

```json
{
    "scan": {
        "view/adminhtml": ["phtml", "xml"]
    }
}
```

Then clean the caches and check the result:

```sh
bin/magento cache:clean config layout block_html full_page
bin/magento hyva:admin:styles:list --overridden
```

A module's style override applies on every admin page, not only on its own. Keep module overrides for your own named styles where you can, and leave installation-wide changes to a child theme.
