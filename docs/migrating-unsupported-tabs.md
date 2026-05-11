# Migrating unsupported tabs

How to replace a stub tab (marked "Unsupported" in the side nav) with a real Hyvä-themed implementation on a tabbed form page.

## Context

Tabbed UI components like `customer_form` declare two kinds of children:

- **Fieldsets** — render inline via `FormRenderer` (already supported).
- **`<htmlContent>` wrappers** — point at legacy PHP blocks that depend on RequireJS/KnockoutJS (stripped by the reset theme). `TolerantUiComponentFactory` silently drops these, so `ComponentResolver` walks the merged UI XML config to discover them and renders each through `TabOverrideRenderer`.

Each unsupported tab is its own small migration. There is one config surface for all of them: the unified `tab_overrides` argument on the parent form's `FormRenderer` block in layout XML. No per-tab `customer_index_<tab>.xml` layout file is created; no per-tab block class is written. Each tab is a single `<item>` in `tab_overrides` plus (optionally) a Tailwind PHTML override at the wrapped block's existing template path. Most tabs do not even need that — auto-derivation (ADR-0002 Phases 1–3) synthesises the `{ type: 'block', block_class, children }` entry from the merged config when no explicit override is configured.

### Top-level vs nested htmlContent

Stubs are categorised by `placement`:

- **`'top-level'`** — declared as a direct child of the form. Renders as a standalone tab/section (its own entry in the side-nav for tabbed forms). All customer_form tabs use this shape.
- **`'in:<parentFieldsetName>'`** — declared inside a `<fieldset>` or `<container>`. Folds into the parent fieldset's `children` list as a `tab_provider` entry, rendering inline within the fieldset. sales_rule_form's `conditions/conditions_apply_to/html_content` and `actions/actions_apply_to/html_content` are the canonical examples.

Both shapes flow through the same `TabOverrideRenderer::renderHtmlContentStubInline()` path. Hand-authored `tab_overrides` for nested stubs use the **compound override key** shape `<parentFieldsetName>.<stubName>` to disambiguate sibling fieldsets that share a literal stub name (e.g., `conditions.html_content` vs `actions.html_content`). Bare-name keys still work as a fallback for top-level stubs.

### Declared block children (`child_blocks`)

When the htmlContent's wrapped block declares a `<block><block/></block>` child graph in the merged XML (Cart Price Rule's `Coupons` wrapping `Coupons\Form` + `Coupons\Grid` is the canonical case), the resolver captures the descriptors as `child_blocks` on the stub. `TabOverrideRenderer` synthesises a `children` map on the auto-derived override, keyed by descriptor `name` (or class-basename fallback). The existing `renderOverride()` `setChild()` loop attaches them automatically — no hand-authored `children` entry is needed. A child whose class fails to instantiate is logged at debug level and skipped; the parent renders without it.

## Decision tree

For each unsupported tab, pick a handler shape:

```
Is the tab backed by a UI-component listing (*_listing / *_grid)
whose data provider honours a customer-id-style request param?
  └─ YES → use `type: "listing"` (instantiates ListGrid)
  └─ NO  → use `type: "block"` (instantiates a vendor/legacy block,
            optionally swaps to a Tailwind template,
            optionally attaches children, optionally passes data
            with `{paramName}` placeholders, automatic registry
            seeding of `current_customer_id` for legacy
            `_prepareCollection()` lookups)
```

In practice, almost every customer-edit tab uses the block handler — `sales_order_grid`'s generic data provider silently ignores `customer_id`, so Orders is dispatched against the legacy `Customer\…\Tab\Orders` block (a `Widget\Grid\Extended` filtered by the registry's `current_customer_id`) rather than the listing namespace. The listing handler stays available for tabs whose listing data provider does honour the scope param.

## The unified `tab_overrides` argument

`FormRenderer` accepts a `tab_overrides` layout argument on the form block (e.g. `customer_form` in `Magento_Customer/layout/customer_index_edit.xml`). Entries are keyed by tab name (the `name` attribute on the `<htmlContent>` or unsupported `<fieldset>` child in the merged UI-component XML). Each entry's `type` field selects the handler shape — `block` (default) or `listing`. If a configured handler throws or returns empty HTML, the tab keeps its `listing_stub` type and the safety-net "Unsupported" placeholder still renders.

```xml
<referenceBlock name="customer_form">
    <arguments>
        <argument name="tab_overrides" xsi:type="array">
            <!-- Block handler: dispatch a vendor block, optional Tailwind
                 template, optional `{id}` placeholder in `data`, optional
                 child blocks attached via setChild() for parent templates
                 that delegate to getChildHtml($alias). -->
            <item name="reviews_content" xsi:type="array">
                <item name="type" xsi:type="string">block</item>
                <item name="block_class" xsi:type="string">Magento\Review\Block\Adminhtml\Edit\Tab\Reviews</item>
                <item name="template" xsi:type="string">Magento_Review::admin/edit/tab/reviews.phtml</item>
                <item name="data" xsi:type="array">
                    <item name="customer_id" xsi:type="string">{id}</item>
                </item>
            </item>

            <!-- Listing handler: instantiate ListGrid with a UI-component
                 listing namespace and optional request_params. -->
            <item name="some_grid_tab" xsi:type="array">
                <item name="type" xsi:type="string">listing</item>
                <item name="namespace" xsi:type="string">some_listing_namespace</item>
                <item name="request_params" xsi:type="array">
                    <item name="customer_id" xsi:type="string">{id}</item>
                </item>
            </item>
        </argument>
    </arguments>
</referenceBlock>
```

### Block-handler keys

- `block_class` *(required)* — FQCN of the block to instantiate via `$this->getLayout()->createBlock()`. Programmatic creation sidesteps a known Hyvä layout-handle duplication gotcha with inline-named blocks.
- `template` *(optional)* — template path applied via `setTemplate()`. A Tailwind PHTML override at the vendor block's existing template path (e.g. `Magento_Customer::tab/orders.phtml`) is auto-discovered by Magento's standard theme-template fallback — no layout XML wiring needed for the override file itself.
- `data` *(optional)* — `key => value` pairs applied via `setData()` before render. Values support `{paramName}` placeholders that resolve from the current request (`{id}` resolves to the URL `id` param).
- `arguments` *(optional)* — same shape and placeholder semantics as `data`; kept distinct so vendor blocks that read explicit `arguments` keys remain compatible.
- `children` *(optional)* — nested block definitions following the same shape; each child is instantiated via `getLayout()->createBlock()` and attached to the parent via `setChild($alias, $childBlock)`. Use this when the parent template delegates to `getChildHtml($alias)`.

### Listing-handler keys

- `namespace` *(required)* — UI-component listing namespace (e.g. `sales_order_grid`).
- `request_params` *(optional)* — extra request params forwarded into the listing's data provider, with the same `{paramName}` placeholder resolution.

### Registry seeding

Block-handler entries seed `current_customer_id` in the core registry from the request `id` for the duration of the render via `FormRenderer::seedCurrentCustomerRegistry()`, so legacy tab blocks (`Customer\…\Tab\Cart`, `Customer\…\Tab\Orders`, `Newsletter\Grid`, etc.) that read it inside `_prepareCollection()` see the right scope. Seeding is conservative — only when the key is currently null — and a try/finally restorer unregisters it after render. Mirrors what `Magento\Customer\Controller\Adminhtml\Index::initCurrentCustomer()` does for the legacy AJAX path.

## Tab categories

Categories below describe the data shape behind a tab. All three categories use the same `tab_overrides` mechanism — only the handler config differs.

### A. Listing/grid tabs

Wrap a Magento UI listing component or a legacy `Widget\Grid\Extended` block. Examples: `Addresses` → `customer_address_listing`, `Orders` → `Customer\…\Tab\Orders` (filtered `sales_order_grid_data_source`), `Shopping cart` → `Customer\…\Tab\Cart`, `Product Reviews` → `Review\…\Edit\Tab\Reviews`, `Wish List` → TBD.

**Recipe:**

1. Identify the wrapped block FQCN inside the `<htmlContent>` element.
2. Decide between `type: "listing"` (UI-component listing whose data provider honours the customer-id param) and `type: "block"` (any legacy `Widget\Grid\Extended` whose `_prepareCollection()` reads the registry's `current_customer_id`). For Magento core grids that don't honour the listing's `request_params`, use `type: "block"`.
3. Add a Tailwind PHTML override at the wrapped block's existing template path if the vendor template emits RequireJS-bound JS. Iterate `$block->getCollection()` directly.
4. Splice the entry into `tab_overrides` on `customer_form` (or the parent form's namespace).
5. Confirm the tab is removed from `fallbackRoutes` if there was a dedicated route for it (most legacy customer tabs are not in the list).

### B. Form tabs

Wrap a small admin form rendered server-side via `Magento\Framework\Data\Form`. Example: `Newsletter` (subscription form).

**Recipe:**

1. Identify the wrapped block FQCN (e.g. `Magento\Customer\Block\Adminhtml\Edit\Tab\Newsletter`).
2. Add a `type: "block"` entry with `block_class` set to the wrapped block. Add `template` if a Tailwind override is desired.
3. If the form needs an associated grid (Newsletter has a history grid), declare it under `children` with its own `block_class` / `template` so the parent template's `$block->getChildHtml('grid')` resolves.
4. Submit round-trips through the existing customer-save endpoint — no extra wiring needed when the form is a child of `customer_form`.

### C. Read-only view tabs

Wrap a server-rendered PHP block that displays plain data (no grid, no form). Examples: `Customer View` (`Magento\Customer\Block\Adminhtml\Edit\Tab\View` with template `Magento_Customer::tab/view.phtml` and a `PersonalInfo` child), `Billing Agreements` for customers with no agreements.

**Recipe:**

1. Override the block's template at `<theme>/Magento_<Module>/templates/tab/<name>.phtml`, keeping the `$block->getSomething()` calls and rewriting the markup with Tailwind classes (and Alpine where interactivity is required).
2. Add a `type: "block"` entry with `block_class` and `template`.
3. If the parent template only outputs `getChildHtml()`, declare the required child blocks under `children`; otherwise the override may render empty and the tab can appear hidden.

## When to render as inline content vs. a separate page

Most unsupported tabs in legacy Magento are loaded inline inside the customer edit page via `<uiComponent>` layout blocks. Keep that behaviour — render the migrated block inside the tab panel via `tab_overrides`. A separate page/layout (like `customer_index_orders.xml`) is only needed when the tab targets its own admin route (rare; usually only for deep-link "go to full grid" buttons).

## Deep-linking to a tab for verification

`Magento_Ui::form/edit.phtml` honours a `?tab=<section_name>` query parameter as the initial-tab selector. This is useful for browser-verifying a single tab in isolation (e.g. `?tab=newsletter_content`) and for sharing reproducible URLs in tickets.

## Testing checklist

For each migrated tab:

- [ ] Tab renders inline (no AJAX indicator, no "Unsupported" badge).
- [ ] All data originally rendered by the legacy block is present.
- [ ] Links/buttons inside the tab route to Hyvä-migrated pages where possible; legacy admin pages where not.
- [ ] Form submits (category B) round-trip through the original controller.
- [ ] No RequireJS/KO errors in the browser console (or, if the tab inherits a legacy `Widget\Grid\Extended` template, document the residual `require is not defined` errors as known and non-blocking).
- [ ] Works against a customer with realistic data (multiple orders, newsletter subscription toggled, wishlist populated, etc.).

## Related topics

- **[Adding and customising admin forms](forms.md)** — full FormRenderer reference, `tab_overrides` shape, registry seeding details.
- **[Migration status](migration-status.md)** — which forms and tabs are migrated; remaining targets.
- **[ADR-0002 — Auto-discovery of tab providers](adr/0002-auto-tab-provider-discovery.md)** — design for the unshipped extension that would obviate hand-authored `tab_overrides`.
