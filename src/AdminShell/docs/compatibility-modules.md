# Hyvä Admin compatibility modules

An admin compatibility module adds Hyvä Admin support to an existing Magento extension. Keep it independently installable and declare dependencies on the original extension and the Hyvä Admin components you use. See how the shell chooses a renderer in [From a menu click to a page](../../../docs/architecture.md#from-a-menu-click-to-a-page). The companion follows the same extension boundary as Hyvä storefront compatibility modules. [Hyvä compatibility module guidelines](https://docs.hyva.io/hyva-themes/compatibility-modules/development-guidelines.html)

Start with the module’s ordinary Magento layout, UI listing or form, data provider, and controller ACL. Hyvä discovers supported pages and reads controls contributed to those components by other modules. A standard listing or form uses its existing Magento layout. For PHP grids, discovery inspects the grid block and its wrapper, collection, columns and actions. A new Hyvä layout is useful when adding a feature such as an extra panel or order status tabs. [Translation coverage](../../AdminCompatibility/README.md)

The same adapter contracts are available to Magento, Hyvä Commerce and external modules. A discovered form with an unsupported field uses the original Magento form. A grid keeps an unsupported selectable column in its chooser and uses Magento’s original grid when the effective view shows that column.

## Create the companion

The example adds a native reference cell to an existing `Vendor_Items` admin listing. Its controller already enforces the Items ACL. Its data provider returns a scalar `reference` such as `PO-431` in each row. The following column sits inside the owner’s existing `<columns>` element in `view/adminhtml/ui_component/vendor_items_listing.xml` under the `Vendor_Items` module root.

```xml
<column name="reference">
    <settings>
        <bodyTmpl>Vendor_Items/grid/cells/reference</bodyTmpl>
        <label translate="true">Reference</label>
    </settings>
</column>
```

Magento resolves that template to `view/adminhtml/web/template/grid/cells/reference.html` in the same module. For example, the owner can display the value as code using its existing Knockout column binding.

```html
<code><span data-bind="text: $col.getLabel($row())"></span></code>
```

This nested markup needs a cell adapter for native rendering when the reference column is visible. The companion supplies four files under `app/code/Vendor/ItemsHyva/`.

```text
registration.php
etc/module.xml
etc/adminhtml/di.xml
view/adminhtml/templates/grid/reference.phtml
```

Add `registration.php` at the companion root.

```php
<?php
use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(ComponentRegistrar::MODULE, 'Vendor_ItemsHyva', __DIR__);
```

Add `etc/module.xml` to load its configuration after both owners.

```xml
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework:Module/etc/module.xsd">
    <module name="Vendor_ItemsHyva">
        <sequence>
            <module name="Vendor_Items"/>
            <module name="Hyva_AdminCompatibility"/>
        </sequence>
    </module>
</config>
```

For distribution through Composer, use type `magento2-module`, autoload `registration.php` in `files`, and map the `Vendor\ItemsHyva\` namespace to the module root in `psr-4`. Require the original extension's Composer package and `hyva-themes/magento2-admin-theme` with versions your companion supports. Magento's module sequence controls configuration order after installation.

## Register the native cell

Create `etc/adminhtml/di.xml` in the companion. The array key must match the original `bodyTmpl` exactly. The diagram follows a view with **Reference** visible. Every listing that uses this template receives the mapping.

```text
Vendor_Items                      Vendor_ItemsHyva
Original Knockout cell            Maps its bodyTmpl to PHTML in admin DI
         |                                  |
         +----------------+-----------------+
                          |
                          v
              Can Hyvä render this grid view?
                  |-- Yes -> Native grid uses the PHTML cell
                  +-- No  -> Magento grid uses Knockout inside the shell
```

```xml
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework:ObjectManager/etc/config.xsd">
    <type name="Hyva\AdminCompatibility\Model\Grid\CellTemplates">
        <arguments>
            <argument name="templates" xsi:type="array">
                <item name="Vendor_Items/grid/cells/reference" xsi:type="string">Vendor_ItemsHyva::grid/reference.phtml</item>
            </argument>
        </arguments>
    </type>
</config>
```

Create `view/adminhtml/templates/grid/reference.phtml` in the companion. The block receives `column`, `row` and `cell_id`. Here the original provider supplies a scalar reference.

```php
<?php
$column = $block->getData('column');
$row = $block->getData('row');
?>
<code><?= $escaper->escapeHtml((string) ($row[$column['key']] ?? '')) ?></code>
```

The table supplies the prepared row and the normalized column key on every render. Reading `$row[$column['key']]` also works when another listing reuses the same body template under a different column name. Keep escaping appropriate to each output context. [Column translation](../../AdminCompatibility/Model/Grid/ListingColumns.php) · [Table rendering](../../AdminCompatibility/view/adminhtml/templates/grid/table.phtml)

## Enable and verify the example

Run these commands from the Magento root with `Vendor_Items` and Hyvä Admin installed. Include the module in your normal DI compilation and admin static deployment for production.

```sh
bin/magento module:enable Vendor_ItemsHyva
bin/magento setup:upgrade
bin/magento cache:clean config layout block_html
```

1. Open the original Items menu entry with an authorized role and choose a view with **Reference** visible. Inspect a known row. Its reference should appear in a `<code>` element inside `tr[data-grid-row]`. Sorting, paging and actions should use the original provider and controllers.
2. Open **Original Magento page** from the footer. The same row should show the same value through the owner’s Knockout template. An administrator without the Items permission should receive Magento’s ordinary access denial on the route.
3. To check automatic fallback in a development installation, point the DI mapping temporarily at a missing PHTML file and clean the config, layout and block HTML caches. With **Reference** visible the original Magento grid should render inside the shell. When a saved view hides that column, the rest of the grid can still render natively and the column remains in the chooser. Restore the mapping and clean the caches after the check.

### Try it on Magento’s CMS Pages grid

On a development installation with sample CMS pages, you can use the stock **Content → Pages** listing to run the example without `Vendor_Items`. Keep the companion name `Vendor_ItemsHyva`. In its module sequence replace `Vendor_Items` with `Magento_Cms`. In the DI mapping change the array key to `Vendor_ItemsHyva/grid/cells/reference`. Copy the Knockout template shown above into the companion at `view/adminhtml/web/template/grid/cells/reference.html`.

Add the following `view/adminhtml/ui_component/cms_page_listing.xml` to the companion. Magento merges its `bodyTmpl` into the existing ID column and the data provider already supplies `page_id`. The same PHTML reads the value through the column key.

```xml
<?xml version="1.0"?>
<listing xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="urn:magento:module:Magento_Ui:etc/ui_configuration.xsd">
    <columns name="cms_page_columns">
        <column name="page_id">
            <settings>
                <bodyTmpl>Vendor_ItemsHyva/grid/cells/reference</bodyTmpl>
            </settings>
        </column>
    </columns>
</listing>
```

Use the same enable and cache commands, then open **Content → Pages** and check a visible ID in both renderers.

## Adapt one control

In developer mode, filter the console for `[Hyvä Admin]` when a page falls back. The warning identifies the route, how Magento rendered it, and the reason. For example, `config-unsupported-frontend-model` names the `system.xml` field and PHP class to adapt.

- A module can declare a native field renderer in its own `system.xml` using `<attribute type="hyva_admin_renderer">Vendor\Module\Model\Config\Renderer</attribute>`. The class implements [FieldRendererInterface](../../AdminCompatibility/Model/Config/Renderer/FieldRendererInterface.php) and receives the prepared Magento element. To keep the module independent of the admin theme, choose `Hyva\AdminCompatibility\Model\Config\Renderer\LayoutControl` and implement `getHyvaAdminField($element)` on the original frontend block. Return an array with the `controlBlock` alias and the values the template needs. Declare that child block under `hyva.admin.config.field` in `hyva_admin_configuration.xml`. Existing integrations can also register a renderer by original frontend model in the [renderer registry](../../AdminCompatibility/Model/Config/RendererRegistry.php).
- Register a [legacy grid column renderer](../../AdminCompatibility/Model/Grid/Column/LegacyRendererInterface.php) in [LegacyColumns](../../AdminCompatibility/Model/Grid/LegacyColumns.php) under a unique key in `renderers`. The renderer decides which prepared columns it supports. Other columns continue through the shared grid.
- Register [native form fields and validators](../../../docs/form-extensions.md) when a custom control participates in the original Save. Use a named optional slot for independent panels and actions.
- Add blocks, scripts, and templates in `view/adminhtml/layout/hyva_<handle>.xml`. That handle can also run on the compatibility shell. Attach native controls to named blocks that exist on the native layout. Child themes can override those controls through Magento inheritance.
- Use Tailwind classes in the module’s templates; list the paths and file types to scan in `view/adminhtml/tailwind/hyva-admin.json`. Put other rules in the manifest’s `source` stylesheet and use the shell’s tokens. [Admin asset registration](../view/adminhtml/tailwind/README.md)

## Extend other listing controls

To append a control to a standard text cell, use the `decorations` argument. An installed ScopeHint module uses this hook to display the scope information already present in its product rows.

For a custom filter, register a `ListingFilterAdapterInterface` under `ListingExtensions.filters` with its `field`, an array of listing namespaces named `listings`, and the `adapter` object. The media gallery asset filter uses this registration for Products, CMS and category usage.

For a custom row or mass action, register an object in `rowActions` or `bulkActions` on `ListingExtensions`. Its [action adapter](../../AdminCompatibility/Model/Grid/ListingActionAdapterInterface.php) matches the listing namespace, action name and prepared configuration. Return a standard Magento action definition, keeping the signed original URL, confirmation, method and any ACL. A row adapter receives the complete prepared row. A bulk adapter receives an empty row and keeps the original action type. Returning `null` requests the original grid. The Page Builder template delete action is a [working adapter](../../AdminCompatibility/Model/Grid/PageBuilderTemplateRowActions.php).

Magento’s navigation buttons, split-button options and toolbar links appear alongside the listing. A link can open a signed admin destination or a public page such as vendor documentation. Standard row actions, mass actions and inline editors are discovered from their prepared configuration. For a button requiring a different destination, override only that button under `DiscoveredListingControls.listings.<namespace>.buttons` in admin DI. Set its `replaced` item to `true` when the listing's native layout handle supplies the control itself. A page block that only serves such a control, such as a legacy modal, can be declared under `LayoutPresentation.replacedGridBlocks` by name, class and template; discovery then ignores it and the native handle removes it. The Hyvä Commerce Form Builder companion overrides its Add button and the prefix used for batch validation messages.

A stock data provider can scope a listing using Magento’s `filter_url_params`. Discovery keeps supported route and query values through filtering, paging, and grid refreshes. A bulk action or export must carry the same scope to its original controller.

## Supply a native page in layout XML

An extension can supply an entire page in `view/adminhtml/layout/hyva_<full_action_name>.xml`. Include `hyva_admin_replacement_content` and put the native blocks in `hyva.admin.content`. The original controller authorizes the request. The native page uses its own action layout and the shared admin shell. Original Magento continues to use the ordinary action layout.

```xml
<update handle="hyva_admin_replacement_content"/>
<body>
    <referenceContainer name="hyva.admin.content">
        <block name="vendor.reports.summary" template="Vendor_Reports::summary.phtml"/>
    </referenceContainer>
</body>
```

For a listing, include `hyva_admin_discovered_grid`, move `hyva.admin.grid` to `hyva.admin.content`, and set the block's string argument `listing` to the UI component namespace. The renderer prepares the original listing's authorized data provider, columns, filters and actions. Surround the grid with native layout blocks for any additional controls.

Merchants can opt a plain PHTML page into the shell with the **Native Handles** textarea. An extension that supplies a replacement layout works with the textarea empty.

## Own a route

A custom workflow can register its Magento full action name, ACL and layout handle together in `etc/adminhtml/di.xml`.

```xml
<type name="Hyva\AdminFoundation\Model\Routing\RouteRegistry">
    <arguments>
        <argument name="routes" xsi:type="array">
            <item name="vendor_feature_record_index" xsi:type="array">
                <item name="resource" xsi:type="string">Vendor_Feature::records</item>
                <item name="replacementLayout" xsi:type="string">vendor_feature_native_records</item>
            </item>
        </argument>
    </arguments>
</type>
```

Put the page's blocks inside `<referenceContainer name="hyva.admin.content">` in `view/adminhtml/layout/vendor_feature_native_records.xml`. A replacement starts with an empty main content area. Magento loads the global admin shell, the replacement handle and the Hyvä-prefixed action updates. The original route's blocks, scripts and supplemental layout handles load on **Original Magento page**. Include any required page-specific dependencies in the replacement XML with `<update handle="…"/>` or `<head>`.

Use the `layout` key for an additive handle that needs the original route's blocks and containers.

For a conditional route, use a `capability` item whose string value names a DI service or virtual type implementing [RouteCapabilityInterface](../../AdminFoundation/Model/Routing/RouteCapabilityInterface.php) or [ThemeRouteCapabilityInterface](../../AdminFoundation/Model/Routing/ThemeRouteCapabilityInterface.php). Magento resolves the service when handling that route. Check the original ACL and inspect the prepared page. Return `false` when Magento should render it.

Test as both a full administrator and a role without the original action’s permission.

### Sales payment details

A custom group in the shared Payment Methods configuration section can declare `<attribute type="hyva_admin_native_group">1</attribute>` in `system.xml`. The native editor checks that it can render each child field.

A payment method that uses Magento's default payment information block can opt in to the native summary with `<hyva_admin_simple_payment>1</hyva_admin_simple_payment>` under its payment method in `etc/config.xml`. For a server-rendered payment detail, set the original block's `hyva_admin_native_template` layout argument to its exact native-compatible template. Repeat the declaration on any custom child templates. Use a layout move in the corresponding native handle to place the existing block in one of the following containers.

| Native handle | Container |
| --- | --- |
| `hyva_admin_order_view` | `hyva.admin.order.payment.extensions` |
| `hyva_admin_sales_document_create` | `hyva.admin.document.create.before.totals` |
| `hyva_admin_sales_document_view` | `hyva.admin.document.payment.extensions` |

Declare boolean credit memo choices under `default/admin/hyva_admin/creditmemo_flags` in `etc/config.xml`, using each Magento form field name as the configuration key with value `1`. A rejected submission restores its checked or unchecked value on the signed retry page.
