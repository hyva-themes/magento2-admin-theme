# How Hyvä Admin renders a request

Magento owns the admin session, router, controllers and data. Hyvä Admin changes how an eligible page presents the results. The package also has its own backend actions for features such as Quick Search. Each action must enforce its own request method, permissions and entity scope.

## From a menu click to a page

Every admin page is decided in this order: a page a module registered for the route, then a native page built by the translation layer from Magento's own configuration, then the original Magento page.

```text
Admin page request
  |
  v
Hyvä Admin enabled and the admin signed in? -- no --> Original admin theme (nothing reported)
  | yes
  v
Original Magento page requested? -- yes --> Original admin theme (mode original-page)
  | no
  v
Does a theme request filter decline the page? -- yes --> Fallback
  | no
  v
Registered route?
  +-- yes --> Does the route accept the request?
  |             +-- yes --> Native page
  |             `-- no  --> Fallback
  |
  `-- no  --> Can the translation layer discover and render this grid or form?
                +-- yes --> Native page
                `-- no  --> Is the full action name listed in Native Handles?
                              +-- yes, a GET document without UI components --> Native page with its PHTML
                              `-- otherwise --> Fallback

Fallback
  |
  v
Full document with a supported layout? -- yes --> Original content inside the Hyvä shell (mode compatibility-shell)
  | no
  v
Whole page on the original admin theme (mode legacy-theme)
```

1. Magento matches the original route and loads the admin design before it validates the request's secret key or form key and checks the controller's ACL. While the design loads, Foundation checks the enable flag, the signed-in session, the **Original Magento page** choice (`hyva_admin_legacy=1`) and the selected theme. Modules can register a theme request filter (`ThemeRequestFilterInterface`) that keeps given pages on the original theme; the Hyvä Commerce CMS adapter does this for the Hyvä CMS editor and its widget picker. For a registered route, Foundation checks its ACL resource or calls its capability service. If the controller then denies access, Magento's access denied page gets none of the route's handles or page hooks. A capability can inspect the request, current theme and prepared data before choosing a renderer. Most native pages use GET. A small set of capabilities also accepts specific POST page results.
2. For eligible, unregistered GET page requests, Compatibility examines the merged layout for a listing, a form or a supported legacy PHP grid or form. A route with a hand-written `hyva_<full_action_name>` replacement layout gets that layout. A module can also discover replacement pages itself through `Hyva\AdminCompatibility\Model\Routing\ReplacementPageInterface`; the bundled upstream grid module does this for pages of [upstream Hyvä Admin grids](../src/AdminHyvaGrid/README.md#native-pages-without-a-replacement-layout). It checks the controller, layout structure, component configuration and active controls. It binds the prepared result to this page instance if discovery succeeds. The original UI component and native renderer must not both initialize the same form or grid.
3. For a native result, Magento applies the selected admin child theme and its ancestors. Foundation's reset collector rewrites selected stock layout files and caches fingerprinted XML under `var/hyva-admin/layout`. The native layout supplies the shell and content. Hyvä-prefixed handles let modules extend the result after ordinary handles.
4. On a fallback, full documents with the `default` and action handles and a supported page layout get the compatibility shell: Shell adds `hyva_admin_compatibility_shell` to the original layout, so RequireJS, Knockout and extension scripts run with the original content inside the Hyvä navigation. Popups, partial requests and unsupported document layouts stay entirely on the original admin theme.

Native pages can also embed part of the original admin in a frame (mode `embedded`). A Configuration section the translator cannot render loads Magento's original form for that section inside the native Configuration page: the frame grows to its content, keeps Magento's dialogs in view, stacks labels in narrow widths and follows dark mode, and its save and error messages appear in the shell. The Product editor embeds stock sub-editors the same way.

The route registry pairs full action names with layout handles and ACLs or capability services. Adding an entry selects presentation. The original controller and every independent data endpoint remain responsible for authorizing the operation. [Theme selection](../src/AdminFoundation/Plugin/SelectTheme.php) · [UI discovery](../src/AdminCompatibility/Plugin/DiscoverUiPage.php) · [Compatibility shell](../src/AdminShell/Observer/AddCompatibilityShell.php)

## What the translation layers consume

| Layer | Magento input | Native result and fallback decision |
| --- | --- | --- |
| UI listing | Merged listing XML, prepared data provider, effective bookmark, columns, filters and actions | A native table reads the provider's prepared rows. Filters, paging and signed operations retain their namespace and scope. A custom selectable column may remain in the chooser until it is made visible, at which point the effective view can require the original renderer. [Grid translation](grid-extensions.md) |
| Legacy PHP grid | Grid block and wrapper, prepared columns, collection, renderers, filters and action URLs | The adapter evaluates the grid's actual contracts. Register a column adapter for a supported custom renderer. Custom block behavior can require the original grid. [Legacy grid discovery](../src/AdminCompatibility/Model/Grid/DiscoveredLegacyGrid.php) |
| UI form | Merged form metadata, provider values, field names, validation, switchers and toolbar actions | A discovered form renders recognized controls and posts its prepared names to the signed save URL. A required custom field or rule without an adapter can send the complete form back to Magento. [Form extensions](form-extensions.md) |
| Configuration | Merged `system.xml` and the prepared backend form for this section and scope | Section renderers preserve options, dependencies, inheritance, backend models and the original `groups[...]` payload. A section with an unsupported field renderer, validator, clone model or group behavior loads Magento's original form for that section in a frame inside the native page. [Configuration extensions](form-extensions.md#extend-configuration) |
| Dedicated workflows | Route-specific blocks, providers, modifiers and business logic | Product and Category edit, Sales operations, and other multi-step pages use dedicated capabilities and adapters. They can translate individual controls or open a stock sub-editor. Draft recovery and retry handling are specific to the workflows that implement them. [Product section translator](../src/AdminCompatibility/Model/Product/SectionTranslatorInterface.php) |

For example, a module can add a `reference` field to a product through normal UI component XML. Magento merges it, runs the product modifiers and supplies its value and form scope. A standard input can render directly. A custom component can register a field renderer that preserves the prepared `product[reference]` name. Magento's product save still validates and persists the value. For localized labels, use Magento phrases in PHP/PHTML and a dictionary for each admin locale. Module dictionaries also work on pages that select the child theme during UI discovery. [Translate a label](child-theme.md#translate-a-label)

## Choose an extension point

| Change | Put it here |
| --- | --- |
| Branding, a template replacement, or layout specific to one design | [Admin child theme](child-theme.md) |
| A field or grid column that should also exist in Magento's original admin | The owning module's UI component XML, modifier, or data provider |
| Native rendering of an existing extension's control | A [compatibility module](compatibility-playbook.md#ship-it-as-a-compatibility-module) with an admin-area DI adapter |
| Extra content around a discovered form | A named slot on the native form's component-specific layout handle. [Native form slots](form-extensions.md#add-a-panel-to-a-discovered-form) |
| A new workflow using an existing controller, ACL and a dedicated layout | A [route capability](#own-a-route) |
| A new search provider or command | The [Admin Improvements provider and action contracts](../src/AdminImprovements/README.md) |
| A page that lays out side by side and should use the whole workspace instead of the 77rem reading column | `<update handle="hyva_admin_full_width"/>` in the page's layout. It adds the `ha-page-full` body class, which works on native and compatibility-shell pages alike. Orders, sales documents and the dashboard use it; grids already fill the width. |
| Styles used by a reusable extension | A `view/adminhtml/tailwind/hyva-admin.json` manifest in the module, so the stylesheet build scans its templates and other class sources. [Admin styles](../src/AdminShell/view/adminhtml/tailwind/README.md) |

## Diagnose a page that falls back

In developer mode, every page that is not fully native carries a report. Filter the browser console for `[Hyvä Admin]`, or read the JSON in the `data-hyva-admin-fallback` attribute of the `fallback-diagnostics.js` script tag at the end of the page. In production mode nothing is reported.

```json
{"route":"liveview_widget_index","mode":"legacy-theme","reasons":[{"code":"theme-request-filter-declined","filter":"Hyva\\AdminCmsCompatibility\\Model\\OriginalCmsRoutes"}]}
```

| `mode` | Meaning |
| --- | --- |
| `compatibility-shell` | The original page content renders inside the Hyvä shell. |
| `embedded` | A native page shows part of the original admin in a frame, such as an unsupported Configuration section. |
| `legacy-theme` | The whole page renders on the original admin theme. |
| `original-page` | The admin chose **Original Magento page**. Logged as information, not a warning. |

Each reason has a `code` and, where it applies, the field, control, component, block or class that stopped translation. A page with no specific reason reports `no-native-renderer`. The [compatibility playbook](compatibility-playbook.md#fallback-reasons) lists the codes and the usual fix.

Check the report in the context of the selected store, bookmark and role, and compare the original page at the same scope. If the reason identifies a missing field, filter or renderer, adapt that part and retry the same selection. For a new page, verify the saved result through the original controller, including rejection, scope inheritance and access by a restricted role. [Fallback diagnostics](../src/AdminFoundation/Model/Routing/FallbackDiagnostics.php) · [Supported workflows](supported-workflows.md)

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

For a conditional route, use a `capability` item whose string value names a DI service or virtual type implementing [RouteCapabilityInterface](../src/AdminFoundation/Model/Routing/RouteCapabilityInterface.php) or [ThemeRouteCapabilityInterface](../src/AdminFoundation/Model/Routing/ThemeRouteCapabilityInterface.php). Magento resolves the service when handling that route. `prepare()` runs before Magento's request validation and ACL: it must check the same resource as the controller and must not change state. Inspect the prepared page and return `false` when Magento should render it.

A capability that also implements [PageHooksInterface](../src/AdminFoundation/Model/Routing/PageHooksInterface.php) can adjust Magento's page lifecycle for its own actions without plugin declarations: its `beforeCreate`, `afterCreate`, `beforeLoadLayout`, `afterLoadLayout`, `beforeRenderLayout`, `aroundRenderLayout` and `aroundRenderResult` methods run, with Magento's plugin signatures, on `PageFactory`, `ResultFactory`, `App\View` and `Result\Page` when the request's action is registered to it. It is built only for those requests.

Test as both a full administrator and a role without the original action’s permission.
