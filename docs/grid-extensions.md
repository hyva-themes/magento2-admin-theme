# Extend a Magento admin grid

A grid needs no registration when it follows Magento's conventions. This page says what discovery reads and names the registries for the cases it cannot read alone. Register each in your module's `etc/adminhtml/di.xml`. The grid presentation options (primary column, status tones, row menu and so on) are in [Grid presentation options](#grid-presentation-options). What each stock grid covers is in [What the translation layer covers](admin-compatibility.md#grids).

## What discovery reads

Magento’s merged listing XML or prepared PHP column set supplies added columns automatically. Standard UI listing filters can be declared on a column or in the toolbar, including numeric and date ranges.

Pages whose XML places a standard UI listing in `content` can use the shared grid automatically. Initial reads and grid refreshes use the original page controller’s ACL and check any ACL the data provider declares. For scoped listings, the stock data provider’s wildcard URL filters must match the filters Magento actually applied. CSV and XML export through Magento’s shared endpoint require an explicit provider ACL for discovered listings. Hyvä Admin translates prepared button providers and Magento widget toolbar buttons, including split-button choices with signed navigation URLs. Standard bulk actions submit the current selection to the original signed POST and display confirmation when declared.

Older Magento toolbar declarations, presentation-only HTML cells, and passive blocks beside the listing also translate. A legacy date filter whose class converts the submitted date itself receives the stock input, and Magento's own filter converts it; the grid keeps the original page when that conversion reads a different day. A grid page whose action forwards, unchanged, to another action of the same controller with the same ACL resource is discovered on the target action. A filters component that only hides the filter of a field the page address fixes can be declared in `filterComponents` on `DiscoveredListingControls` (Adobe Commerce Webhooks Logs is). Extension listings that follow these conventions can use automatic discovery. Unsupported interactive controls retain the original Magento experience. Modules can extend the shared grid through its named blocks in `hyva_<handle>.xml` or register an adapter for a custom workflow.

The shell supplies the title when a listing redeclares only `page.title` in `main.top`. A cell template that simply binds `html="$row()[$col.index]"` on a `div` or `span` uses the same checked HTML renderer as Magento’s HTML column. Dedicated `ui-select` filters with local options support multiple values, including in saved views.

Use the standard Magento UI listing or PHP grid block in the module’s existing admin layout. Discovery reads the merged page, the current administrator’s view, and the original grid controls. It attaches the shared grid layout and the assets needed for the prepared controls. To add a feature such as summary tiles, extend the native grid using a layout handle. Cell templates receive the prepared `column` and `row` data. [Register the native cell](#register-the-native-cell)

## Pre-made views

How views work for the merchant is in [What the translation layer covers](admin-compatibility.md#grids).

A module declares pre-made views for a listing namespace on `Hyva\AdminCompatibility\Model\Grid\View\ViewPool` in `etc/adminhtml/di.xml`: a code with a `label`, `sortOrder`, `snapshot` (`filters`, `search`, `sorting`, `pageSize`, `columns`) and an optional `countProvider` (`ViewCountProviderInterface`) for the number on the tab. Declarations merge by listing and code, and `disabled` removes one. Snapshots are checked against the listing's filters, sortable columns and columns before they are applied. The Orders listing ships To ship, Awaiting payment, Pickup and Failed payments; its summary tiles open the same views. [Orders views](../src/AdminCompatibility/etc/adminhtml/di.xml)

## Filters, columns and inline editing

Register a `ListingFilterAdapterInterface` under the `filters` argument of `Hyva\AdminCompatibility\Model\Grid\ListingExtensions` for specialized filter input and metadata, with its `field`, the `listings` it applies to and the `adapter` object. The Asset adapter normalizes Magento’s bracketed selection, loads selected labels, and uses the prepared signed search route. [Asset filter adapter](../src/AdminCompatibility/Model/Grid/Filter/AssetFilter.php)

Register text conversions on [ListingColumns](../src/AdminCompatibility/Model/Grid/ListingColumns.php) for known column classes and components. Discovery reads the stock inline editor’s save route, ACL resource, and record identifier and adds its assets when available. [ListingEditor](../src/AdminCompatibility/Model/Grid/ListingEditor.php) checks those declarations against the prepared editor. Use `preserveIfPresent` for prepared fields that Magento treats as unset when absent. Batch edit also requires the prepared `editSelected` callback and the original controller’s `batchErrorPrefix` for identifying failed rows in a partial save. Unsupported components or actions route to Magento’s complete grid.

## PHP block grids

For a PHP block grid that requires custom preparation, configure [LegacyListing](../src/AdminCompatibility/Model/Grid/LegacyListing.php) with its stock grid block name and ACL. It checks the candidate theme’s merged layout before the renderer is selected. An adapter can set a `row_url_mapper` closure on the prepared grid to refine a row’s signed URL or return `null` to hide the link. Shared link permission checks still apply. Supported PHP columns include text, option labels, numeric ranges, and localized dates alongside signed row links. The original workflow opens when the translator encounters an unsupported column or filter.

Register supported PHP bulk actions on [LegacyMassActions](../src/AdminCompatibility/Model/Grid/LegacyMassActions.php) with the grid name, stock selection fields, signed routes, and ACL resources. The adapter preserves the prepared labels, confirmation text, and a declared required select. Unknown actions or additional controls open the original grid.

Register stock PHP exports on [LegacyExports](../src/AdminCompatibility/Model/Grid/LegacyExports.php) with the prepared export key, URL path, and ACL resource. The grid carries its active filters and sort order in the signed export links.

## UI bulk actions

The shared grid displays one level of Magento tree mass actions as a menu. Each choice keeps its own signed POST URL, permissions and confirmation. The choices can come from an array or a JSON-serializable options provider.

UI bulk actions can declare `filteredSelection` when the original controller resolves Magento’s UI provider filters and exclusions. The shared controls carry the listing namespace and active filters with the signed POST.

## Report grids

Reports → Wish Lists uses the shared report grid with Magento's store switcher, which filters the report by `store_ids` as the original does. Other report grids with a stock grid container can be declared on `Hyva\AdminCompatibility\Model\Report\GridPage` `routes` in `etc/adminhtml/di.xml`: the ACL `resource`, the page `path`, the container class, and optionally the container's layout `block`, the store switcher block (`scope`) and its `store_var`. Register the same action on the route registry with the `GridPage` capability and a layout that updates `hyva_admin_product_report_grid` and removes the stock blocks. A report whose index action forwards to the report action chooses its theme again when the report creates its page.

## Sales reports

Report pages are declared on `Hyva\AdminCompatibility\Model\Report\SalesReportRoutes` in `etc/adminhtml/di.xml`, keyed by full action name: the ACL `resource`, the grid `container` class and either the filter `form` class or, for a period report built on `Magento\Reports\Block\Adminhtml\Grid`, the `export` part of its action names (`Customer` for `exportCustomerCsv`, an empty string for `exportCsv`). Register the same action on the route registry with the `SalesPage` capability and the `hyva_admin_period_report` (or `hyva_admin_sales_report`) layout. A report controller outside `Magento_Reports` also needs the `SalesReportFilters` plugin, which turns the native date range into Magento's filter. Adobe Commerce's Invitations reports (General, Customers, Conversion Rate) are declared this way. A module's subclass of a stock text, number, date or currency cell renderer displays as text while its cells contain no markup.

## Grid row menu

**What and when.** Every row of the shared grid has one "⋯" [menu](ui-components.md#menu) (`grid/cell/actions.phtml`). Clicking the
row still opens the record.

**Options.** `ViewModel\GridRowMenu` orders it: the action that opens the record, then every other row action Magento
or a module declares, in their order (Quick edit follows the first), then destructive actions (delete, remove, cancel,
void…) in red after a rule. Icons come from each action's key and label.

When a listing has no row delete but a plain bulk delete, the menu offers Delete for the row: it posts the bulk
action's URL, fields and confirmation with this record as the whole selection, so the ACL stays Magento's. It always
asks first, and is not offered when other rows have their own Delete (a row without one cannot be deleted). A listing
with no row actions but such a bulk delete still gets the "⋯" (newsletter subscribers).

**Extend.**

- Add, rename or promote items with the [`row_menu`](#row_menu) presentation option.
- A legacy grid whose rows only link to an edit page with a Delete declares it in `Model\Grid\LegacyGrid`'s
  `rowDeletes` (di.xml, keyed by the grid's layout name): `route`, `param` (request param), `id` (row id field),
  `name` (row name field), optionally `when` (row field => value) and `guard`. The route also needs its ACL in
  `Model\Grid\RowActions`' `postResources`. A `guard` (`Model\Grid\RowMenu\RowGuardInterface`, the same contract as a
  `row_menu` item's guard, given the record's data) leaves Delete out for records Magento always refuses (the default attribute set, a role the signed-in administrator has). Price rules, tax
  rules, ratings, attribute sets, user roles and merchant-added product attributes use it.

## Grid presentation options

**What and when.** How a translated grid presents its columns, filters, pager and row menu. Every option is optional.

**Options.** `GridPresentation::OPTIONS` (`Hyva\AdminCompatibility\ViewModel\GridPresentation`):

| Option | Holds | Effect |
| --- | --- | --- |
| `primary_column` | column key | the column that names the row; it is pinned and opens the record |
| `identifier_columns` | list of column keys | columns that hold the record ID (default `id`, `entity_id`); they open the record |
| `link_columns` | list of column keys | further columns that open the record, such as a scope |
| `compact_columns` | list of column keys | columns that stay on the row on narrow screens; the others fold into its details |
| `quantity_columns` | list of column keys | columns shown as stock quantities |
| `status_tones` | column => option value => tone | shows the value as a status pill: `success`, `warning`, `danger`, `info` or `neutral` |
| `column_order` | list of column keys | the columns the grid starts with, in order; the rest follow. An admin's saved view keeps its own order |
| `filter_priority` | list of filter keys | the filters shown first, in order |
| `record_noun` | string | what the pager calls the records ("1–20 of 207 products"), translated. Without it the grid's title is used when it reads as a short plural noun, otherwise "results" |
| `icon_columns` | column => option value => icon | see [`icon_columns`](#icon_columns) |
| `row_menu` | `label`, `label_column`, `labels`, `actions` | see [`row_menu`](#row_menu) |

In a list the item values are the keys; item names are free.

**Print it.** Set options in either place; a block argument wins over the di.xml value of the same option:

- arguments of the `hyva.admin.grid` block in a `hyva_<handle>.xml` layout file
  ([Layout file names](compatibility-playbook.md#layout-file-names)), as `hyva_admin_orders.xml` does with
  `<argument name="column_order" xsi:type="array">…</argument>`;
- for a discovered listing, `DiscoveredListing`'s `presentation` argument in `etc/adminhtml/di.xml`, keyed by the
  listing name (the UI component name, or a legacy grid's layout name):

```xml
<type name="Hyva\AdminCompatibility\Model\Grid\DiscoveredListing">
    <arguments>
        <argument name="presentation" xsi:type="array">
            <item name="vendor_points_listing" xsi:type="array">
                <item name="primary_column" xsi:type="string">customer_name</item>
                <item name="identifier_columns" xsi:type="array">
                    <item name="entry_id" xsi:type="string">entry_id</item>
                </item>
                <item name="compact_columns" xsi:type="array">
                    <item name="points" xsi:type="string">points</item>
                    <item name="status" xsi:type="string">status</item>
                </item>
                <item name="status_tones" xsi:type="array">
                    <item name="status" xsi:type="array">
                        <item name="active" xsi:type="string">success</item>
                        <item name="expired" xsi:type="string">neutral</item>
                    </item>
                </item>
                <item name="filter_priority" xsi:type="array">
                    <item name="status" xsi:type="string">status</item>
                </item>
                <item name="record_noun" xsi:type="string">points entries</item>
            </item>
        </argument>
    </arguments>
</type>
```

**Errors.** An unknown option name in the di.xml `presentation`, and a `row_menu` or `icon_columns` value in the wrong
shape (from either place), throw in developer mode with what was expected:

```text
Hyvä Admin: Unknown grid option "compact_column" in the options of the "Points" grid. Did you mean "compact_columns"? Known: primary_column, identifier_columns, …
```

In production the message is logged once per request and the grid leaves out what it cannot use. The block reads only
the option names it knows, so a misspelt block argument is ignored without a message.

### `row_menu`

**What and when.** Adds to the [grid row menu](#grid-row-menu) (`ViewModel\GridRowExtras`).

**Options.**

- `label` heads the menu (`Order #%1`; %1 is the row's primary value).
- `label_column` heads the menu with another row field instead of the primary value (products: `sku`); the primary
  value stays the menu's name. A list of fields takes the first with a value (Design Configuration: store view, store,
  website); an option column shows its option's label. Without it, a primary value that is the same on every row of
  the page names no row: the menus then have no heading.
- `labels` renames the listing's own row actions (`view` → View order).
- `actions` adds items in order. Each needs a `label` and either `bulk` or `route`, not both:
  - `bulk` posts one of the listing's bulk actions (its key) for this row alone, with the bulk action's URL, fields
    and ACL. A download (PDF) runs at once; others ask with the item's `confirm` (`title`, `message`; %1 is the
    record) or the bulk action's own message.
  - `route` links to an admin route with `params` (request param => row field; `massaction_id` for the row's id) and
    `resource` (ACL, required). With `confirm` it asks first, then opens the URL (Magento's `confirmSetLocation`).
  - `guard`, on either: a `Model\Grid\RowMenu\RowGuardInterface`, given the row and the page's rows, that decides per
    row.

An item whose bulk action, ACL or param value is missing is left out. Orders use it for View order, Print packing slip
(with a `guard`: orders with a shipment), Resend confirmation and Cancel order…; invoices, shipments and credit memos
for View and Print.

```xml
<item name="sales_order_grid" xsi:type="array">
    <item name="row_menu" xsi:type="array">
        <item name="label" xsi:type="string">Order #%1</item>
        <item name="labels" xsi:type="array">
            <item name="view" xsi:type="string">View order</item>
        </item>
        <item name="actions" xsi:type="array">
            <item name="email" xsi:type="array">
                <item name="route" xsi:type="string">sales/order/email</item>
                <item name="params" xsi:type="array">
                    <item name="order_id" xsi:type="string">massaction_id</item>
                </item>
                <item name="resource" xsi:type="string">Magento_Sales::email</item>
                <item name="label" xsi:type="string">Resend confirmation</item>
                <item name="confirm" xsi:type="array">
                    <item name="title" xsi:type="string">Resend the confirmation of order #%1?</item>
                    <item name="message" xsi:type="string">The customer gets the order confirmation email again.</item>
                </item>
            </item>
        </item>
    </item>
</item>
```

### `icon_columns`

**What and when.** Shows a select column's options as icons, with the option's label as tooltip and accessible name.

**Options.** Column => option value => icon name, or an array with `icon` and `muted` (hint colour, for "off" values).
An option without a mapping, a multi-value cell and a missing icon show the text; sorting, filtering, column choice
and export are unaffected.

```xml
<item name="product_listing" xsi:type="array">
    <item name="icon_columns" xsi:type="array">
        <item name="type_id" xsi:type="array">
            <item name="simple" xsi:type="string">catalog/package</item>
            <item name="configurable" xsi:type="string">catalog/boxes</item>
        </item>
        <item name="visibility" xsi:type="array">
            <item name="1" xsi:type="array">
                <item name="icon" xsi:type="string">catalog/eye-off</item>
                <item name="muted" xsi:type="boolean">true</item>
            </item>
        </item>
    </item>
</item>
```

Products ships Type (`catalog/package`, `boxes`, `package-open`, `layers`, `calendar-check`, `download`, and `gift`
for Adobe Commerce gift cards) and Visibility (`catalog/eye-off`, `layout-grid`, `search`, `eye`).

**Extend.** A module adds its own product type with an item under `product_listing` › `icon_columns` › `type_id` and a
`Vendor_Module::name` icon.

## Register the native cell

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

This nested markup needs a cell adapter for native rendering when the reference column is visible. Put it in a companion module (`Vendor_ItemsHyva`) that sequences after `Vendor_Items` and `Hyva_AdminCompatibility` ([Ship it as a compatibility module](compatibility-playbook.md#ship-it-as-a-compatibility-module)).

In the companion's `etc/adminhtml/di.xml`, The array key must match the original `bodyTmpl` exactly. The diagram follows a view with **Reference** visible. Every listing that uses this template receives the mapping.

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

The table supplies the prepared row and the normalized column key on every render. Reading `$row[$column['key']]` also works when another listing reuses the same body template under a different column name. Keep escaping appropriate to each output context. [Column translation](../src/AdminCompatibility/Model/Grid/ListingColumns.php) · [Table rendering](../src/AdminCompatibility/view/adminhtml/templates/grid/table.phtml)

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

## Extend other listing controls

To append a control to a standard text cell, map the column's `bodyTmpl` to a PHTML template in the `decorations` argument of `Hyva\AdminCompatibility\Model\Grid\CellTemplates`. Hyvä Admin uses it to show the AvS ScopeHint module's scope information in product rows.

For a custom filter, register a `ListingFilterAdapterInterface` under `ListingExtensions.filters` with its `field`, an array of listing namespaces named `listings`, and the `adapter` object. The media gallery asset filter uses this registration for Products, CMS and category usage.

For a custom row or mass action, register an object in `rowActions` or `bulkActions` on `ListingExtensions`. Its [action adapter](../src/AdminCompatibility/Model/Grid/ListingActionAdapterInterface.php) matches the listing namespace, action name and prepared configuration. Return a standard Magento action definition, keeping the signed original URL, confirmation, method and any ACL. A row adapter receives the complete prepared row. A bulk adapter receives an empty row and keeps the original action type. Returning `null` requests the original grid. A row or discovered mass action, or its confirmation, that carries Magento's `__disableTmpl` needs no adapter: the native grid prints `${ }` literally, which is what the key asks for, so it drops the key when it is `true` or names every string that contains `${` (as Magento's data provider sanitizer sets it). A templated string the key leaves to Magento, through `false` or a missing entry, keeps the original grid. The routes and ACL resources of the stock mass actions on the product, customer, CMS and sales listings are the `actions` argument of `ProductBulkActions`, `CustomerBulkActions`, `CmsBulkActions` and `SalesBulkActions`.

Magento’s navigation buttons, split-button options and toolbar links appear alongside the listing. A link can open a signed admin destination or a public page such as vendor documentation. Standard row actions, mass actions and inline editors are discovered from their prepared configuration. An action or toolbar button must call a signed admin controller that accepts its method, or the original grid opens. Its controller's ACL resource hides it from admins without that resource. A controller that keeps the default `ADMIN_RESOURCE` and checks access in `_isAllowed()` has no resource to read, so its action is shown to every admin, as Magento's grid shows it, and the controller allows or refuses it on dispatch; declare it in `dynamicResources` on `PreparedAdminAction` to hide it instead. For a button requiring a different destination, override only that button under `DiscoveredListingControls.listings.<namespace>.buttons` in admin DI. Set its `replaced` item to `true` when the listing's native layout handle supplies the control itself. A page block that only serves such a control, such as a legacy modal, can be declared under `LayoutPresentation.replacedGridBlocks` by name, class and template; discovery then ignores it and the native handle removes it. The Hyvä Commerce Form Builder companion overrides its Add button and the prefix used for batch validation messages.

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

A page that only places grids of the upstream Hyvä Admin module 2.x needs no replacement layout: it is discovered and gets the same native page. [Upstream Hyvä Admin grids](../src/AdminHyvaGrid/README.md#native-pages-without-a-replacement-layout)

Merchants can opt a plain PHTML page into the shell with the **Native Handles** textarea. An extension that supplies a replacement layout works with the textarea empty.
