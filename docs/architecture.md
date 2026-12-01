# How Hyvä Admin renders a request

Magento owns the admin session, router, controllers and data. Hyvä Admin changes how an eligible page presents the results. The package also has its own backend actions for features such as Quick Search and Media Gallery Trash. Each action must enforce its own request method, permissions and entity scope.

## From a menu click to a page

```mermaid
flowchart TD
    accTitle: Renderer selection for an authenticated Magento admin page
    accDescr: An explicit original-page request goes straight to Magento. Otherwise an eligible theme can render a registered route or a discovered form or grid. When native rendering is unavailable, eligible full documents keep their Magento controls inside the compatibility shell.
    request["Admin page request"] --> originalChoice{"Original page requested?"}
    originalChoice -->|Yes| original["Original Magento page"]
    originalChoice -->|No| theme{"Hyvä theme available and enabled?"}
    theme -->|No| original
    theme -->|Yes| route{"Registered route?"}
    route -->|Yes| registered{"Route accepts this request?"}
    route -->|No| discovery{"Supported grid or form discovered?"}
    registered -->|Yes| native["Native Hyvä Admin page"]
    discovery -->|Yes| native
    registered -->|No| document{"Eligible for the compatibility shell?"}
    discovery -->|No| document
    document -->|Yes| shell["Magento controls in the Hyvä shell"]
    document -->|No| original
```

1. Magento dispatches the original route. Foundation checks the area, enable flag, authenticated session, explicit original-page choice and selected theme. For a registered route it checks its resource or calls its capability service. A capability can inspect the request, current theme and prepared data before choosing a renderer. Most native pages use GET. A small set of capabilities also accepts specific POST page results.
2. For eligible, unregistered GET page requests, Compatibility examines the merged layout for a listing, a form or a supported legacy PHP grid. It checks the controller, layout structure, component configuration and active controls. It binds the prepared result to this page instance if discovery succeeds. The original UI component and native renderer must not both initialize the same form or grid.
3. For a native result, Magento applies the selected admin child theme and its ancestors. Foundation's reset collector rewrites selected stock layout files and caches fingerprinted XML under `var/hyva-admin/layout`. The native layout supplies the shell and content. Hyvä-prefixed handles let modules extend the result after ordinary handles.
4. On eligible full documents that keep Magento's controls, Shell adds `hyva_admin_compatibility_shell` to the legacy layout. RequireJS, Knockout and extension scripts can run with the original content there. Some native workflows explicitly embed a stock editor in a frame. Popups, partial requests, unsupported document layouts and an explicit **Original Magento page** can use the original renderer directly.

The route registry pairs full action names with layout handles and ACLs or capability services. Adding an entry selects presentation. The original controller and every independent data endpoint remain responsible for authorizing the operation. [Theme selection](../src/AdminFoundation/Plugin/SelectTheme.php) · [UI discovery](../src/AdminCompatibility/Plugin/DiscoverUiPage.php) · [Compatibility shell](../src/AdminShell/Observer/AddCompatibilityShell.php)

## What the translation layers consume

| Layer | Magento input | Native result and fallback decision |
| --- | --- | --- |
| UI listing | Merged listing XML, prepared data provider, effective bookmark, columns, filters and actions | A native table reads the provider's prepared rows. Filters, paging and signed operations retain their namespace and scope. A custom selectable column may remain in the chooser until it is made visible, at which point the effective view can require the original renderer. [Grid translation](../src/AdminCompatibility/README.md#grids) |
| Legacy PHP grid | Grid block and wrapper, prepared columns, collection, renderers, filters and action URLs | The adapter evaluates the grid's actual contracts. Register a column adapter for a supported custom renderer. Custom block behavior can require the original grid. [Legacy grid discovery](../src/AdminCompatibility/Model/Grid/DiscoveredLegacyGrid.php) |
| UI form | Merged form metadata, provider values, field names, validation, switchers and toolbar actions | A discovered form renders recognized controls and posts its prepared names to the signed save URL. A required custom field or rule without an adapter can send the complete form back to Magento. [Form extensions](form-extensions.md) |
| Configuration | Merged `system.xml` and the prepared backend form for this section and scope | Section renderers preserve options, dependencies, inheritance, backend models and the original `groups[...]` payload. Unsupported field renderers or group behavior can require the original scoped editor. [Configuration extensions](../src/AdminCompatibility/README.md#extending-configuration) |
| Dedicated workflows | Route-specific blocks, providers, modifiers and business logic | Product and Category edit, Sales operations, and other multi-step pages use dedicated capabilities and adapters. They can translate individual controls or open a stock sub-editor. Draft recovery and retry handling are specific to the workflows that implement them. [Product section translator](../src/AdminCompatibility/Model/Product/SectionTranslatorInterface.php) |

For example, a module can add a `reference` field to a product through normal UI component XML. Magento merges it, runs the product modifiers and supplies its value and form scope. A standard input can render directly. A custom component can register a field renderer that preserves the prepared `product[reference]` name. Magento's product save still validates and persists the value. For localized labels, use Magento phrases in PHP/PHTML and a dictionary for each admin locale. Module dictionaries also work on pages that select the child theme during UI discovery. [Translate a label](child-theme.md#translate-a-label)

## Choose an extension point

| Change | Put it here |
| --- | --- |
| Branding, a template replacement, or layout specific to one design | [Admin child theme](child-theme.md) |
| A field or grid column that should also exist in Magento's original admin | The owning module's UI component XML, modifier, or data provider |
| Native rendering of an existing extension's control | A [compatibility module](../src/AdminShell/docs/compatibility-modules.md) with an admin-area DI adapter |
| Extra content around a discovered form | A named slot on the native form's component-specific layout handle. [Native form slots](form-extensions.md#add-a-panel-to-a-discovered-form) |
| A new workflow using an existing controller, ACL and a dedicated layout | A [route capability](../src/AdminShell/docs/compatibility-modules.md#own-a-route) |
| A new search provider or command | The [Admin Improvements provider and action contracts](../src/AdminImprovements/README.md) |
| Styles used by a reusable extension | A compiled fragment and [module style manifest](../src/AdminShell/view/adminhtml/tailwind/README.md) |

## Diagnose a page that falls back

In developer mode, open the browser console and filter for `[Hyvä Admin]`. Check the rendering mode, full action name and reported reason in the context of the selected store, bookmark and role. Compare the original page at the same scope. If the reason identifies a missing field, filter or renderer, adapt that part and retry the same selection. For a new page, verify the saved result through the original controller, including rejection, scope inheritance and access by a restricted role. [Fallback diagnostics](../src/AdminFoundation/Model/Routing/FallbackDiagnostics.php) · [Supported workflows](supported-workflows.md)
