# Adding and customising admin forms

Hyvä Admin Theme Next renders every Magento admin form through its own `FormRenderer` block instead of the legacy `Magento\Ui\Component\Wrapper\UiComponent` block. This wiring happens automatically for any `<uiComponent name="*_form"/>` declaration in the admin layout — no theme-level layout XML required. This page covers the automatic path, the override path, and the housekeeping steps needed when migrating an existing form from the legacy theme.

## Auto-discovery of admin forms

Hyvä Admin Theme Next ships a plugin that swaps `<uiComponent name="*_form"/>` layout elements to `FormRenderer` blocks during layout generation. Any admin page that renders a form UI component — including forms shipped by third-party modules — gets Hyvä-themed rendering without authoring per-form layout XML.

The same plugin also handles `<uiComponent name="*_listing"/>` and `<uiComponent name="*_grid"/>` rewrites to `ListGrid` (see [grids.md](grids.md)) — the suffix-keyed mapping is configured in [`etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml) so adding a new auto-discovered category is a one-line XML change.

### How form auto-discovery works

The plugin [`Plugin/Framework/View/Layout/Generator/AutoUiComponentPlugin.php`](../src/admin-theme-next-module/Plugin/Framework/View/Layout/Generator/AutoUiComponentPlugin.php) hooks `beforeProcess` on `Magento\Framework\View\Layout\Generator\Block::process()`. When the Hyvä admin theme is active, it walks the scheduled structure and rewrites every `TYPE_UI_COMPONENT` element whose name matches a configured suffix:

- The element's type becomes `TYPE_BLOCK`.
- The block class is set per the matched mapping (`FormRenderer` for `_form`, `ListGrid` for `_listing` / `_grid`).
- The template is set per the matched mapping (`Magento_Ui::form/edit.phtml` or `Magento_Ui::listing/grid.phtml`).
- A `namespace` argument equal to the element name is injected.
- Any existing `attributes`, `arguments`, and `actions` on the element are preserved.

The plugin is gated on `CurrentTheme::isHyvaAdminTheme()` — it is a no-op when the Magento/backend theme is active, so legacy admin rendering is not affected.

!!! info "Why Generator\Block, not Generator\UiComponent"
    The layout generator pool processes generators in order: head → body → block → container → uiComponent. Plugging on the Block generator means the rewritten element is picked up in the same pass. No orphan uiComponent-typed element survives into the UiComponent generator's loop.

### What auto-discovery delivers

For an admin form with no theme-level layout XML, auto-discovery provides:

- Form rendering through Hyvä's Tailwind-styled fieldsets, fields, and toolbar.
- Automatic extraction of fieldsets, fields, buttons, and save URL from the UI component XML.
- Automatic inference of `primary_field` from the UI component's `arguments/data/config/primaryFieldName`.
- Automatic inference of `input_name_scope` from the DataProvider payload shape. When `getFormData()` returns a single top-level key whose value is an associative array, that key is used as the POST scope.

!!! example "Minimum viable admin form"
    A module adds a new admin form:

    ```xml title="app/code/Vendor/Module/view/adminhtml/layout/vendor_widget_edit.xml"
    <?xml version="1.0"?>
    <page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
          xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
        <body>
            <referenceContainer name="content">
                <uiComponent name="vendor_widget_form"/>
            </referenceContainer>
        </body>
    </page>
    ```

    When Hyvä Admin Theme Next is active, this page renders through `FormRenderer` automatically. No theme-level layout XML is needed.

### Auto-discovery coverage limits

Auto-discovery handles form rendering but does not cover every scenario. Known gaps:

- **Third-party custom JavaScript** — Forms that wire behaviour through `mage-init` or `data-bind` lose that behaviour when rendered through Hyvä. The reset theme removes RequireJS, so those directives never execute. The form renders; custom widgets inside it do not activate. The catalog-rule conditions tree is the canonical example — Hyvä ships its own Alpine widget at `Hyva\AdminThemeNext\Block\Adminhtml\Rule\Conditions` to replace the legacy Prototype `varienRulesForm`. Equivalent rewrites are needed for any other interactive widget a host project depends on.
- **htmlContent tab wrappers — auto-derived end-to-end.** UI components like `customer_form`, `catalog_rule_form`, and `sales_rule_form` include `<htmlContent>` children that wrap legacy Magento PHP blocks. Both top-level and nested htmlContent stubs are auto-derived: the resolver descends into every `fieldset`/`container` node and surfaces each `<htmlContent>` with `placement` metadata (`'top-level'` or `'in:<parentFieldsetName>'`). Top-level stubs render as standalone tabs/sections; nested stubs fold into the parent fieldset's children list as a `tab_provider` entry. `TabOverrideRenderer` synthesises a `{ type: 'block', block_class, children }` override from the stub's wrapped block FQCN — including the declared `<block><block/></block>` child graph (`child_blocks`) — and renders it through the same path as a hand-authored `tab_overrides` entry. See [ADR-0002 — Auto-discovery of tab providers](adr/0002-auto-tab-provider-discovery.md).
- **Non-`_form` UI component names** — Auto-discovery matches the `_form` name suffix. A UI component named something else (for example `vendor_settings`) is not picked up.

For these cases, write a layout XML override following the pattern below. Explicit `tab_overrides` entries always win over auto-derivation.

## Customising an auto-discovered form with layout XML

Auto-discovery keeps the block name identical to the uiComponent name (for example `customer_form`). Any layout XML `<referenceBlock name="<namespace>">` for that name merges into the auto-discovered block. This is the supported mechanism for customising column placement, tab mappings, and other form-specific metadata.

### Reference block override pattern

Use `<referenceBlock>` to add arguments to the auto-discovered FormRenderer. Do NOT use `<block class="...FormRenderer">` inline — that creates a duplicate block alongside the auto-discovered one.

!!! example "Adding column_map and tab_overrides"
    ```xml title="src/theme-admin-next/Magento_Customer/layout/customer_index_edit.xml"
    <?xml version="1.0"?>
    <page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
          xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
        <body>
            <referenceBlock name="customer_form">
                <arguments>
                    <argument name="column_map" xsi:type="array">
                        <item name="customer" xsi:type="string">main</item>
                    </argument>
                    <argument name="tab_overrides" xsi:type="array">
                        <item name="customer_edit_tab_view_content" xsi:type="array">
                            <item name="type" xsi:type="string">block</item>
                            <item name="block_class" xsi:type="string">Magento\Customer\Block\Adminhtml\Edit\Tab\View</item>
                            <item name="template" xsi:type="string">Magento_Customer::tab/view.phtml</item>
                        </item>
                    </argument>
                </arguments>
            </referenceBlock>
        </body>
    </page>
    ```

### Supported FormRenderer arguments

FormRenderer reads the following arguments from layout XML. All are optional — auto-discovery covers the minimal case.

`namespace`
: UI component name. Auto-discovery sets this to the `<uiComponent>` element name. Override only if the block needs to render a different UI component than the one declared in layout.

`primary_field`
: The field name identifying the entity ID (`block_id`, `page_id`, `entity_id`). Auto-discovery falls back to the UI component's `arguments/data/config/primaryFieldName` and ultimately to `'id'`.

`input_name_scope`
: The POST-body wrapper key. For `customer_form` the correct scope is `'customer'` so fields submit as `customer[firstname]`. Auto-discovery infers this from the DataProvider payload shape. Override when the heuristic misses.

`column_map`
: Maps fieldset names to `main` or `side` column placement. Fieldsets not in the map default to `main`.

`tab_overrides`
: Unified handler config keyed by `<htmlContent>` (or unsupported fieldset) tab name. Each entry accepts a `type` field that selects between two handler shapes — `block` (default) and `listing` — plus shape-specific keys. See [Unified `tab_overrides` mechanism](#unified-tab_overrides-mechanism) below. Top-level htmlContent stubs auto-derive a `{ type: 'block', block_class }` entry when no explicit override is set; explicit entries always win.

`auto_tab_discovery_excludes`
: List of htmlContent stub names to opt out of the auto-derived `{ type: 'block', block_class }` synthesis (e.g. when a wrapped block instantiates expensively or misbehaves and the host project would rather render an empty stub). Empty by default. See [ADR-0002](adr/0002-auto-tab-provider-discovery.md).

`content_blocks`
: Injects legacy Magento blocks as form sections alongside fieldsets. Each entry accepts `block_class`, `label`, `sort_order`, `template`, and `column`. Used for conditions editors, coupon code generators, and similar non-field content.

### Opting out of auto-discovery

To fully disable Hyvä rendering for a specific form and keep the legacy Magento UI, use `<referenceBlock name="<namespace>" remove="true"/>`. The element is removed from the scheduled structure before the plugin runs, so no swap happens. Note that this also removes the form entirely from the page — the developer must re-add a replacement block or uiComponent under a different name.

!!! failure "Common mistake: redundant remove=\"true\""
    Do NOT write `<referenceBlock name="<namespace>" remove="true"/>` followed by `<block class="Hyva\...FormRenderer">` expecting both to apply. The `remove="true"` kills the auto-discovered block; the manual `<block>` creates a second block with a different name. The `<referenceBlock name="<namespace>">` (without `remove`) is the correct pattern for customising the auto-discovered block.

## Migrating an existing admin form to Hyvä

Migrating a form from the legacy theme to Hyvä Admin Theme Next typically requires two housekeeping changes and optional customisation.

### Housekeeping step 1: remove from fallback routes

The `ThemeAdminhtmlSwitcherPlugin` forces the `Magento/backend` theme for routes listed in `fallbackRoutes`. When a form is ready for Hyvä rendering, remove the corresponding route(s) from the fallback list at [`etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml):

```xml title="src/admin-theme-next-module/etc/adminhtml/di.xml"
<type name="Hyva\AdminThemeNext\Plugin\ThemeAdminhtmlSwitcherPlugin">
    <arguments>
        <argument name="fallbackRoutes" xsi:type="array">
            <item name="catalog_product_edit" xsi:type="string">catalog_product_edit</item>
            <!-- Remove the route for the form being migrated -->
        </argument>
    </arguments>
</type>
```

The route name matches the controller's `<full_action_name>` (for example `customer_index_new` for `Magento\Customer\Controller\Adminhtml\Index\NewAction`). Both the `edit` and the `new` action names typically need removal, even when `NewAction::execute()` forwards to `edit` — the switcher checks the original action name before the forward happens.

### Housekeeping step 2: forwarded new actions

When a controller's `NewAction::execute()` forwards to `edit` via `_forward('edit')`, Magento does not chase the forward when resolving layout handles. Without intervention, the `new` URL loads only the `customer_index_new` handle, not `customer_index_edit`. Add a small layout file that imports the edit handle:

```xml title="src/theme-admin-next/Magento_Customer/layout/customer_index_new.xml"
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <update handle="customer_index_edit"/>
</page>
```

This ensures the `new` page loads the same FormRenderer wiring as the `edit` page.

### Optional: layout XML customisation

After auto-discovery picks up the form, verify the rendered page. If column placement, tab rendering, or submit semantics need adjustment, add a theme-level layout XML using the reference block override pattern shown earlier. Most first-party migrations need at most a `column_map` and (for tabbed forms with htmlContent children) `tab_overrides`.

## Tabbed forms and htmlContent wrappers

UI components that declare `<settings><layout><type>tabs</type></layout></settings>` — for example `customer_form` — render with a side-column tab navigation. Each top-level fieldset and htmlContent child becomes a tab.

### Tab rendering behaviour

FormRenderer classifies tabs into three types:

- **fieldset** — a fieldset with direct `<field>` children. Renders inline as a standard form section.
- **listing_stub** — a top-level fieldset or htmlContent wrapper with no fields and no resolvable `block_class`. Renders a placeholder card labelled "Unsupported" in the sidebar. With auto-derivation (ADR-0002 Phase 1) this only occurs when the htmlContent has no wrapped block class to synthesise from, or when the stub name is listed in `auto_tab_discovery_excludes`.
- **tab_override** — a tab with a `tab_overrides` entry mapping it to a legacy block, OR an htmlContent stub that auto-derived one. Renders the wrapped block's output.

Section ordering uses the UI-component XML's `sortOrder` as the primary key, with declared XML position as a tie-break. Forms that omit `sortOrder` (e.g. customer_form) keep their declared XML order; forms that set it (e.g. catalog_rule_form, where Conditions has sortOrder=20 between Rule Information=10 and Actions=30) interleave correctly.

### Unified `tab_overrides` mechanism

`tab_overrides` is the single config surface for replacing "Unsupported" tab stubs with real Hyvä-rendered output. It accepts entries keyed by tab name (the `name` attribute on the `<htmlContent>` or unsupported `<fieldset>` child in the merged UI-component XML) and dispatches each entry on its `type` field. `FormRenderer::renderTabOverride()` is the dispatcher; it routes `type: "block"` entries through the block path and `type: "listing"` entries through `renderTabOverrideListing()`.

The customer-edit tabs (Customer View, Orders, Newsletter, Shopping cart, Billing Agreements, Product Reviews) all flow through this one mechanism — there are no per-tab layout files, no per-tab block classes, and no DI map. Each tab is a single `<item>` inside the `tab_overrides` array on the parent form's `customer_index_edit.xml`. See the migration recipe in [`migrating-unsupported-tabs.md`](migrating-unsupported-tabs.md).

#### Handler shape: `type: "block"` (default)

Instantiate a vendor (or theme) block, optionally swap to a Tailwind template, optionally pass data, optionally attach child blocks.

```xml
<item name="reviews_content" xsi:type="array">
    <item name="type" xsi:type="string">block</item>
    <item name="block_class" xsi:type="string">Magento\Review\Block\Adminhtml\Edit\Tab\Reviews</item>
    <item name="template" xsi:type="string">Magento_Review::admin/edit/tab/reviews.phtml</item>
    <item name="data" xsi:type="array">
        <item name="customer_id" xsi:type="string">{id}</item>
    </item>
</item>
```

Block-handler keys:

- `block_class` *(required)* — FQCN of the block to instantiate via `$this->getLayout()->createBlock()`. Programmatic creation sidesteps the Hyvä layout-handle duplication gotcha with inline-named blocks.
- `template` *(optional)* — template path applied via `setTemplate()`. A Tailwind PHTML override at the vendor block's existing template path (e.g. `Magento_Customer::tab/orders.phtml`) is auto-discovered by Magento's standard theme-template fallback, so no layout XML wiring is needed for the override file itself.
- `data` *(optional)* — `key => value` pairs applied to the block via `setData()` before render. Values support `{paramName}` placeholders that are substituted from the current request (`{id}` resolves to the URL `id` param). Useful for passing a customer scope into a block whose `_prepareCollection()` reads it via `getCustomerId()` or similar getters.
- `arguments` *(optional)* — same `key => value` shape as `data`, with the same placeholder substitution. Applied via `setData()` after `data` (kept distinct so vendor blocks that read explicit "arguments" keys remain compatible).
- `children` *(optional)* — nested block definitions following the same shape; each child is instantiated via `getLayout()->createBlock()` and attached under its alias via `setChild($alias, $childBlock)`. Use this when the parent template delegates rendering through `getChildHtml($alias)` calls.

#### Handler shape: `type: "listing"`

Render a UI-component listing inline via `Hyva\AdminThemeNext\Block\Adminhtml\Grid\ListGrid`.

```xml
<item name="some_grid_tab" xsi:type="array">
    <item name="type" xsi:type="string">listing</item>
    <item name="namespace" xsi:type="string">some_listing_namespace</item>
    <item name="request_params" xsi:type="array">
        <item name="customer_id" xsi:type="string">{id}</item>
    </item>
</item>
```

Listing-handler keys:

- `namespace` *(required)* — UI-component listing namespace (e.g. `sales_order_grid`).
- `request_params` *(optional)* — extra request params forwarded into the listing's data provider. Same `{paramName}` placeholder resolution as the block handler.

The listing handler is the right choice when the underlying tab is backed by a `*_listing` / `*_grid` UI component scoped by a customer-id-style param. When the listing's data provider does not honour the scope param (as is the case for `sales_order_grid`'s generic data provider, which silently ignores `customer_id`), use the block handler against the dispatched legacy `Widget\Grid\Extended` block instead — it filters by the core registry's `current_customer_id`, which `FormRenderer::seedCurrentCustomerRegistry()` populates from the request `id` for the duration of the render.

#### Registry seeding for legacy collection-prep

Block-handler entries automatically seed `current_customer_id` in the core registry from the request `id` for the duration of the render, so legacy tab blocks (`Customer\…\Tab\Cart`, `Customer\…\Tab\Orders`, `Newsletter\Grid`, etc.) that read it inside `_prepareCollection()` see the right scope. The seeding is conservative — it only sets the key when it is currently null, never clobbering a controller-set value — and a try/finally restorer unregisters the key afterwards. This mirrors what `Magento\Customer\Controller\Adminhtml\Index::initCurrentCustomer()` does for the legacy AJAX path.

#### Reference: Customer View entry

The Customer View tab is the most expressive single example because it uses `block_class`, `template`, AND `children`:

```xml
<item name="customer_edit_tab_view_content" xsi:type="array">
    <item name="type" xsi:type="string">block</item>
    <item name="block_class" xsi:type="string">Magento\Customer\Block\Adminhtml\Edit\Tab\View</item>
    <item name="template" xsi:type="string">Magento_Customer::tab/view.phtml</item>
    <item name="children" xsi:type="array">
        <item name="personal_info" xsi:type="array">
            <item name="block_class" xsi:type="string">Magento\Customer\Block\Adminhtml\Edit\Tab\View\PersonalInfo</item>
            <item name="template" xsi:type="string">Magento_Customer::tab/view/personal_info.phtml</item>
        </item>
    </item>
</item>
```

The parent template delegates to `$block->getChildHtml('personal_info')`, so the `children` entry instantiates `PersonalInfo` and registers it under that alias on the parent.

#### Safety-net stub fallback

If a configured handler throws or returns empty HTML, the tab keeps its `listing_stub` type and renders the "Unsupported" placeholder via `Magento_Ui::form/fieldset-stub.phtml`. Tabs never disappear silently — failed handlers degrade visibly to the existing stub message in the side nav.

### Why `block_class` and `template` cannot be inferred — `customer_edit_tab_view_content` example

Vendor's `customer_form.xml` declares the Customer View tab as an `<htmlContent>` wrapper:

```xml
<htmlContent name="customer_edit_tab_view_content">
    <block class="Magento\Customer\Block\Adminhtml\Edit\Tab\View" name="customer_edit_tab_view"
           template="Magento_Customer::tab/view.phtml">
        <arguments>
            <argument name="sort_order" xsi:type="number">10</argument>
            <argument name="tab_label" xsi:type="string" translate="true">Customer View</argument>
        </arguments>
        <block class="Magento\Customer\Block\Adminhtml\Edit\Tab\View\PersonalInfo"
               name="personal_info" template="Magento_Customer::tab/view/personal_info.phtml"/>
    </block>
</htmlContent>
```

`<htmlContent>` is the UI-component component type that wraps a legacy PHP block tree — no fields, no data binding, just a block to instantiate and render. Several considerations make this NOT auto-discoverable:

- **`TolerantUiComponentFactory` swallows instantiation failures.** htmlContent components frequently have constructor dependencies that fail under the Hyvä admin pipeline. The tolerant factory catches the exception and returns nothing, so the htmlContent never enters the FormRenderer component tree at all. FormRenderer falls back to reading the *raw merged config* (via `loadRawComponentData()`) to discover the htmlContent name — but the raw config carries the block declaration as nested XML attributes, not as a runtime block instance.
- **Auto-deriving `block_class` is unreliable.** The merged-config shape stores `<block class="…">` under varying keys depending on the component's settings reader. `getHtmlContentStubs()` makes a best effort (`arguments.block.class` then `findFirstBlockArg(__class__)`) but accepts that some stubs surface with no class at all. Without an explicit `tab_overrides.block_class`, those tabs render as `listing_stub` placeholders showing "Unsupported".
- **`template` is an independent decision.** The vendor block declares its own template, but a Hyvä project may want to override it (for example, swap to a Hyvä-styled variant). Forcing the tab to inherit the vendor template removes that override capability. Keeping `template` as a separate explicit field keeps the option open.

The override is therefore explicit by design — see the [Reference: Customer View entry](#reference-customer-view-entry) snippet above for the full block-handler shape (with `type`, `block_class`, `template`, and `children`). For tabs whose parent template delegates to `getChildHtml()` (for example `Magento_Customer::tab/view.phtml` calling `$block->getChildHtml('personal_info')`), wire the required child blocks under the nested `children` key. `renderTabOverride()` instantiates each child via `getLayout()->createBlock($childClass)` and registers it under the parent with `setChild($alias, $childInstance)`, so subsequent `getChildHtml($alias)` calls resolve correctly.

See [`migrating-unsupported-tabs.md`](migrating-unsupported-tabs.md) for the three tab migration categories (listing, form, read-only view) and recipe details.

## Content blocks for non-field sections

Some forms — for example `sales_rule_form` — include `<htmlContent>` children that wrap legacy blocks like the Conditions editor or coupon code generator. These are not tabs but inline content sections that should appear alongside fieldsets in the main column.

Use the `content_blocks` argument to inject them:

```xml
<argument name="content_blocks" xsi:type="array">
    <item name="conditions" xsi:type="array">
        <item name="label" xsi:type="string" translate="true">Conditions</item>
        <item name="sort_order" xsi:type="string">20</item>
        <item name="block_class" xsi:type="string">Magento\SalesRule\Block\Adminhtml\Promo\Quote\Edit\Tab\Conditions</item>
    </item>
</argument>
```

- `sort_order` interleaves the content block with fieldsets in the main column.
- `block_class` is instantiated programmatically — same mechanism as `tab_overrides`.
- `column` accepts `main` or `side` (default `main`).

!!! warning "Interactive content blocks may not function"
    Many legacy content blocks — the coupon code generator, dynamicRows for inventory sources — depend on RequireJS and Prototype/KnockoutJS for interactivity. Hyvä Admin Theme Next strips RequireJS, so these render their initial HTML but cannot add/remove conditions or generate codes until they are rewritten with Alpine.js.

    The conditions widget IS rewritten in Alpine — see [`Hyva\AdminThemeNext\Block\Adminhtml\Rule\Conditions`](../src/admin-theme-next-module/Block/Adminhtml/Rule/Conditions.php) and the layout XML at [`Magento_CatalogRule/layout/catalog_rule_promo_catalog_edit.xml`](../src/theme-admin-next/Magento_CatalogRule/layout/catalog_rule_promo_catalog_edit.xml). It serves as the reference shape for any other rule-tree-style widget. Cart Price Rule reuses the same block class via the `tree_source` argument (`'conditions'` | `'actions'`) and the compound override-key shape `<parentFieldset>.<stubName>` for sibling-fieldset disambiguation — see the layout XML at [`Magento_SalesRule/layout/sales_rule_promo_quote_edit.xml`](../src/theme-admin-next/Magento_SalesRule/layout/sales_rule_promo_quote_edit.xml). Other interactive blocks (sales-rule coupon generator, dynamicRows for inventory sources, etc.) still need bespoke Hyvä replacements.

## Toolbar buttons

FormRenderer renders the form toolbar (page title and action buttons) through a shared partial at `Magento_Ui::form/toolbar.phtml`. The partial reads buttons from `FormRenderer::getToolbarButtons()`, which resolves every `ButtonProviderInterface` the UI component declares.

### Standard buttons

Named buttons `back`, `save`, `save_and_continue`, `save_and_apply`, and `delete` receive special handling so Alpine state (`backParam` / `autoApply`) and the legacy `deleteConfirm` dialog wiring remain correct. `save_and_apply` (catalog price rule) sets `autoApply='1'` on click; the form has a hidden `<input name="auto_apply">` bound to that state, so the legacy save controller's `auto_apply` check fires the rule-application step. All other buttons — `Create Order`, `Reset Password`, `Force Sign-In`, `Login as Customer`, etc. — render as secondary buttons with their `on_click` passed through verbatim.

`getToolbarButtons()` accepts both shapes vendor uses for button declaration: a button-provider FQCN (`<button class="…SaveButton"/>`) and an inline definition (`<button name="back"><url path="*/*/"/><class>back</class><label>Back</label></button>`). The inline shape resolves its `<url path>` through the backend URL builder and renders as an anchor.

No wiring is required when migrating a form. The UI component's button providers are discovered automatically.

### Save button variants

Save buttons with `class_name = SplitButton` (for example CMS block and page forms) render as an Alpine dropdown. Each dropdown option — Save & Duplicate, Save & Close, Save & Continue Edit — submits the form with the correct `back` hidden input value derived from the option's `mage-init.buttonAdapter.actions[].params` configuration. This lookup happens in `FormRenderer::resolveButtonBackParam()` and requires no theme-level code.

## FormRenderer DI configuration

FormRenderer's behaviour is driven by four constructor arguments wired in [`etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml). Each argument has a distinct purpose and a different key shape — the differences matter when porting a new vendor form.

### `uiConfigFactory`

Bound to the framework virtualType `uiComponentConfigFactory` (defined in `Magento_Ui::etc/di.xml`). It is the same factory that `Magento\Framework\View\Element\UiComponentFactory` uses to load the merged UI-component config XML for a namespace. FormRenderer needs *raw merged config* — not just the instantiated component tree — to discover `<htmlContent>` children that the [`TolerantUiComponentFactory`](../src/admin-theme-next-module/Framework/View/Element/TolerantUiComponentFactory.php) swallowed during instantiation. Without it, htmlContent stubs would not appear in the tab nav at all.

You generally do not change this argument. It is documented because every other map below depends on the merged config it produces.

### `fieldTemplateMap`

Keyed by a `<field formElement="X">` value — the form-control type **inside** a fieldset. Each entry maps a `formElement` to the `.phtml` that renders ONE labeled input bound to `formState[<code>]`.

```xml
<argument name="fieldTemplateMap" xsi:type="array">
    <item name="input"       xsi:type="string">Magento_Ui::form/element/input.phtml</item>
    <item name="select"      xsi:type="string">Magento_Ui::form/element/select.phtml</item>
    <item name="multiline"   xsi:type="string">Magento_Ui::form/element/multiline.phtml</item>
    <!-- … -->
</argument>
```

Add an entry when porting another field form-element type. `email` aliases to the `input` template because it is just an input with `type="email"` validation.

### `componentTemplateMap`

Keyed by the **KO/RequireJS module path** that vendor `<component template="X">` elements declare in their UI-component XML. Those paths point at frontend KO templates (for example `Magento_Customer/default-address`) which the Hyvä reset theme cannot evaluate (no RequireJS, no Knockout). Each entry maps a KO template path to a Hyvä `.phtml` that replicates the same visual + behaviour using Alpine.

```xml
<argument name="componentTemplateMap" xsi:type="array">
    <item name="Magento_Customer/default-address" xsi:type="string">Magento_Customer::form/component/default-address.phtml</item>
</argument>
```

Add a new entry only when porting another KO template. Without an entry, the matching `<component>` primitive renders empty (with a logged warning in `var/log/system.log`).

This map is **independent of auto-discovery**. Auto-discovery decides *which block* renders the form (the `*_form` -> FormRenderer rewrite). `componentTemplateMap` decides *which `.phtml`* a `<component>` primitive *inside* the form maps to. Different layers, different concerns.

### `primitiveTemplateMap`

Keyed by the FormRenderer entry `type` produced by `extractPrimitiveEntry()` — one of: `container`, `button`, `insert_listing`, `modal`, `insert_form`. Override an entry to swap one primitive's template project-wide without subclassing FormRenderer.

```xml
<argument name="primitiveTemplateMap" xsi:type="array">
    <item name="container"      xsi:type="string">Magento_Ui::form/component/container.phtml</item>
    <item name="button"         xsi:type="string">Magento_Ui::form/component/button.phtml</item>
    <item name="insert_listing" xsi:type="string">Magento_Ui::form/component/insert-listing.phtml</item>
    <item name="modal"          xsi:type="string">Magento_Ui::form/component/modal.phtml</item>
    <item name="insert_form"    xsi:type="string">Magento_Ui::form/component/insert-form.phtml</item>
</argument>
```

`field` and `component` have dedicated PHP render paths in `FormRenderer::renderPrimitive()` and are not part of this map.

### `fieldTemplateMap` vs `primitiveTemplateMap` — and why `button` is in the latter

The two maps live alongside each other but key on completely different axes. The dichotomy mirrors Magento's UI-component XML hierarchy: a `<form>` contains `<fieldset>`s, and a fieldset contains either `<field>` elements OR a set of non-field primitive siblings (`<container>`, `<component>`, `<button>`, `<insertListing>`, `<modal>`, `<insertForm>`).

| Aspect | `fieldTemplateMap` | `primitiveTemplateMap` |
|---|---|---|
| **Keyed by** | `formElement` value of a `<field formElement="X">` | FormRenderer `entry['type']` for non-field primitives |
| **Example keys** | `input`, `select`, `multiline`, `checkbox` | `container`, `button`, `modal`, `insert_form` |
| **What it renders** | A single labelled form control bound to `formState[<code>]` | A non-field UI element with its own shape and behaviour |
| **Posted as form data?** | Yes — every field is a `<input>` / `<select>` etc. with a `name` attribute | No — primitives are wrappers, click handlers, modals, embeds |
| **Has a `dataScope` / data binding?** | Yes — bound to `formState[<code>]` | No — primitives have actions, imports, children |
| **Source in UI XML** | `<field>` element | `<container>`, `<component>`, `<button>`, `<insertListing>`, `<modal>`, `<insertForm>` |

`<button>` lives in `primitiveTemplateMap` because it is **not a `<field>`**. In vendor XML it is a separate UI-component primitive (`Magento\Ui\Component\Container` with `type="button"`). It carries `actions`, `imports`, `displayAsLink`, and a label — not `formElement`, `dataType`, or `dataScope`. It does not bind to `formState`, does not submit form data, and has no validation. Treating it like a field would force every button to declare a fictitious `formElement` value and would conflate two distinct rendering concerns.

The same reasoning applies to `<container>` (a wrapper that emits children), `<insertListing>` (an embedded grid), `<modal>` (a teleported `<dialog>`), and `<insertForm>` (a recursively-rendered nested form).

## Modal and insertForm runtime — `hyva-form-store.js`

Magento's UI components use Knockout-bound state to drive modal + nested-form workflows: the customer Addresses tab opens a modal containing `customer_address_form`, populates it from a row's data, intercepts submit through `formSubmitType=ajax`, and refreshes the listing on success. The Hyvä reset theme strips RequireJS and KO, so a parallel Alpine-driven runtime is needed.

[`web/js/hyva-form-store.js`](../src/theme-admin-next/web/js/hyva-form-store.js) is that runtime. It is loaded once globally from [`Magento_Theme/templates/root.phtml`](../src/theme-admin-next/Magento_Theme/templates/root.phtml) and registers an Alpine store named `hyvaForm`.

### What it does

1. **Listens for `hyva:ui-action` CustomEvents.** The `<button>` primitive template emits these on click, carrying the resolved `actions[]` payload from the button's vendor XML (already resolved server-side by FormRenderer's `extractButtonEntry()`).
2. **Translates dotted target paths to flat store keys.** Vendor target names like `customer_form.areas.address.address.customer_address_update_modal.update_customer_address_form_loader` are split on `.` and keyed by their last segment, so the runtime stays decoupled from where the primitive was declared in the layout tree.
3. **Dispatches each action verb onto the store.** Verbs in use across vendor address XML: `openModal`, `closeModal`, `destroyInserted`, `render`. Each verb is a method on `$store.hyvaForm`.
4. **Drives the validate -> save submit flow.** `submitAddressForm()` posts the inner form's `FormData` to `customer/address/validate?isAjax=true`, branches on `{error, messages}`, then posts to `customer/address/save`. On success the modal closes and the page reloads to refresh the address listing.
5. **Intercepts grid row Edit links.** Vendor's `Listing\Address\Column\Actions::prepareDataSource` emits action anchors with `href="#"` and a `callback: [{provider, target, params}]` array. A document-level click listener translates that callback shape into the runtime's `{targetName, actionName, params}` shape and dispatches into the store, surfacing the row's full data as `imports.entity` so `populate()` can pre-fill the modal.

### Why it lives in the store and not per-template

The same runtime drives any future `<modal>`/`<insertForm>` pair, not just the customer address form. Embedding the logic in `modal.phtml` or `insert-form.phtml` would scatter copies of the action runtime across templates and make the verbs inconsistent.

The store also exposes `hyvaInsertForm(name, ns, initialState)` — an x-data factory used by `insert-form.phtml`. Each insertForm registers itself with the store on mount (`$store.hyvaForm.registerInsert(name, hooks)`), so action dispatches like `render` can call `populate(addressData)` on the right insertForm without scanning the DOM.

### Region cascading

The customer address form's `country_id` -> `region_id` cascading also lives in the store. The directory region map is exposed by [`ViewModel/Customer/AddressForm.php`](../src/admin-theme-next-module/ViewModel/Customer/AddressForm.php) (wrapping `Magento\Directory\Helper\Data::getRegionJson()`) and baked into the insertForm root as a `data-region-data` attribute. `applyRegionCascade()` watches the country select, rebuilds the region select's `<option>`s when the country has predefined regions, and toggles to a free-text `<input name="region">` for countries without them. The marker for the region select is a `data-cascade-target="region_id"` attribute emitted by [`select.phtml`](../src/theme-admin-next/Magento_Ui/templates/form/element/select.phtml) when the field code is `region_id`.

### Adding another modal/insertForm pair

Vendor forms that use the same `<modal>` + `<insertForm>` shape (for example sales-rule customer-segment editors) get the runtime for free. The steps to wire one up:

1. Confirm the vendor XML declares `<button>`s with `actions[]` referencing the modal and insertForm names.
2. Confirm the inner UI component (the form rendered inside `<insertForm>`) is auto-discoverable — its `*_form` namespace must be reachable through `UiComponentFactory`.
3. Confirm the validate / save endpoints accept `?isAjax=true` and `X-Requested-With: XMLHttpRequest` and return `{error, messages}` JSON. If they don't, extend `submitAddressForm()` (or add a similar dedicated method) for that form's submit shape.
4. If the inner form needs cascading dropdowns or other field-level interactivity, extend the relevant field template (similar to the `region_id` cascade hook in `select.phtml`).

## Validation

Auto-discovered forms get client-side validation for free. The pipeline:

1. **PHP-side emission** — [`FormRenderer::getFormValidationRules()`](../src/admin-theme-next-module/Block/Adminhtml/Form/FormRenderer.php) walks the resolved form's fields and returns a `code => rules` map mirroring each field's `<validation>` config from the merged UI XML. Boolean-`false` rule entries (the legacy "disable an inherited rule" convention) are dropped at this layer; everything else is passed through verbatim.
2. **Transport** — [`edit.phtml`](../src/theme-admin-next/Magento_Ui/templates/form/edit.phtml) base64-encodes the rule map into `data-form-validation-rules` on the `<form>` root. The Alpine root reads it on mount and exposes `validationRules`, `validationErrors`, `validationTouched`, `validateFieldByCode()`, `validateAll()`, `markTouched()`, and `onSubmit()` to descendants.
3. **JS evaluator** — [`hyva-validation.js`](../src/theme-admin-next/web/js/hyva-validation.js) exposes `window.HyvaValidation` with `validate(value, ruleName, params)`, `validateField(value, rules)`, `addRule(name, handler, message)`, and `hasRule(name)`. Pure JS, no RequireJS dependency.
4. **Per-field wiring** — each `form/element/*.phtml` template emits `data-validation-field="<code>"`, calls `validateFieldByCode(<code>, { silent: true })` on `@input`, and `markTouched(<code>); validateFieldByCode(<code>)` on `@blur`. An inline `<p>` bound to `validationErrors[<code>]` renders the message; `aria-invalid` reflects state for assistive tech. Submit triggers `validateAll()` and scrolls to the first invalid field.

### Supported rules

The rule names match the strings Magento UI components carry in `<validation>`. Messages match the legacy strings verbatim where the legacy implementation has a fixed string, and use Magento-style `{0}` / `%1` / `%s` substitutions for templated messages.

| Rule | Params | Notes |
|---|---|---|
| `required-entry` | `true` | Empty trimmed string / null / `[]` fail |
| `required` | `true` | Alias of `required-entry` |
| `validate-no-empty` | `true` | Empty trimmed string fails |
| `validate-select` | `true` | `'none'`, `''`, `null` fail |
| `checked` | `true` | Truthy required (excludes `'0'`) |
| `validate-number` | `true` | Locale-tolerant numeric |
| `validate-integer` | `true` | Whole numbers |
| `validate-digits` | `true` | `[0-9]+` only |
| `validate-zero-or-greater` | `true` | `≥ 0`, no comma thousands |
| `validate-greater-than-zero` | `true` | `> 0` |
| `validate-not-negative-number` | `true` | Alias of zero-or-greater |
| `validate-number-range` | `"min-max"` | Inclusive numeric range |
| `validate-digits-range` | `"min-max"` | Inclusive integer range |
| `validate-email` | `true` | Standard email regex with unicode TLD |
| `validate-emails` | `true` | Comma- or whitespace-separated list |
| `validate-emailSender` | `true` | No control chars |
| `validate-url` | `true` | http/https/ftp required |
| `validate-alphanum` | `true` | `[A-Za-z0-9]+` |
| `validate-alpha` | `true` | `[A-Za-z]+` |
| `validate-alphanum-with-spaces` | `true` | `[A-Za-z0-9 ]+` |
| `validate-code` | `true` | Magento attribute-code shape |
| `validate-identifier` | `true` | URL-key shape |
| `validate-xml-identifier` | `true` | First char letter |
| `validate-no-html-tags` | `true` | Rejects `<tag>` patterns |
| `validate-trailing-hyphen` | `true` | Rejects leading/trailing hyphens |
| `validate-css-length` | `true` | `px`, `pc`, `pt`, `ex`, `em`, `mm`, `cm`, `in`, `%` |
| `validate-zip-international` | `true` | No-op pass (matches legacy) |
| `validate-date` | `true` | `Date.parse`-compatible |
| `validate-date-range` | sibling field name | `value ≥ siblingInput.value` |
| `equal-to`, `equalTo` | CSS selector | Matches another field's value |
| `less-than-equals-to` | number | `value ≤ param` |
| `greater-than-equals-to` | number | `value ≥ param` |
| `min_text_length`, `length-min` | int | Min character count |
| `max_text_length`, `length-max` | int | Max character count |
| `pattern`, `regex` | regex string | `new RegExp(param).test(value)` |
| `no-whitespace` | `true` | No spaces anywhere |
| `no-marginal-whitespace` | `true` | No leading/trailing space |
| `integer` | `true` | `-?\d+` |
| `alphanumeric` | `true` | `\w+` (letters/digits/underscore) |
| `letters-only` | `true` | `[a-z]+` case-insensitive |

Rules outside this list **degrade gracefully**: the field still renders, the unknown rule is silently skipped, and `console.debug` logs the rule name so it can be ported on demand.

### Adding a project-specific rule

```js
window.HyvaValidation.addRule(
    'my-domain-rule',
    function (value, param) { return /* boolean */; },
    'Error message when invalid.'   // or a function (param) => string
);
```

Register inside an `alpine:init` listener or any `<script>` loaded after `hyva-validation.js`.

### Tests

- **PHP** — [`FormRendererValidationRulesTest`](../src/admin-theme-next-module/Test/Unit/Block/Adminhtml/Form/FormRendererValidationRulesTest.php) covers the emission contract (`getFormValidationRules()`, `normaliseValidationRules()`).
- **JS** — [`hyva-validation.test.js`](../src/theme-admin-next/web/js/__tests__/hyva-validation.test.js) runs 120+ rule × pass/fail cases through Node's built-in test runner: `node --test src/theme-admin-next/web/js/__tests__/hyva-validation.test.js`.

## Save serialisation

The Hyvä form posts to the legacy save controllers — `Magento\Catalog\Controller\Adminhtml\Product\Save`, `Magento\Customer\Controller\Adminhtml\Index\Save`, `Magento\CatalogRule\Controller\Adminhtml\Promo\Catalog\Save`, etc. Those controllers read `$this->getRequest()->getPostValue('<scope>')` and expect the field shapes that vendor's UI components produce. The serialiser keeps the Hyvä form's POST body identical to the legacy form's so vendor plugins and observers on the save controllers fire unchanged.

Two implementations of the same shape contract:

- **PHP** — [`Hyva\AdminThemeNext\Form\FormSerialiser`](../src/admin-theme-next-module/Form/FormSerialiser.php) walks resolved field configs + an Alpine state snapshot and returns a list of `{type, name, value}` entries. Used by tests; also exposes `getFieldInputName()` / `getNestedRowInputName()` which `.phtml` templates call to render `<input name="…">` attributes.
- **JS** — [`web/js/hyva-form-serialiser.js`](../src/theme-admin-next/web/js/hyva-form-serialiser.js) is the runtime counterpart that produces a `FormData` ready to `fetch()`. It accepts the same `fieldsets` + `state` plus a `files` map (code → `File` / `File[]`) for multipart uploads.

### Supported shapes

`<scope>[<dataScope>]` — top-level scalar
: Standard field. `dataScope` defaults to `code`. Renders as `customer[firstname]`, `product[name]`, etc.

`<scope>[<segment1>][<segment2>]` — nested scalar
: A `dataScope` value containing dots expands segment-per-segment into bracket pairs. Used by product attributes like `qty` whose `dataScope` is `quantity_and_stock_status.qty`, producing `product[quantity_and_stock_status][qty]`. Vendor's `Magento\Framework\Data\Form\Element\Fieldset` uses the same convention.

`<scope>[<dataScope>][]` — multiselect (repeated)
: Multi-occurrence shape vendor uses for multiselect form-elements (`store_ids`, `website_ids`, `customer_group_ids`). Empty selections emit a single empty value so persistence clears the column.

`<scope>[<collection>][<index>][<column>]` — dynamic-rows collection
: Tier prices, custom options, media-gallery rows. The collection's primitive is marked as `type: 'dynamic_rows'` in the resolver output; each row in `state[<collection>]` emits one entry per column. Empty collections emit a single `<scope>[<collection>]=` so the controller clears prior rows.

`<scope>[<field>]` — multipart file part
: Fields with `formElement: 'file' | 'fileUploader' | 'imageUploader'` (or primitive `type: 'file_uploader' | 'image_uploader'`) post their bytes as a multipart file part. Non-file fields ride in the same multipart body as plain form values. The JS serialiser pulls the actual `File` object from the `files` map keyed by field code.

### Marking a field as part of a nested collection

In the resolved fieldset config (the structure `FormRenderer::getFieldsets()` returns), add a `dynamic_rows` entry to the parent fieldset's `children` list:

```php
[
    'name' => 'advanced-pricing',
    'children' => [
        [
            'type' => 'dynamic_rows',
            'config' => [
                'code' => 'tier_price',
                'columns' => [
                    ['code' => 'website_id',        'formElement' => 'select'],
                    ['code' => 'customer_group_id', 'formElement' => 'select'],
                    ['code' => 'price_qty',         'formElement' => 'input'],
                    ['code' => 'value',             'formElement' => 'input'],
                ],
            ],
        ],
    ],
]
```

`ComponentResolver` will surface `<dynamicRows>` declarations in vendor UI XML through this entry shape (extension scheduled with the product-form-parity initiative — see `.scratch/product-form-parity/`).

### Control fields (form_key, back, auto_apply)

The serialiser appends `form_key` (CSRF), `back` (post-save redirect intent), and `auto_apply` (catalog rule "Save & Apply" affordance) verbatim when they're present in the `meta` argument. They're not part of any fieldset's children — they're top-level form control fields the controller reads outside the scope prefix.

### Tests

- **PHP** — [`FormSerialiserTest`](../src/admin-theme-next-module/Test/Unit/Form/FormSerialiserTest.php) drives three reference fixtures (`product_save_tier_price_and_file`, `customer_save`, `catalog_rule_save`) through the serialiser and asserts the entry shape matches `*.expected.json`. The fixtures live at [`src/admin-theme-next-module/Test/Fixtures/`](../src/admin-theme-next-module/Test/Fixtures/) with a README documenting how each was derived. Run: `cd ../.. && warden env exec php-fpm vendor/bin/phpunit --bootstrap dev/tests/unit/framework/bootstrap.php local-src/theme-admin-next/src/admin-theme-next-module/Test/Unit/Form/FormSerialiserTest.php`.
- **JS** — [`hyva-form-serialiser.test.js`](../src/theme-admin-next/web/js/__tests__/hyva-form-serialiser.test.js) consumes the same fixtures and verifies the JS implementation produces an equivalent `FormData`. Run: `node --test src/theme-admin-next/web/js/__tests__/hyva-form-serialiser.test.js`.

The dual-test-runner setup catches drift in either direction — if PHP and JS implementations disagree on a shape, one of the suites fails.

## Product form tab migration recipe

The product form is rendered by the same `FormRenderer` pipeline as customer / cms_page / catalog_rule. What sets it apart is the data shape — vendor's `Magento\Catalog\Ui\DataProvider\Product\Form\ProductDataProvider` wraps the entity record under a `product` key (`{ product: { name, sku, … }, is_downloadable: '0', links: [...], … }`), whereas customer / cms_page / rule forms return their entity flat. The patterns below are the lock-ins established by the Product Details tab tracer slice; per-tab migration issues (#09–#22) copy them.

### How form-state hydration flows

`FormRenderer::getFormInitialState()` walks every fieldset's resolved fields, looks each field up in `getFormData()` via `resolveInitialFieldValue()`, then emits a `code => value` map the form root encodes as the `data-form-state` base64 payload Alpine decodes on mount. Resolution layers (first hit wins):

1. **Flat lookup** — `data[<dataScope>]`, then `data[<code>]`.
2. **Form-namespace-wrapped lookup** — `data[<wrapperKey>][<dataScope>]` where the wrapper key is derived from the form namespace by stripping `_form` (so `product_form` → `product`). Customer / CMS / rule forms have no wrapper, so this layer no-ops for them.
3. **Source-scoped lookup** — `data[<source>][<dataScope>]` for vendor-style explicit scopes.
4. **Container probe** — scans one level inside `data[<wrapperKey>]` for any associative-array value containing the field's code or dataScope. Catches cases where vendor declares a compound dataScope like `quantity_and_stock_status.qty` in XML but the UI-component pipeline truncates it by the time our resolver sees it.
5. **Current-product registry fallback** — `Magento\Framework\Registry::registry('current_product')` is force-loaded via `ProductRepositoryInterface::getById()` to surface EAV attributes the data provider's `Eav::modifyData` modifier skipped (typically `weight`, `tax_class_id`, `country_of_manufacture`, and most non-hot-attribute multiselects).

The registry fallback only fires for the product form because customer / CMS / rule controllers do not set `current_product`. Cached per render.

### How the POST scope matches the legacy controller

`FormRenderer::resolveInputNameScope()` decides whether to wrap input names as `<scope>[<code>]` or emit them flat:

- **Single-wrapped-key payload** (customer_form returning `{ customer: {…} }`): scope = the single key (`customer`).
- **Multi-key payload with a namespace-matching wrapper** (product_form returning `{ product: {…}, is_downloadable: '0', … }`): scope = the wrapper key (`product`), derived from the form namespace by stripping `_form`.
- **Otherwise**: flat (no scope).

`getFieldInputName()` then bracketises dotted dataScopes (`quantity_and_stock_status.qty` → `product[quantity_and_stock_status][qty]`) so PHP array parsing reconstructs the legacy controller's expected shape.

### What renders, what stubs, what gets a custom template

- **Standard scalars** (`input`, `select`, `multiselect`, `checkbox`, `date`, `textarea`, `hidden`, `wysiwyg`) — map straight to `fieldTemplateMap` in `etc/adminhtml/di.xml`.
- **`select` with `chipsEnabled=true`** (product form's `category_ids` is the canonical example) is promoted to `multiselect` in `ComponentResolver::extractFieldConfig()`. The multiselect template renders a chip strip above the `<select multiple>` so currently-assigned values show as removable chips.
- **`select` with `dataType=boolean`** (product form's `product_has_weight` "This item has weight / This item has no weight") prefers the formElement over the dataType so the option labels survive — the resolveFieldTemplate path checks `formElement === 'select'` before the boolean-to-checkbox shortcut.
- **EAV-container button siblings** (`advanced_pricing_button`, `create_category_button`, `advanced_inventory_button`) come through `ComponentResolver::unwrapAttributeContainer()` as field stubs with `formElement: 'stub'`. The shared `unsupported.phtml` silent-degrades them to an HTML comment — wiring them up to their action handler (modal, route-to-page, etc.) is a per-tab follow-up.
- **Multiselect tree options** (the product form's category tree under `category_ids`) — `ComponentResolver::flattenOptions()` now recurses into `optgroup` children so the full tree surfaces as indented options rather than just the root.

### "Use Config Settings" switcher pattern

Several product-form fields ship with a paired `use_config_<X>` companion that gates whether the field's value persists or whether the system-config default applies. The canonical example is the Gift Options tab's `gift_message_available` / `use_config_gift_message_available` pair (Magento Open Source); Adobe Commerce installs add `gift_wrapping_available` + `gift_wrapping_price` with matching companions, and the pattern shows up again on the Product Details tab around `tax_class_id`, `country_of_manufacture`, and the `quantity_and_stock_status.use_config_*` family of stock-data flags.

Vendor's EAV modifiers (`Magento\GiftMessage\Ui\DataProvider\Product\Modifier\GiftMessage`, the GiftWrapping equivalent, the Tax modifier, etc.) emit both fields as siblings under a single `container_<X>` shell. `ComponentResolver::unwrapAttributeContainer()` detects the `use_config_<X>` sibling and folds it into the primary field's `use_config_companion` metadata:

```php
$fieldConfig['use_config_companion'] = [
    'code'      => 'use_config_gift_message_available',
    'label'     => 'Use Config Settings',
    'dataScope' => 'use_config_gift_message_available',
    'default'   => null,
];
```

The companion also surfaces as a sibling field entry — but with `formElement: 'state'` (a resolver-internal sentinel). That entry flows through `FormRenderer::getFormInitialState()` so `formState[use_config_<X>]` hydrates and validation walkers still see it, then `resolveFieldTemplate()` silent-degrades it to a no-op HTML comment so it doesn't render as a separate row. The companion's `<input type="checkbox">` and `<input type="hidden">` POST inputs render inline via `FormRenderer::renderUseConfigCompanion()` — the primary field's template (select.phtml, input.phtml, checkbox.phtml) invokes that method at the bottom of its `<label>` wrapper.

Toggling the companion drives three side-effects (encoded in `Magento_Ui::form/element/use-config-companion.phtml`):

1. **Snapshot the user's override** into `useConfigSnapshots[<primary_code>]` so flipping the toggle off again restores the typed-in value rather than the resolved config value the data provider injected.
2. **Substitute the use-config sentinel** when the primary field carries the `2` option (`Magento\Catalog\Model\Product\Attribute\Source\Boolean::VALUE_USE_CONFIG`) — `formState[<primary_code>]` becomes `'2'` so the legacy save controller persists "use config" rather than the resolved config value.
3. **Mirror the toggle state** into `formState[<companion_code>]` (`'0'` / `'1'`).

The primary input doesn't get a real `disabled` attribute — disabled inputs are not POSTed, and the legacy save controller relies on the value being present so its plugins can observe it. Templates apply `:class="… (useConfig ? 'opacity-60 pointer-events-none' : '')"` + `:aria-disabled` for the visual signal while keeping the value in the form-data stream.

This pattern handles every `use_config_*` pair Magento ships today and is extension-agnostic — any third-party EAV modifier that emits the same `container_<X>` + `<X>` + `use_config_<X>` shape picks up the switcher behaviour for free. Tests live in `Test/Unit/Component/ComponentResolverUseConfigCompanionTest.php` (4 tests pin the resolver pairing logic).

### Section / fieldset label resolution

Fieldset labels read from `config['label']`. When the merged metadata doesn't carry one (vendor's EAV modifier emits the label but a downstream merge sometimes drops it), `ComponentResolver::collectFieldsets()` falls back to humanising the fieldset code (`product-details` → "Product Details"). This means migrated forms always render a section title rather than going blank or borrowing the page-title block's "New" default.

### Save target

POST goes to `Magento\Catalog\Controller\Adminhtml\Product\Save` unchanged — the same controller every vendor plugin / observer hooks on. The form's `action` URL comes from the UI component's `submit_url` config. No new save endpoint.

### Per-tab issue checklist

When migrating a new tab (issues #09–#22):

1. Toggle the route out of `fallbackRoutes` locally (`src/admin-theme-next-module/etc/adminhtml/di.xml`), `cache:flush`, navigate to the page, verify hydration via the in-browser `JSON.parse(atob(form.dataset.formState))` snippet.
2. A/B against the legacy theme by re-enabling the fallback (do not commit the toggle — see memory entry `feedback-ab-vs-legacy-via-di-xml`).
3. For each field in the tab: confirm it hydrates from `data['product']`, render-control is correct, and the input name matches the legacy POST shape (`product[<code>]` or `product[<container>][<sub>]`).
4. For each non-scalar primitive (insertListing, dynamicRows, image_uploader, iframed wysiwyg): exercise the dedicated template — issues #04 (dynamic_rows), #07b (insert_listing), #01 (iframed widgets) own the contracts.
5. Run the save round-trip: edit a representative field, click Save, reload, assert persistence.
6. Run the module unit suite (94 PHPUnit tests today) inside warden — should stay green.

## Related topics

- **[Architecture of Hyvä Admin Theme Next](architecture.md)** — how AutoUiComponentPlugin fits into the Magento layout generator pipeline.
- **[Rendering admin grids](grids.md)** — the ListGrid block that mirrors FormRenderer for listing UI components.
- **[Troubleshooting Hyvä Admin Theme Next](troubleshooting.md)** — common form rendering issues and their fixes.
- **[Legacy admin compatibility](legacy-compatibility.md)** — fallback routes and the legacy JS global shim.
