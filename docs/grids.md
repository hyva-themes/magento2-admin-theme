# Rendering admin grids

Hyvä Admin Theme Next renders Magento admin listing grids through its own `ListGrid` block, mirroring the pattern used for forms by `FormRenderer`. This page covers how listing UI components are auto-discovered through the theme, what `ListGrid` reads from them, and how to customise rendering when needed.

## Auto-discovery of admin listings

Hyvä Admin Theme Next ships a plugin that swaps `<uiComponent name="*_listing"/>` and `<uiComponent name="*_grid"/>` layout elements to `ListGrid` blocks during layout generation. Any admin page that renders a listing UI component — including listings shipped by third-party modules — gets Hyvä-themed rendering without authoring per-listing layout XML.

### How listing auto-discovery works

The plugin [`Plugin/Framework/View/Layout/Generator/AutoUiComponentPlugin.php`](../src/admin-theme-next-module/Plugin/Framework/View/Layout/Generator/AutoUiComponentPlugin.php) hooks `beforeProcess` on `Magento\Framework\View\Layout\Generator\Block::process()`. When the Hyvä admin theme is active, it walks the scheduled structure and rewrites every `TYPE_UI_COMPONENT` element whose name ends in `_listing` or `_grid`:

- The element's type becomes `TYPE_BLOCK`.
- The block class is set to `Hyva\AdminThemeNext\Block\Adminhtml\Grid\ListGrid`.
- The template is set to `Magento_Ui::listing/grid.phtml`.
- A `namespace` argument equal to the element name is injected.
- Any existing `attributes`, `arguments`, and `actions` on the element are preserved.

The same plugin handles `*_form` -> `FormRenderer` rewrites; the suffix-keyed mappings are configured in [`etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml). To add a new auto-discovered category, add a new mapping entry — no plugin code change required. Vendor uses both `_listing` (newer modules) and `_grid` (older modules) naming interchangeably, so both suffixes route to `ListGrid`.

### What auto-discovery delivers

For an admin listing with no theme-level layout XML, auto-discovery provides:

- Grid rendering through Hyvä's Tailwind-styled tables, filters, and toolbar.
- Automatic extraction of columns, filters, mass actions, and toolbar buttons from the UI component XML.
- Automatic inference of `primary_field` from the UI component's `arguments/data/config/primaryFieldName`.
- Same DataProvider as Magento's legacy grid — no data-side changes needed.

!!! example "Minimum viable admin listing"
    A module adds a new admin listing:

    ```xml title="app/code/Vendor/Module/view/adminhtml/layout/vendor_widget_index.xml"
    <?xml version="1.0"?>
    <page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
          xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
        <body>
            <referenceContainer name="content">
                <uiComponent name="vendor_widget_listing"/>
            </referenceContainer>
        </body>
    </page>
    ```

    When Hyvä Admin Theme Next is active, this page renders through `ListGrid` automatically. No theme-level layout XML is needed.

### Customising an auto-discovered listing

Auto-discovery keeps the block name identical to the uiComponent name (e.g. `cms_page_listing`). Any layout XML `<referenceBlock name="<namespace>">` for that name merges into the auto-discovered block. To override the block class, template, or arguments, use a `<referenceBlock>` — the same pattern used for forms.

### Opting out of auto-discovery

To fully disable Hyvä rendering for a specific listing and keep the legacy Magento grid, use `<referenceBlock name="<namespace>" remove="true"/>`. The element is removed from the scheduled structure before the plugin runs, so no swap happens. As with forms, this also removes the listing entirely — a replacement block must be re-added under a different name.

## ListGrid arguments

ListGrid accepts these layout XML arguments:

`namespace` (required)
: UI listing component name, for example `sales_order_grid`. ListGrid uses this to load the merged UI XML config and instantiate the component tree.

`container_class`
: Optional CSS class applied to the grid container. Defaults to standard admin grid styling.

Unlike `FormRenderer`, `ListGrid` does not require `primary_field`, `input_name_scope`, or `column_map`. Listing UI components declare their column configuration, filter configuration, and mass actions directly in the UI component XML — ListGrid consumes that configuration without customisation.

## Filter, sort, and pagination behaviour

ListGrid extracts the listing's column configuration and renders filter controls, sort headers, and pagination through server-side state. Unlike the legacy Knockout grid, which lived entirely in the browser, ListGrid submits filter and sort changes as query parameters that Magento's data provider evaluates server-side.

The listing's DataProvider handles filtering and sorting — the same DataProvider Magento's legacy grid uses. No changes are needed on the data side when migrating a grid.

## Mass actions

Mass actions (bulk delete, bulk change status, etc.) declared in the listing UI component XML are extracted by `ListGrid::getMassActions()` and rendered as a dropdown above the grid. Selecting rows and triggering a mass action submits a POST to the action's `url` configuration with the selected IDs, matching Magento's legacy behaviour.

## Toolbar buttons

Grids often declare toolbar buttons — `Add New Block`, `Add New Page`, `Import`, `Export` — via the listing UI component's `<settings><buttons>` section. `ListGrid::getToolbarButtons()` resolves every `ButtonProviderInterface` in the same way `FormRenderer` does. The shared toolbar partial at `Magento_Ui::grid/toolbar.phtml` renders them with Tailwind utility classes.

## Known limitations

!!! warning "AJAX listings"
    Listings that render primarily through the `/mui/index/render` AJAX endpoint (rare in practice — most listings are server-rendered via layout `<uiComponent>`) are not covered by `ListGrid`. This matters mostly for listings embedded inside forms as tab panels. The `tab_overrides` argument on `FormRenderer` accepts a `ListGrid` as a block_class to handle this case.

!!! warning "Column renderers with custom JavaScript"
    Some listings ship column renderers that rely on KnockoutJS bindings — inline edit controls, status toggle buttons, image previews. These renderers fall back to plain text output under Hyvä. For full parity, rewrite the renderer as an Alpine component and register it through the column configuration.

## Migrating an existing grid

With auto-discovery in place, migrating a Magento admin listing typically needs **no layout XML at all**. Verify the grid renders correctly, then only add layout XML if you need to customise rendering.

### Step 1: remove from fallback routes

Remove the listing's route from `fallbackRoutes` in [`etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml). The route name matches the controller's `<full_action_name>`, for example `customer_index_index` for the customer grid.

### Step 2: verify columns, filters, and mass actions

Load the listing in the admin and verify:

- All expected columns render.
- Filters work (text, select, date-range).
- Sort headers toggle ascending and descending.
- Mass actions submit with the selected IDs.
- Pagination navigates correctly.
- Toolbar buttons (Add New, Import, Export) are present and functional.

If a column falls back to plain text when it previously rendered a Knockout component (for example an inline status toggle), log the gap — a follow-up rewrite in Alpine is needed but does not block the grid migration itself.

### Step 3 (optional): customise via referenceBlock

If column placement, mass-action behaviour, or any other listing config needs adjustment, add a theme-level layout XML using the `<referenceBlock name="<namespace>">` override pattern shown earlier.

## Related topics

- **[Adding and customising admin forms](forms.md)** — the FormRenderer counterpart to ListGrid.
- **[Architecture of Hyvä Admin Theme Next](architecture.md)** — how ListGrid fits into the Magento UI component pipeline.
- **[Legacy admin compatibility](legacy-compatibility.md)** — fallback routes and how to coexist with unmigrated grids.
- **[Troubleshooting Hyvä Admin Theme Next](troubleshooting.md)** — common rendering issues.
