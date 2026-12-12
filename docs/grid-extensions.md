# Extend a Magento admin grid

A grid needs no registration when it follows Magento's conventions. This page says what discovery reads and names the registries for the cases it cannot read alone. Register each in your module's `etc/adminhtml/di.xml`. The grid presentation options (primary column, status tones, row menu and so on) are in [Grid presentation options](ui-components.md#grid-presentation-options). What each stock grid covers is in [What the translation layer covers](admin-compatibility.md#grids).

## What discovery reads

Magento’s merged listing XML or prepared PHP column set supplies added columns automatically. Standard UI listing filters can be declared on a column or in the toolbar, including numeric and date ranges.

Pages whose XML places a standard UI listing in `content` can use the shared grid automatically. Initial reads and grid refreshes use the original page controller’s ACL and check any ACL the data provider declares. For scoped listings, the stock data provider’s wildcard URL filters must match the filters Magento actually applied. CSV and XML export through Magento’s shared endpoint require an explicit provider ACL for discovered listings. Hyvä Admin translates prepared button providers and Magento widget toolbar buttons, including split-button choices with signed navigation URLs. Standard bulk actions submit the current selection to the original signed POST and display confirmation when declared.

Older Magento toolbar declarations, presentation-only HTML cells, and passive blocks beside the listing also translate. A legacy date filter whose class converts the submitted date itself receives the stock input, and Magento's own filter converts it; the grid keeps the original page when that conversion reads a different day. A grid page whose action forwards, unchanged, to another action of the same controller with the same ACL resource is discovered on the target action. A filters component that only hides the filter of a field the page address fixes can be declared in `filterComponents` on `DiscoveredListingControls` (Adobe Commerce Webhooks Logs is). Extension listings that follow these conventions can use automatic discovery. Unsupported interactive controls retain the original Magento experience. Modules can extend the shared grid through its named blocks in `hyva_<handle>.xml` or register an adapter for a custom workflow.

Use the standard Magento UI listing or PHP grid block in the module’s existing admin layout. Discovery reads the merged page, the current administrator’s view, and the original grid controls. It attaches the shared grid layout and the assets needed for the prepared controls. To add a feature such as summary tiles, extend the native grid using a layout handle. Cell templates receive the prepared `column` and `row` data. [Module author guide](../src/AdminShell/docs/compatibility-modules.md)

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

UI bulk actions can declare `filteredSelection` when the original controller resolves Magento’s UI provider filters and exclusions. The shared controls carry the listing namespace and active filters with the signed POST.

## Report grids

Reports → Wish Lists uses the shared report grid with Magento's store switcher, which filters the report by `store_ids` as the original does. Other report grids with a stock grid container can be declared on `Hyva\AdminCompatibility\Model\Report\GridPage` `routes` in `etc/adminhtml/di.xml`: the ACL `resource`, the page `path`, the container class, and optionally the container's layout `block`, the store switcher block (`scope`) and its `store_var`. Register the same action on the route registry with the `GridPage` capability and a layout that updates `hyva_admin_product_report_grid` and removes the stock blocks. A report whose index action forwards to the report action chooses its theme again when the report creates its page.

## Sales reports

Report pages are declared on `Hyva\AdminCompatibility\Model\Report\SalesReportRoutes` in `etc/adminhtml/di.xml`, keyed by full action name: the ACL `resource`, the grid `container` class and either the filter `form` class or, for a period report built on `Magento\Reports\Block\Adminhtml\Grid`, the `export` part of its action names (`Customer` for `exportCustomerCsv`, an empty string for `exportCsv`). Register the same action on the route registry with the `SalesPage` capability and the `hyva_admin_period_report` (or `hyva_admin_sales_report`) layout. A report controller outside `Magento_Reports` also needs the `SalesReportFilters` plugin, which turns the native date range into Magento's filter. Adobe Commerce's Invitations reports (General, Customers, Conversion Rate) are declared this way. A module's subclass of a stock text, number, date or currency cell renderer displays as text while its cells contain no markup.
