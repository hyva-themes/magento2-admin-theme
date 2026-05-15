# Legacy POST-body fixtures for FormSerialiser

Reference shapes for the legacy save-controller request bodies the Hyvä
`FormSerialiser` must reproduce. Each fixture has two paired files:

| File | Purpose |
|---|---|
| `<form>.config.json`  | Resolved fieldset + field config the FormRenderer would feed the serialiser (subset — only fields whose shape is asserted by tests). |
| `<form>.state.json`   | Alpine form-state snapshot for the same fields. |
| `<form>.expected.json` | List of `{name, value}` (or `{name, type: 'file_marker'}`) entries the serialiser must produce, in any order. |

## How each fixture was captured

### `product_save_tier_price_and_file.expected.json`

Derived from `Magento\Catalog\Controller\Adminhtml\Product\Save` and the
matching UI-component XML (`Magento_Catalog::view/adminhtml/ui_component/product_form.xml`).
The controller reads `$this->getRequest()->getPostValue('product')` and
expects:

- Scalar fields: `product[name]`, `product[sku]`, `product[price]`,
  `product[weight]`, `product[status]`, `product[visibility]`,
  `product[tax_class_id]`, `product[attribute_set_id]`, `product[type_id]`.
- Quantity nested under stock-status group:
  `product[quantity_and_stock_status][qty]`,
  `product[quantity_and_stock_status][is_in_stock]`.
- Tier price collection: `product[tier_price][0][website_id]`,
  `product[tier_price][0][customer_group_id]`,
  `product[tier_price][0][value]`,
  `product[tier_price][0][price_qty]`, etc., one set per row.
- Media gallery image: `image` posts as a multipart file part under the
  `Magento\Catalog\Controller\Adminhtml\Product\Gallery\Upload` style.

The live HTML on the Hyvä-rendered product 1 confirmed these scalar names
(`product[name]`, `product[sku]`, `product[price]`,
`product[quantity_and_stock_status][qty]`, `product[weight]`) during probe
on 2026-05-12. The nested tier_price shape comes from
`Magento\Catalog\Model\Product\Type\Price::setTierPrices` which iterates
`$product->getData('tier_price')` as an indexed array of associative arrays.

### `customer_save.expected.json`

Derived from the live HTML of the Hyvä-rendered customer edit form
(`customer_form` UI component). Scope is `customer[…]` — captured by
loading `/admin/customer/index/edit/id/1/` and listing every form input
`name` attribute.

### `catalog_rule_save.expected.json`

Derived from `Magento\CatalogRule\Controller\Adminhtml\Promo\Catalog\Save`
which reads `$this->getRequest()->getPost()` and unwraps `'rule'` scope.
Scalar fields: `name`, `description`, `is_active`, `website_ids[]`,
`customer_group_ids[]`, `from_date`, `to_date`, `sort_order`,
`simple_action`, `discount_amount`, `stop_rules_processing`. Conditions
are serialised by the legacy Prototype rules widget into
`rule[conditions]` and `rule[actions]` opaque-string blobs — the Hyvä
rule-tree Alpine block (`Hyva\AdminThemeNext\Block\Adminhtml\Rule\Conditions`)
already produces the right shape via hidden inputs, so the serialiser only
asserts the scalar fields.

## Capture method note

The first-pass approach was to capture POST bodies via Playwright MCP
against the legacy admin form (theme-switched to `Magento/backend`). That
attempt was blocked by the Magento admin session pinging back between
unrelated edit pages after the first save click (see issue 03 comments).
Falling back to the documented-shape approach: each fixture is grounded in
either (a) vendor source code that reads the POST array, or (b) live
`<input name>` attributes captured from the rendered form.
