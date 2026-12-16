# Compatibility playbook

How to make a first-party or third-party Magento admin page work in Hyvä Admin with the least code. Read this before adding anything to a compatibility module.

Related guides: [architecture](architecture.md) explains how a request is routed. [Form extensions](form-extensions.md) documents each form extension point in detail. [Grid extensions](grid-extensions.md) covers grid cells and listing controls; [architecture](architecture.md#own-a-route) covers owning a route.

## The rules

1. **Automate first.** If the translation layer can build a page from Magento's own layout and UI component XML, the compatibility module contains nothing for that page.
2. **Target the blocker, not the page.** When translation stops, describe the one field or control that stopped it. Do not rebuild the form or grid.
3. **Prefer `di.xml` over PHP, and PHP over `.phtml`.** A declaration is cheaper to maintain across upgrades than code, and code is cheaper than a copied template.
4. **Fail closed.** Anything the translation layer does not understand keeps the complete original Magento page. A page is never half translated, and a field is never silently dropped.
5. **Magento stays in charge of data.** Providers, ACL checks, field names, validation on the server and the save controller are never replaced.
6. **Hand-built pages are allowed** when a workflow cannot be expressed through Magento's configuration. They are the exception and must be justified in the module.

## How a page is chosen

A route a module registered wins, then a native page the translation layer builds from Magento's configuration, then Magento's original page (inside the Hyvä shell, or on the original admin theme), with an unsupported Configuration section shown in a frame. [From a menu click to a page](architecture.md#from-a-menu-click-to-a-page) has the full decision. A module can ask for the original explicitly with `useOriginal` (see below), or keep whole pages on the original theme with a theme request filter.

## The working loop

```text
open the page ──> native? ──yes──> done
      ^               │no
      │               v
      │        read the reasons: which control, which code
      │               │
      │               v
      └──── add the smallest declaration that describes that control
```

Work in developer mode: the fallback report is only produced there ([Diagnose a page that falls back](architecture.md#diagnose-a-page-that-falls-back)). It names the route, how the page was rendered, and each reason with its code and, where it applies, the field, control and JavaScript component. After changing `di.xml`, clean the `config` cache (and remove stale generated code if you added a plugin or constructor argument) before reloading.

Before adding a declaration, test the opposite: **delete the existing one and reload**. Registrations written for the older "build it manually" approach are often unnecessary now. The Linked Products grid lost all of its DI this way and renders the same.

## What is automatic

Nothing has to be written for these.

| Area | What the translation layer derives from Magento |
| --- | --- |
| Grids | Columns, labels, sort order, filters, search, paging, bookmarks, row actions, mass actions, toolbar buttons, ACL |
| Form fields | `input`, `hidden`, `textarea`, `select`, `multiselect`, `checkbox`, `checkboxset`, date and time, with labels, notices, options, sort order, `required-entry` and text length rules |
| Fields added by other modules | Any supported field merged into the same UI component XML |
| Toolbar | Back, Save, Save and Continue, Delete, from the form's button providers |
| Provider values with no field | Carried as hidden inputs so the save controller receives what Magento's form would send |
| "New" pages | A `new` action that forwards to `edit` in the same controller |
| Linked-record picker | A fieldset with a button, a modal holding one `insertListing`, and one `dynamicRows` grid fed by it. Product listings only |
| Picker request parameters | The `imports` and `exports` pairs on the `insertListing`, read live from the form |
| JavaScript changes | Mixins and `map` replacements in every `requirejs-config.js` are detected. An unknown one that touches the form keeps it on Magento |
| Neighbouring blocks | Plain text blocks around the component keep their Magento position |
| Sales view toolbar buttons | On the order, invoice, shipment and credit memo views, a button another module adds that only opens a page (`setLocation()` in either quote style, `location.href`), or confirms and then opens it (`confirmSetLocation()`), becomes an action, whether it is added to Magento's view block (`addButton()` or a plugin) or by a button contributor: a `Magento\Backend\Block\Widget\Container` subclass without template, children or rendering methods of its own, placed in `page.actions.toolbar`, that only calls `addButton()` |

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
| Give the ACL of a controller that computes it in `_isAllowed()` (needed for a form's save; a grid action without it is shown to everyone and the controller decides) | `dynamicResources` | `Model\Grid\PreparedAdminAction` |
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

The `controls` example and its keys (`as`, `ignore`, `options`) are in [Describe a control that is not stock Magento](form-extensions.md#describe-a-control-that-is-not-stock-magento). The key is the AMD component id the fallback reason reports as `javascript`. `as` is a claim that the native control behaves the same for the merchant, so check the component's source before writing it, and put a one-line comment above each entry saying what the component adds over stock.

## Ship it as a compatibility module

Support for someone else's extension ships as a separate, independently installable Magento module (a companion such as `Vendor_ItemsHyva`), the same boundary as Hyvä storefront compatibility modules ([guidelines](https://docs.hyva.io/hyva-themes/compatibility-modules/development-guidelines.html)). Its `etc/module.xml` sequences after the original module and `Hyva_AdminCompatibility`; its `composer.json` (type `magento2-module`) requires the original extension's package and `hyva-themes/magento2-admin-theme`. It holds only admin-area DI adapters (`etc/adminhtml/di.xml`), `hyva_*.xml` layout files, templates and a `hyva-admin.json` manifest. The adapter contracts are the same for Magento, Hyvä Commerce and external modules. [Register the native cell](grid-extensions.md#register-the-native-cell) is a complete example.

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
| `form-component-unsupported` | Not the stock form class, template or JavaScript, or a form data scope other than `data` or one or two keys below it | Usually needs a route or stays on fallback |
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
| `form.legacy.tab_ajax` / `tab_grid` | A visible tab loads its content by URL or AJAX and is not declared on `LegacyGridTabs`; `tab_grid` when a declared grid tab cannot be read (reason in `detail`) | A `LegacyGridTabs` entry when the tab only shows a grid; otherwise stays on fallback |
| `form.legacy.tab_content` | A visible tab is not a stock form block, or its content cannot be matched to the form block that rendered it (such as rule conditions) | A `tabs` adapter for the tab class, or a `renderers` entry for a rendering method that only adds markup the native form does not need |
| `form.legacy.tab_hidden` | A tab Magento hides still holds fields | Stays on fallback |
| `form.legacy.element_type` / `element_renderer` | An element class or renderer that is not Magento's, named in `class` | `elements` entry with `as`, or an adapter |
| `form.legacy.rule_conditions` / `element_chooser` | A rule condition tree, or a cart price rule chooser, in markup the reader does not know | Stays on fallback |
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
| `theme.editor.legacy_tab` | A visible theme editor tab, named in `tab` and `class`, that no tab adapter reads. It renders embedded as Magento's own tab, and the native save posts its fields | A `tabs` entry on `LegacyFormExtensions` ([Extend the theme editor](form-extensions.md#extend-the-theme-editor)) |
| `theme.editor.button` | A theme editor toolbar button, named in `button`, without an adapter, or a delete button whose target is not an admin action the user may call | A `buttons` entry on `ThemeEditorExtensions` |
| `theme.editor.field` | A General field, named in `field`, in a shape the editor does not read | `fields` with `ignore` on `ThemeEditorExtensions` for a display-only element |
| `theme.editor.layout` / `form` | The editor's blocks or form are not Magento's | Stays on fallback |
| `theme.editor.session_data` | A refused save left values only Magento's General tab shows | Stays on fallback for that one load |
| `rma.layout` / `rma.container` / `rma.tabs` / `rma.general` / `rma.form` / `rma.shipping` / `rma.chooseorder.layout` | A Returns layout has a block, template, tab or form element the Returns pages do not read | Stays on fallback |
| `rma.items` / `rma.items.columns` / `rma.new.columns` / `rma.new.order_columns` / `rma.new.fields` | A Returns item grid has a column or line field other than Magento's, or a field with validation the native page does not apply | Stays on fallback |
| `rma.button` | A Returns toolbar button other than the stock location, confirmed Close and form submits, or one another block adds | Stays on fallback |
| `rma.items.attributes` | Admin-defined Return item attributes, which Magento edits in its Details popup | Stays on fallback |
| `rma.new.item` / `rma.items.cell` | An order item or Return item cell printed in a shape the translation does not read, such as a bundle shipped separately | Stays on fallback |
| `rma.chooseorder.parameters` / `rma.chooseorder.grid` | The order picker has extra request parameters, or its grid cannot be translated | Stays on fallback |
| `rma.preparation_failed` | Preparing the Returns blocks threw; the exception is in the debug log | Fix the error or stay on fallback |
| `sales-block-unsupported` | A sales page layout has a block, named in `block`, `class` and `template`, the page does not read. For a block of another module in `page.actions.toolbar`, `reason` says why it is not a button contributor: `renders-markup` (it overrides how a block renders), `template`, `block-children`, `not-a-button-container`, or `toolbar-buttons-not-translated` (the page does not show toolbar buttons) | `nativeBlocks` or `hyva_admin_native_template` for plain markup; otherwise stays on fallback |
| `sales-toolbar-button-unsupported` | A toolbar button of a sales view, named in `button` with the block (`block`, `class`) that added it, does something the native actions cannot: `onclick` (neither a navigation nor `confirmSetLocation()`), `url` (neither a public link nor a signed admin action whose controller exists, or not the address a stock button should have), `button-data` (settings such as `data_attribute`, `disabled` or `class_name`), `label`, `template`, `renders-markup` or `region` (pushed to a block other than the toolbar) | Make the button a plain `setLocation('<admin URL>')` or `confirmSetLocation('<message>', '<admin URL>')`, or stays on fallback |

### Configuration

| Code | Meaning | Usual fix |
| --- | --- | --- |
| `config-unsupported-frontend-model` | A field or group frontend model with no native renderer, named in `frontendModel` | Register a renderer on `RendererRegistry`, or declare `hyva_admin_renderer` in `system.xml` ([Adapt one control](form-extensions.md#adapt-one-control)) |
| `config-unsupported-field-renderer` | A `hyva_admin_renderer` class that does not implement the config `FieldRendererInterface` | Fix the class |
| `config-renderer-declined` | A registered renderer returned `null` for this field | Extend the renderer or accept the embedded section |
| `config-unsupported-field-type` | A field `type` the shared controls do not render | A renderer registered by field type |
| `config-unsupported-field-metadata` | A field declares `system.xml` metadata the translator does not read, named in `metadata`; also `hyva_admin_sortable` on a field that does not render as rows | A renderer that handles it, or map the field array to `Rows` ([Reorderable field array rows](form-extensions.md#reorderable-field-array-rows)) |
| `config-unsupported-validator` | A frontend validation class with no native rule, named in `validator` | A renderer, or stays embedded |
| `config-unsupported-clone-model` | A group clones its fields through an unknown clone model | Stays embedded |
| `config-missing-dependency` | A `depends` rule names a field that is not in the prepared form | Stays embedded |
| `config-missing-control-block` | A renderer returned a `controlBlock` alias with no child block under `hyva.admin.config.field` | Declare the block in `hyva_admin_configuration.xml` |
| `config-no-compatible-payment-groups` | Payment Methods has no group the native editor supports for the selected Merchant Country | Stays embedded |
| `config-requested-field-unavailable` | A `group` and `field` link points to a field the native section does not show | Stays embedded |

### Grids

| Code | Meaning |
| --- | --- |
| `grid.layout.listing_missing` / `grid.discovery.controller_acl_missing` / `grid.discovery.request_parameters` | No listing in the page layout, no ACL resource the admin holds for the controller, or request parameters the grid cannot carry |
| `grid.columns.configuration` / `grid.columns.cell_content` | A columns component the translator cannot read, or a cell whose content is not plain text or supported markup (named in `column`) |
| `grid.controls.button_action` / `grid.controls.button_configuration` / `grid.controls.legacy_actions` | A toolbar button whose action or configuration cannot be translated, or a listing with old-style `actions` or `html_blocks` |
| `grid.companions.block` / `grid.companions.structure` / `grid.companions.interactive_markup` / `grid.companions.toolbar_action` | A block beside the listing that is missing, out of place, interactive or an unreadable toolbar link |
| `grid.legacy.wrapper` / `grid.legacy.layout_companions` / `grid.legacy.unsupported` | A PHP grid block with its own wrapper, extra blocks in `content`, or columns, filters or actions the translator rejects |
| `grid.upstream.block` / `grid.upstream.layout` | A page of upstream Hyvä Admin grids has a block beside the grid, named in `block`, `template`, `class`, `container` and `handle`, or a layout instruction (`node`, `layout`) that discovery does not read. [Upstream Hyvä Admin grids](../src/AdminHyvaGrid/README.md#native-pages-without-a-replacement-layout) |

Adapt the reported column, filter, action or button through `ListingColumns`, `ListingExtensions` or `DiscoveredListingControls` ([Extend other listing controls](grid-extensions.md#extend-other-listing-controls)).

### Route, theme and shell

| Code | Meaning |
| --- | --- |
| `no-native-renderer` | Nothing more specific was recorded: no registered route, discovered component or Native Handles entry renders the page |
| `theme-request-filter-declined` | A theme request filter, named in `filter`, keeps the page on the original admin theme |
| `route-preparation-rejected` | A registered route's ACL check or capability, named in `adapter`, declined the request |
| `native-theme-unavailable` | The configured admin theme is not `Hyva/admin` or one of its children |
| `compatibility-page-requested` | A native page handed the request to Magento's page in the shell (`hyva_admin_compatibility=1`) |
| `original-page-requested` | The admin chose **Original Magento page** |
| `shell-document-handles-missing` / `shell-layout-handle-unsupported` / `shell-page-layout-unsupported` | The page cannot get the compatibility shell, so it stays on the original theme (`legacy-theme`) |
| `ui.discovery.error` | Discovery threw; the exception is in the debug log |

Dedicated workflows report their own codes, such as `product-editor-*`, `order-*`, `media-gallery-*` and `category-editor-unsupported-context`. Each names the item that stopped translation.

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

The four `controls` entries were found one at a time: each reload named the next blocking component (`reachability-banner`, `linked-attribute-dynamic-rows`, `insert-linked-products-listing`, `linked-attribute-column`), and each got one entry.

## Verifying a change

1. Open every route the module touches (list, edit, new) in developer mode and check that no `[Hyvä Admin]` report remains.
2. Use each control once, save, reopen. Compare with the original Magento page (the **Original Magento page** link in the footer) for fields, order and actions.
3. Repeat with a role that can view but not save the record, and with a role that has no access.
4. Run the theme's tests: the PHP unit tests with Magento's unit test bootstrap, and the Playwright suite against a developer-mode installation. Compatibility modules in `hyva-themes/commerce-admin-theme-compat` keep their unit tests in `src/module-*/Test/Unit` and run the same way. [Tests](start-maintainers.md#tests)

A change is done when the page is native, nothing the original page offered is missing, a save round-trips, a user without save permission still gets a working page, and the tests pass.

## Known limits

- The automatic picker only supports product listings. Its script reads `entity_id`, `name` and `sku`.
- Editable cells inside picker rows are not supported; the form falls back.
- Template overrides in an admin theme are not detected. Only mixins and `map` replacements are.
- A user who can view but not save a record gets the original Magento form.
- The field-level extension points on `FieldExtensions` overlap and have not been merged into one contract.
