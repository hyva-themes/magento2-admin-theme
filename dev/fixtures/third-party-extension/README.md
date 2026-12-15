# Third-party extension fixture

`ClaudeTmp_Extension` is a module and `ClaudeTmp/admin` is an admin child theme. They are written the way a typical
Marketplace extension targets the stock admin, with no Hyvä code. Use them to check that such an extension keeps
working with Hyvä Admin, either natively or through an automatic fallback, and that a broken part takes down only
its own page or section. They were last run against Magento Open Source 2.4.9 in developer mode.

## Install on a test site

    cp -R app/code/ClaudeTmp <site>/app/code/
    cp -R app/design/adminhtml/ClaudeTmp <site>/app/design/adminhtml/
    bin/magento module:enable ClaudeTmp_Extension && bin/magento setup:upgrade

The module adds:

- fields to the product form (one with a custom JS component), the category form, the CMS page form, the customer
  form (a customer attribute), and a config section with a frontend model and a backend model;
- a product grid column, filter, mass action and row actions;
- an order grid column, an order view tab, an AJAX order tab (its `getClass()` returns `ajax only`), an `order_additional_info` block, and a view toolbar
  button that only opens a page;
- a plain-markup notice beside New Shipment's submit button (`submit_before`), which the native page prints in place,
  and a warning with a self-contained inline script (like Mollie's partial shipment warning) that hides it until a
  quantity changes, which the native page also prints in place and allows by the hash of the script's text;
- its own listing and form (a menu item under Content > Elements, ACL `ClaudeTmp_Extension::items`, delete with confirm, mass delete);
- plugins and observers on product save and order save.

To try the child theme, run `bin/magento config:set admin/hyva_admin/theme ClaudeTmp/admin`. It adds `rounded-none`
to `button.primary` and overrides `brand.phtml`, which adds the `data-claude-tmp-brand` marker.

## Broken parts

Switch these on one at a time with `bin/magento config:set claude_tmp/broken/<part> 1`:

| Part | Fault |
| --- | --- |
| `template` | the info block template throws |
| `data_provider` | the item listing data provider throws |
| `save_plugin` | the product save observer throws |
| `warning` | a template reads an undefined array key |
| `js_field` | the product field's custom JS component throws when it loads |
| `unknown_component` | the product field names a JS component that does not exist |
| `ajax_tab` | the AJAX order tab's controller throws |
| `submit_script` | New Shipment gets a block whose inline script needs RequireJS beside the submit button, so that page keeps Magento's original (reason `document-submit-block-unsupported`, `needs: script-runtime`, `detail: require`) |

For each file in `parts/broken/`, replace the file of the same name in the module, or in the child theme for
`hyva_admin_styles.unknown.xml`, then clean the layout and config caches:

| File | Fault |
| --- | --- |
| `claude_tmp_item_listing.invalid.xml` | invalid XML in the module's listing |
| `product_listing.missing-class.xml` | a product grid column whose class does not exist |
| `hyva_admin_order_view.xml` | a `move` of a block that does not exist |
| `hyva_admin_styles.unknown.xml` | a style override for a name that does not exist |

## Provider values without a field

`bin/magento config:set claude_tmp/parts/provider_only 1` makes the module add values to the form data of the product,
category, customer, CMS page and CMS block forms without a visible field: a hidden field, an invisible
(`visible=false`) product field, a scalar, a nested array, a list, `true`, `false`, a number, a decimal, an empty string,
an empty array and `null`, under the record's own scope (`product[...]`, `customer[...]`) and at the top level. Magento's
form posts all of them except `null` and the empty array. Compare the save POST with Hyvä Admin off and on.

The `claude_tmp_native` config section has a visible text field and a `type="hidden"` field with a backend model
(it stores the value in upper case). Set `claude_tmp_native/general/hidden_value` with `config:set`, save the section
from the admin, and check that the value is kept.

## Remove

    bin/magento module:disable ClaudeTmp_Extension
    rm -rf app/code/ClaudeTmp app/design/adminhtml/ClaudeTmp generated/code/ClaudeTmp

Then delete these:

- the `claude_tmp_extension_*` tables;
- the `claude_tmp/*` and `claude_tmp_native/*` rows in `core_config_data`;
- the `claude_tmp_note` customer attribute;
- the `ClaudeTmp/admin` row in `theme`;
- the `ClaudeTmp_Extension` row in `setup_module`, if there is one.
