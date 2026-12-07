# Compatibility playbook

How to make a first-party or third-party Magento admin page work in Hyvä Admin with the least code. Read this before adding anything to a compatibility module.

Related guides: [architecture](architecture.md) explains how a request is routed. [Form extensions](form-extensions.md) documents each form extension point in detail. [Compatibility modules](../src/AdminShell/docs/compatibility-modules.md) covers grid cells and owning a route.

## The rules

1. **Automate first.** If the translation layer can build a page from Magento's own layout and UI component XML, the compatibility module contains nothing for that page.
2. **Target the blocker, not the page.** When translation stops, describe the one field or control that stopped it. Do not rebuild the form or grid.
3. **Prefer `di.xml` over PHP, and PHP over `.phtml`.** A declaration is cheaper to maintain across upgrades than code, and code is cheaper than a copied template.
4. **Fail closed.** Anything the translation layer does not understand keeps the complete original Magento page. A page is never half translated, and a field is never silently dropped.
5. **Magento stays in charge of data.** Providers, ACL checks, field names, validation on the server and the save controller are never replaced.
6. **Hand-built pages are allowed** when a workflow cannot be expressed through Magento's configuration. They are the exception and must be justified in the module.

## How a page is chosen

For every admin page, in this order:

| Order | Condition | Result |
| --- | --- | --- |
| 1 | A compatibility module owns the route or the UI component | That module's page |
| 2 | The translation layer can build the grid or form | Native page from Magento's configuration |
| 3 | Neither | The original Magento page in the compatibility shell |

A module can also ask for step 3 explicitly with `useOriginal` (see below).

## The working loop

```text
probe the page ──> native? ──yes──> done
      ^               │no
      │               v
      │        read fallback_reasons: which control, which code
      │               │
      │               v
      └──── add the smallest declaration that describes that control
```

Run the probe from the Magento root inside the PHP container. The paths in this guide assume the package is checked out at `local-src/magento2-admin-theme`:

```bash
php local-src/magento2-admin-theme/dev/architecture-prototype/probe.php hyva_linkedproducts/group/edit group_id=1
```

The first argument is `frontName/controller/action` as it appears in the admin URL. The output names what rendered, the `hyva_*` layout handles that applied, and each fallback reason with the control and its JavaScript component. It signs in as the account in `.compat-demo-admin` and sends one GET, so it changes nothing.

Before adding a declaration, test the opposite: **delete the existing one and probe**. Registrations written for the older "build it manually" approach are often unnecessary now. The Linked Products grid lost all of its DI this way and renders the same.

## What is automatic

Nothing has to be written for these.

| Area | What the translation layer derives from Magento |
| --- | --- |
| Grids | Columns, labels, sort order, filters, search, paging, bookmarks, row actions, mass actions, toolbar buttons, ACL |
| Form fields | `input`, `hidden`, `textarea`, `select`, `multiselect`, `checkbox`, date and time, with labels, notices, options, sort order, `required-entry` and text length rules |
| Fields added by other modules | Any supported field merged into the same UI component XML |
| Toolbar | Back, Save, Save and Continue, Delete, from the form's button providers |
| Provider values with no field | Carried as hidden inputs so the save controller receives what Magento's form would send |
| "New" pages | A `new` action that forwards to `edit` in the same controller |
| Linked-record picker | A fieldset with a button, a modal holding one `insertListing`, and one `dynamicRows` grid fed by it. Product listings only |
| Picker request parameters | The `imports` and `exports` pairs on the `insertListing`, read live from the form |
| JavaScript changes | Mixins and `map` replacements in every `requirejs-config.js` are detected. An unknown one that touches the form keeps it on Magento |
| Neighbouring blocks | Plain text blocks around the component keep their Magento position |

A form is only translated when it has the stock shape: the `Magento\Ui\Component\Form` class, the `templates/form/default` or `collapsible` template, the stock form and provider JavaScript, a numeric record id in the request, and a save controller with an ACL resource the user holds.

## Where each kind of change goes

Pick the first row that fits. Everything in the "Declare on" column is a DI type in `etc/adminhtml/di.xml`.

| You need to | Use | Declare on |
| --- | --- | --- |
| Change how a translated grid or form looks, add a block, script or style | `view/adminhtml/layout/hyva_<ui_component_name>.xml` | layout file only |
| Say a custom JavaScript component behaves like a stock one | `controls` with `as` | `Model\Form\Compatibility` |
| Drop a display-only control the native page does not need | `controls` with `ignore` | `Model\Form\Compatibility` |
| Accept a RequireJS mixin you have checked | `compatibleMixins` | `Model\Form\Compatibility` |
| Keep a form, field or component on Magento | `useOriginal` | `Model\Form\Compatibility` |
| Map a client validation rule to a native constraint | `validators` or `fieldValidators` | `Model\Form\FieldExtensions` |
| Render a custom field component with your own small template | `renderers` or `elementTemplates` | `Model\Form\FieldExtensions` |
| Turn a structured provider value into a native display | `valueAdapters` | `Model\Form\FieldExtensions` |
| Allow a known block beside a form | `formBlocks` | `Model\Ui\LayoutPresentation` |
| Give the ACL of a controller that computes it in `_isAllowed()` | `dynamicResources` | `Model\Grid\PreparedAdminAction` |
| Register a product-form section that follows the related-products pattern | `linkModes` and `sectionTranslators` | `Model\Product\CollectionTranslator`, `Model\Product\FormFields` |
| Render one grid cell differently | `cells`, `textAdapters` | `Model\Grid\ListingColumns` |
| Own one fieldset whose behaviour no stock pattern covers | `sections` with a `FormSectionInterface` class | `Model\Form\Compatibility` |
| Own an entire route | `routes` | `Hyva\AdminFoundation\Model\Routing\RouteRegistry` |

All type names above are under `Hyva\AdminCompatibility\` unless written in full. The last two rows are the escape hatch. Use them only after the rows above them have been ruled out, and say why in a comment next to the registration.

### Layout file names

Use `hyva_<name>.xml`:

- `hyva_<ui_component_name>.xml` applies when that grid or form renders natively, wherever it appears. Example: `hyva_hyva_form_listing.xml`.
- `hyva_<action_handle>.xml` applies to one route. Example: `hyva_hyva_storecredit_balance_manage.xml`.

Do not create `hyva_admin_native_*.xml` files. A component named like an action handle shares the same file: `hyva_sales_order_grid.xml` reaches both the `sales_order_grid` component and the `sales/order/grid` action.

### Describing a control

```xml
<type name="Hyva\AdminCompatibility\Model\Form\Compatibility">
    <arguments>
        <argument name="controls" xsi:type="array">
            <item name="Vendor_Items/js/form/member-rows" xsi:type="array">
                <item name="as" xsi:type="string">Magento_Ui/js/dynamic-rows/dynamic-rows-grid</item>
                <item name="options" xsi:type="array">
                    <item name="empty" xsi:type="string" translate="true">No members yet.</item>
                </item>
            </item>
            <item name="Vendor_Items/js/form/member-banner" xsi:type="array">
                <item name="ignore" xsi:type="boolean">true</item>
            </item>
        </argument>
    </arguments>
</type>
```

The key is the AMD component id the fallback reason reports as `javascript`. `as` is a claim that the native control behaves the same for the merchant, so check the component's source before writing it. Put a one-line comment above each entry saying what the component adds over stock.

## Fallback reasons

| Code | Meaning | Usual fix |
| --- | --- | --- |
| `form-control-unsupported` | A control inside a picker fieldset is not stock | `controls` entry for the reported `javascript` |
| `form-controls-unsupported` | A fieldset or field has a shape the field translator rejects | Check for `imports`, `links`, `listens`, a nested fieldset with its own `dataScope`, other nested containers; consider a section |
| `form-field-renderer-unsupported` | Custom field component or element template | `renderers`, `elementTemplates` or `valueAdapters` |
| `form-field-validator-unsupported` | Unknown or combined validation rule, named in `rule` | `validators` or `fieldValidators` |
| `form-section-unsupported` | A registered section declined, or its template is missing | Fix the section class |
| `form-javascript-mixin` | Unknown mixin on a module the form uses | Review it, then `compatibleMixins`, or translate its behaviour |
| `form-javascript-replaced` | A `map` entry replaces a module the form uses | As above, keyed by the replacement module |
| `form-javascript-config-unreadable` | A `requirejs-config.js` builds its mixins dynamically | Make the config a plain literal, or keep the form on Magento |
| `form-original-requested` | A `useOriginal` entry matched | Remove the entry once translated |
| `form-component-unsupported` | Not the stock form class, template or JavaScript | Usually needs a route or stays on fallback |
| `form-data-provider-unsupported` | Provider config has extra keys or a `validate_url` | Stays on fallback |
| `form-controller-unsupported` | No ACL resource found for the save URL, or the user lacks it | `dynamicResources`; read-only users get the original form |
| `form-request-unsupported` | Extra route or query parameters | Stays on fallback |
| `form-toolbar-unsupported` | A button the toolbar translator cannot map | Check the button's `on_click` |
| `form-payload-unsupported` | Provider record has a non-scalar value no field or section owns | A section or picker must claim that record key |
| `form.discovery.layout_companions` | An unknown block sits beside the form | `formBlocks` |
| `grid.discovery.forwarded_request` | Forwarded request other than `new` to `edit` | Stays on fallback |
| `form.discovery.legacy_form` | A `new` page forwards to an `edit` page whose layout names no form container: the controller adds its PHP form blocks itself | Declare the page in `LegacyFormExtensions` `pages` (see [Discovered PHP forms](form-extensions.md#discovered-php-forms)) |
| `form.legacy.container` | No `Widget\Form\Container` in `content`, or it is not the declared class, or it changes the container template or its rendering methods | Stays on fallback |
| `form.legacy.layout` | The page's layout has a node the translator does not read (a script in `head`, a changed block, an argument), or a page layout other than `admin-1column` / `admin-2columns-left` | Stays on fallback, or `ignoredBlocks` for a display-only block |
| `form.legacy.layout_companions` | A block beside the container or tabs, such as a store switcher or a JavaScript block, named in `block`, that no `companions` or `pageCompanions` entry declares, or that its adapter does not recognise | `ignoredBlocks` if it only displays; `pageCompanions` with `ignore` if it is harmless on that page; otherwise a companion adapter |
| `form.legacy.original_requested` | A `useOriginal` entry matched the action or container class | Remove the entry once translated |
| `form.legacy.container_children` | The container has children other than its `form` block | Stays on fallback |
| `form.legacy.container_script` | The container prints form scripts or init scripts | A `scripts` entry for the container class when a native behaviour replaces what the script does; otherwise stays on fallback |
| `form.legacy.form` | The `form` block is not a stock `Widget\Form` with `widget/form.phtml`, or its form does not post to an action itself | Stays on fallback |
| `form.legacy.form_children` / `form.legacy.dependence` | The form block has child blocks; `dependence` when the child shows and hides fields | `ignoredBlocks` for a display-only child; dependences stay on fallback |
| `form.legacy.tabs` | The `left` block is not a stock `Widget\Tabs`, targets another form, or has a child that is not a tab | Stays on fallback |
| `form.legacy.tab_ajax` | A visible tab loads its content by URL or AJAX | Stays on fallback |
| `form.legacy.tab_content` | A visible tab is not a stock form block, or its content cannot be matched to the form block that rendered it (such as rule conditions) | A `tabs` adapter for the tab class, or a `renderers` entry for a rendering method that only adds markup the native form does not need |
| `form.legacy.tab_hidden` | A tab Magento hides still holds fields | Stays on fallback |
| `form.legacy.element_type` / `element_renderer` | An element class or renderer that is not Magento's, named in `class` | `elements` entry with `as`, or an adapter |
| `form.legacy.element_upload` / `element_editor` / `element_date` | A file input, a read-only image, an enabled WYSIWYG editor, or a date with limits or an unknown format | Stays on fallback |
| `form.legacy.element_html` / `element_script` / `element_style` | Markup before or after an element, markup other than plain links in its note, an inline script attribute no companion declares, or a style that hides it | A companion whose `scripts()` names the exact script, when its behaviour is native; otherwise stays on fallback |
| `form.legacy.element_name` / `element_value` / `element_options` | A name the native form cannot post unchanged (also used for a duplicate), a value it cannot hold, or unreadable options | Stays on fallback |
| `form.legacy.element_ignored` / `element_adapter` | An `ignore` declaration on an element that posts a value, or an adapter that returned unusable fields | Fix the declaration |
| `form.legacy.validator` | A validation class with no native rule, named in `rule` | A `validators` entry in `FieldExtensions` for that one rule |
| `form.legacy.fieldset` | A fieldset with its own renderer, header bar, comment or extra markup | Stays on fallback |
| `form.legacy.button` | A container button other than back, reset, delete (posting), save, save and continue, or a link the user may open | Stays on fallback |
| `form.legacy.controller` / `validation_url` | No ACL resource found for the form action or the container's validation URL, or the user lacks it | Read-only users get the original form |
| `form.legacy.empty` | The form has no visible field | Stays on fallback |
| `form.legacy.preparation_failed` | Preparing the blocks threw; the exception is in the debug log | Fix the error or stay on fallback |
| `rma.layout` / `rma.container` / `rma.tabs` / `rma.general` / `rma.form` / `rma.shipping` / `rma.chooseorder.layout` | A Returns layout has a block, template, tab or form element the Returns pages do not read | Stays on fallback |
| `rma.items` / `rma.items.columns` / `rma.new.columns` / `rma.new.order_columns` / `rma.new.fields` | A Returns item grid has a column or line field other than Magento's, or a field with validation the native page does not apply | Stays on fallback |
| `rma.button` | A Returns toolbar button other than the stock location, confirmed Close and form submits, or one another block adds | Stays on fallback |
| `rma.items.attributes` | Admin-defined Return item attributes, which Magento edits in its Details popup | Stays on fallback |
| `rma.new.item` / `rma.items.cell` | An order item or Return item cell printed in a shape the translation does not read, such as a bundle shipped separately | Stays on fallback |
| `rma.chooseorder.parameters` / `rma.chooseorder.grid` | The order picker has extra request parameters, or its grid cannot be translated | Stays on fallback |
| `rma.preparation_failed` | Preparing the Returns blocks threw; the exception is in the debug log | Fix the error or stay on fallback |

## Worked example: Linked Products

Before, the compatibility module rebuilt everything by hand. After, it is three files.

| | Before | After |
| --- | --- | --- |
| Files | 13 | 3 (`registration.php`, `etc/module.xml`, `etc/adminhtml/di.xml`) |
| PHP classes | 3 | 0 |
| Templates | 3 | 0 |
| Layout files | 1 | 0 |
| Grid | 5 DI registrations | none |
| Group form | dedicated route, view model and template | 4 `controls` entries |
| Product page section | PHP section class and 2 templates | 1 `linkModes` entry |

The four `controls` entries were found by probing: each probe named the next blocking component (`reachability-banner`, `linked-attribute-dynamic-rows`, `insert-linked-products-listing`, `linked-attribute-column`), and each got one entry.

## Verifying a change

1. `probe.php` on every route the module touches: list, edit, new.
2. Unit tests for both packages from the Magento root:
   ```bash
   php vendor/bin/phpunit --no-configuration --bootstrap dev/tests/unit/framework/bootstrap.php --do-not-cache-result local-src/magento2-admin-theme/src/*/Test/Unit local-src/commerce-admin-theme-compat/src/*/Test/Unit
   ```
3. The scenario suite, run on the host, which builds a disposable Magento copy and dispatches real controllers:
   ```bash
   WARDEN_ENV_NAME=<warden env> local-src/magento2-admin-theme/dev/architecture-prototype/sections/run
   ```
4. A browser pass on the page: open it, use each control once, save, reopen. Compare with the original Magento page (the "Original Magento page" link in the footer) for fields, order and actions.

A change is done when the page is native, nothing the original page offered is missing, a save round-trips, a user without save permission still gets a working page, and the tests pass.

## Known limits

- The automatic picker only supports product listings. Its script reads `entity_id`, `name` and `sku`.
- Editable cells inside picker rows are not supported; the form falls back.
- Template overrides in an admin theme are not detected. Only mixins and `map` replacements are.
- A user who can view but not save a record gets the original Magento form.
- The field-level extension points on `FieldExtensions` overlap and have not been merged into one contract.
- Server time for a translated form is higher than for a hand-built page. On the Linked Products group form it measured 160 to 320 ms more in developer mode.
