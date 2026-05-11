# Migration status

Tracks which Magento admin forms have been migrated to the Hyvä `FormRenderer` pipeline and which still fall back to the default Magento/backend theme.

## Forms using the generic FormRenderer

These forms are migrated to `Hyva\AdminThemeNext\Block\Adminhtml\Form\FormRenderer` with shared Alpine.js + Tailwind templates.

| UI component | Layout overrides | Status |
|---|---|---|
| `cms_block_form` | `Magento_Cms/layout/cms_block_edit.xml`, `cms_block_new.xml` | Done |
| `cms_page_form` | `Magento_Cms/layout/cms_page_edit.xml`, `cms_page_new.xml` | Done |
| `category_form` | `Magento_Catalog/layout/catalog_category_edit.xml`, `catalog_category_add.xml` | Done |
| `search_synonyms_form` | `Magento_Search/layout/search_synonyms_edit.xml` | Done |
| `design_config_form` | `Magento_Theme/layout/theme_design_config_edit.xml` | Done |
| `customer_form` | `Magento_Customer/layout/customer_index_edit.xml` | Done |
| `catalog_rule_form` | `Magento_CatalogRule/layout/catalog_rule_promo_catalog_edit.xml` | Done — Conditions tree rendered via Hyvä Alpine widget (`Hyva\AdminThemeNext\Block\Adminhtml\Rule\Conditions`) replacing the legacy Prototype `varienRulesForm`. Toolbar surfaces Save / Back / Reset / Save and Apply / Save and Continue Edit. |
| `sales_rule_form` | `Magento_SalesRule/layout/sales_rule_promo_quote_edit.xml` | Done — Conditions and Actions trees both render via the Hyvä Alpine widget, parameterised by `tree_source` (`'conditions'` | `'actions'`) on a single `Hyva\AdminThemeNext\Block\Adminhtml\Rule\Conditions` block class. Labels and Manage Coupon Codes tabs render via auto-derive (ADR-0002 Phases 2 + 3 + the declared `child_blocks` pathway for `Coupons\Form` + `Coupons\Grid`). One residual gap: `use_auto_generation` checkbox on Rule Information renders as an empty cell — diagnosis pending browser-driven repro. |

Auto-discovery (see [ADR-0001](adr/0001-auto-form-discovery.md)) means most additional `*_form` UI components render through `FormRenderer` automatically with no per-form layout XML.

## Forms not yet migrated

These forms currently fall back to the default Magento admin theme or have no Hyvä override. Ordered by complexity / priority.

### Medium complexity

| UI component | Layout files | Notes |
|---|---|---|
| `customer_address_form` | `customer_address_edit.xml` | Nested within customer edit. |
| `inventory_source_form` | `inventory_source_edit.xml` | Extended by inventory-catalog, in-store-pickup modules. |
| `inventory_stock_form` | `inventory_stock_edit.xml` | Extended by inventory-catalog, inventory-sales modules. |
| `new_category_form` | `catalog_category_create.xml` | Quick category creation form. |
| `product_attribute_add_form` | `catalog_product_attribute_edit_form.xml` | Extended by swatches, layered-navigation, page-builder. |

### High complexity (defer)

| UI component | Layout files | Notes |
|---|---|---|
| `product_form` | `catalog_product_form.xml` | Most complex form. Extended by 7+ modules (configurable-product, inventory, product-video, etc.). |
| `catalog_product_set_edit` | Attribute set editor | Not a standard uiComponent form. |

### Specialty (low priority)

| UI component | Layout files | Notes |
|---|---|---|
| `bulk_details_form` | `bulk_bulk_details.xml` | Async operations / bulk actions detail view. |
| `tfa_edit_user_form` | `adminhtml_user_edit.xml` | Two-factor auth settings on user edit. |
| `inventory_shipping_source_selection_form` | `inventoryshipping_sourceselection_index.xml` | Source selection during shipment. |

### Out of scope

Page Builder forms (30+) are internal editor forms, not standard admin pages.

## Fallback routes

Action names listed in [`etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml) fall back to the default `Magento/backend` theme. As forms are migrated, their entries should be **removed** from this list.

```
catalog_product_edit
catalog_product_new
sales_rule_promo_quote_edit
sales_rule_promo_quote_new
catalog_product_set_edit
```

## Internal architecture

The `FormRenderer` / `ListGrid` blocks delegate UI-component reading to a request-agnostic `ComponentResolver` module that returns `ResolvedForm` / `ResolvedListing` value objects. Sibling extractions (`TabOverrideRenderer`, `LayoutHandlePrefixer`) round out the seam. As of 2026-05-07 the form-side migration onto `ComponentResolver` is complete (Slices A, B, C). See [ADR-0003 — `ComponentResolver`](adr/0003-component-resolver.md) for the seam contract and [ADR-0004 — `TabOverrideRenderer`](adr/0004-tab-override-renderer.md) for the request-aware sibling.

## Outstanding follow-ups

- **`use_auto_generation` empty-cell render on Cart Price Rule Rule Information** — the checkbox renders without its label. Diagnosis pending browser-driven repro to identify whether the symptom originates from Hyvä's label-resolution path or its handling of vendor `switcherConfig` declarations. The `sales_rule_promo_quote_edit.xml` layout deliberately leaves `use_auto_generation` untouched so the eventual fix lands cleanly.

## Related topics

- **[Adding and customising admin forms](forms.md)** — FormRenderer wiring and the `<referenceBlock>` override pattern.
- **[Migrating unsupported tabs](migrating-unsupported-tabs.md)** — recipe for replacing "Unsupported" stub tabs.
- **[ADR-0001 — Auto-discovery of admin form UI components](adr/0001-auto-form-discovery.md)**
- **[ADR-0002 — Auto-discovery of tab providers](adr/0002-auto-tab-provider-discovery.md)**
- **[ADR-0003 — `ComponentResolver`](adr/0003-component-resolver.md)**
- **[ADR-0004 — `TabOverrideRenderer`](adr/0004-tab-override-renderer.md)**
