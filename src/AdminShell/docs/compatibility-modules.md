# Hyvä Admin compatibility modules

An admin compatibility module adds Hyvä Admin support to an existing Magento extension. Keep it independently installable and declare dependencies on the original extension and the Hyvä Admin components you use. This follows the same extension boundary as Hyvä storefront compatibility modules. [Hyvä compatibility module guidelines](https://docs.hyva.io/hyva-themes/compatibility-modules/development-guidelines.html)

Start with the module’s ordinary Magento layout, UI listing or form, data provider, and controller ACL. Hyvä discovers supported pages and reads controls contributed to those components by other modules. A standard listing or form uses its existing Magento layout. For PHP grids, discovery inspects the grid block and its wrapper, collection, columns and actions. A new Hyvä layout is useful when adding a feature such as an extra panel or order status tabs. [Translation coverage](../../AdminCompatibility/README.md)

The same adapter contracts are available to Magento, Hyvä Commerce and external modules. A discovered form with an unsupported field uses the original Magento form. A grid keeps an unsupported selectable column in its chooser and uses Magento’s original grid when the effective view shows that column.

## Adapt one control

In developer mode, filter the console for `[Hyvä Admin]` when a page falls back. The warning identifies the route, how Magento rendered it, and the reason. For example, `config-unsupported-frontend-model` names the `system.xml` field and PHP class to adapt.

- Register a [configuration field renderer](../../AdminCompatibility/Model/Config/Renderer/FieldRendererInterface.php) in the [renderer registry’s](../../AdminCompatibility/Model/Config/RendererRegistry.php) `frontendModels` DI argument, keyed by the original frontend model’s class. Continue to use the prepared value, settings, and original save.
- Register a [legacy grid column renderer](../../AdminCompatibility/Model/Grid/Column/LegacyRendererInterface.php) in [LegacyColumns](../../AdminCompatibility/Model/Grid/LegacyColumns.php) under a unique key in `renderers`. The renderer decides which prepared columns it supports. Other columns continue through the shared grid.
- Register [native form fields and validators](../../../docs/form-extensions.md) when a custom control participates in the original Save. Use a named optional slot for independent panels and actions.
- Add blocks, scripts, and templates in `view/adminhtml/layout/hyva_<handle>.xml`. That handle can also run on the compatibility shell. Attach native controls to named blocks that exist on the native layout. Child themes can override those controls through Magento inheritance.
- Ship Tailwind styles as a module fragment. Register the source and compiled stylesheet in `view/adminhtml/tailwind/hyva-admin.json` and use the shell’s tokens. [Admin asset registration](../view/adminhtml/tailwind/README.md)

## Extend a UI listing

Put the registration in the extension’s `etc/adminhtml/di.xml`. For example, a module can render its prepared cell using its own PHTML on every listing that uses its Magento body template.

```xml
<type name="Hyva\AdminCompatibility\Model\Grid\CellTemplates">
    <arguments>
        <argument name="templates" xsi:type="array">
            <item name="Vendor_Items/grid/cells/reference" xsi:type="string">Vendor_ItemsHyva::grid/reference.phtml</item>
        </argument>
    </arguments>
</type>
```

The template receives `column`, `row` and `cell_id` on the block. Read the value from the prepared row and escape the output in the template. To append a control to a standard text cell, use the `decorations` argument. An installed ScopeHint module uses this hook to display the scope information already present in its product rows.

For a custom filter, register a `ListingFilterAdapterInterface` under `ListingExtensions.filters` with its `field`, an array of listing namespaces named `listings`, and the `adapter` object. The media gallery asset filter uses this registration for Products, CMS and category usage.

For a custom row or mass action, register an object in `rowActions` or `bulkActions` on `ListingExtensions`. Its [action adapter](../../AdminCompatibility/Model/Grid/ListingActionAdapterInterface.php) matches the listing namespace, action name and prepared configuration. Return a standard Magento action definition, keeping the signed original URL, confirmation, method and any ACL. A row adapter receives the complete prepared row. A bulk adapter receives an empty row and keeps the original action type. Returning `null` requests the original grid. The Page Builder template delete action is a [working adapter](../../AdminCompatibility/Model/Grid/PageBuilderTemplateRowActions.php).

Magento’s navigation buttons, split-button options and toolbar links appear alongside the listing. A link can open a signed admin destination or a public page such as vendor documentation. Standard row actions, mass actions and inline editors are discovered from their prepared configuration. For a button requiring a different destination, override only that button under `DiscoveredListingControls.listings.<namespace>.buttons` in admin DI. The Hyvä Commerce Form Builder companion overrides its Add button and the prefix used for batch validation messages.

A stock data provider can scope a listing using Magento’s `filter_url_params`. Discovery keeps supported route and query values through filtering, paging, and grid refreshes. A bulk action or export must carry the same scope to its original controller.

## Own a route

A custom workflow can register its Magento full action name, ACL and layout handle together in `etc/adminhtml/di.xml`.

```xml
<type name="Hyva\AdminFoundation\Model\Routing\RouteRegistry">
    <arguments>
        <argument name="routes" xsi:type="array">
            <item name="vendor_feature_record_index" xsi:type="array">
                <item name="resource" xsi:type="string">Vendor_Feature::records</item>
                <item name="layout" xsi:type="string">vendor_feature_native_records</item>
            </item>
        </argument>
    </arguments>
</type>
```

For a conditional route, use a `capability` item whose string value names a DI service or virtual type implementing [RouteCapabilityInterface](../../AdminFoundation/Model/Routing/RouteCapabilityInterface.php) or [ThemeRouteCapabilityInterface](../../AdminFoundation/Model/Routing/ThemeRouteCapabilityInterface.php). Magento resolves the service when handling that route. Check the original ACL and inspect the prepared page. Return `false` when Magento should render it.

Test as both a full administrator and a role without the original action’s permission.
