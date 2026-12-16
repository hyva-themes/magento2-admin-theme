# Extend a Magento admin form

Contribute ordinary fields in the owning module’s Magento UI component XML. Hyvä reads Magento’s prepared configuration, options and values. The same field renderer and validation registry applies to discovered forms and to the Product, Category, CMS and Customer editors.

A read-only template that simply displays the field value can use the shared text renderer. It escapes the displayed value and preserves the original input name on submission. A widget with formatting logic or interaction can register its own renderer.

## When to write anything

A module only writes something when the translation layer stops at one of its controls. In developer mode the fallback report (the `[Hyvä Admin]` console message) names that control and its JavaScript component. Describe that one control in `etc/adminhtml/di.xml` as shown below. Nothing else on the page has to be rebuilt. The [compatibility playbook](compatibility-playbook.md) explains how a page is chosen and lists the reason codes.

To change how a translated page looks, add `view/adminhtml/layout/hyva_<ui_component_name>.xml`, for example `hyva_sales_order_grid.xml` or `hyva_vendor_item_form.xml`. The handle is only added when the component renders natively.

A grid needs no registration: columns, filters, row actions and mass actions come from the listing's UI component XML.

## Register a custom control

For an input declared with `Vendor_Items/js/form/reference`, put the following in your compatibility module’s `etc/adminhtml/di.xml`.

```xml
<virtualType name="VendorItemsReference" type="Hyva\AdminCompatibility\Model\Form\FieldTemplate">
    <arguments>
        <argument name="template" xsi:type="string">Vendor_ItemsHyva::form/reference.phtml</argument>
        <argument name="formElement" xsi:type="string">input</argument>
    </arguments>
</virtualType>
<virtualType name="VendorItemsReferenceFormat" type="Hyva\AdminCompatibility\Model\Form\PatternValidation">
    <arguments>
        <argument name="pattern" xsi:type="string">[A-Z]{2}-[0-9]{4}</argument>
        <argument name="message" xsi:type="string">Enter a reference such as AB-1234.</argument>
    </arguments>
</virtualType>
<type name="Hyva\AdminCompatibility\Model\Form\FieldExtensions">
    <arguments>
        <argument name="renderers" xsi:type="array">
            <item name="Vendor_Items/js/form/reference" xsi:type="object">VendorItemsReference</item>
        </argument>
        <argument name="validators" xsi:type="array">
            <item name="vendor-reference-format" xsi:type="object">VendorItemsReferenceFormat</item>
        </argument>
    </arguments>
</type>
```

The PHTML receives the host’s field data and escaped input attributes. Use the prepared name directly. A customer input may submit `customer[reference]`, while a product input may submit `product[reference]`.

```php
<?php $field = $block->getData('field'); ?>
<input type="text" name="<?= $escaper->escapeHtmlAttr($field['name']) ?>"
       value="<?= $escaper->escapeHtmlAttr($field['value']) ?>"
       placeholder="AB-1234" <?= /* @noEscape */ $block->getData('input_attributes') ?>>
```

Use `FieldRendererInterface::templateFor()` when a component has more than one configuration. Return a template only for configurations the adapter supports. A renderer owns its input behaviour, including dependent controls. The host owns field names, scope, inheritance and submit actions. Magento’s original save must still validate the input. A discovered form with an unsupported active field or validation rule uses the original form.

A plain text input needs no registration for the stock rules the native control enforces itself: `required-entry`, `min_text_length`, `max_text_length`, `no-marginal-whitespace`, `validate-number`, `validate-digits`, `validate-integer`, `validate-zero-or-greater`, `validate-greater-than-zero` (a number input that also refuses 0, checked with Magento's rule: an empty value passes, "1,5" does not), `validate-url` and `validate-trailing-hyphen`. Other rules, and these rules on any other element, still need a validator. A nested fieldset without its own data scope or behaviour adds its fields in place, and a nested data scope such as `store_labels.1` posts as `store_labels[1]`, as Magento's form serializer does. Provider values no field shows are posted back the same way. A top-level fieldset with its own plain data scope, such as `general`, nests its fields the same way (`general[provider_id]`); this includes providers that return a plain item list, which Magento's form wraps as `general`. A form-level data scope below `data`, such as `<dataScope>data.general</dataScope>` in the form's settings (one or two keys), comes before every fieldset and field scope as in Magento's layout: fields read `general.<field>` from the record and post as `general[<field>]`, a fieldset scope `meta` gives `general[meta][<field>]`, and provider values no field shows post where the record holds them. Field registrations keyed by field (`useOriginal`, `fieldValidators`, value adapters) then use the scoped path, for example `vendor_item_form.general.title`. Such a form keeps the original page when it uses the `tabs` layout, a registered or automatic section, switcher rules, dynamic rows, or more than three keys in all. A toolbar button named `reset` with no handler of its own resets the form, as Magento's form button adapter does. The adapter also saves the form from a plain button named `save` (a label and a class, no handler), as Adobe Commerce's System Report page uses. A form with Magento's `tabs` layout gives each top-level fieldset its name as data scope (`general[report_groups]`); on such a form a fieldset that declares its own data scope keeps the original page, and a two-column page layout is accepted when its side column only holds the form's tab navigation. A select whose options have no empty caption starts on its first option when the record has no value, because Magento's select element selects and posts that option. A stock `checkboxset` shows a checkbox per option, or a radio per option when `multiple` is off, in a group named by the field's label. Ticked boxes post `name[]` in Magento's order (the stored order, then as boxes are ticked) and none ticked posts nothing, as Magento's form leaves an empty list out; radios post an empty value, then the chosen one, which wins. `required-entry` needs one ticked box or a chosen radio. A set keeps the original page when its options are grouped, repeated or not plain values, when the record holds a value Magento would not tick (a number, a comma list, a value without its option), or when it is disabled, hidden or carries other rules or behaviour.

`PatternValidation` maps a single additional enabled input rule to an HTML pattern and its message. Register the renderer and validator independently if a module uses just one. Supply any JavaScript and styles for the control from the module’s layout. A discovered form loads `hyva_<ui_component_name>` after successful preparation.

## Adapt a provider value for a discovered form

Magento sometimes supplies a structured value to a display control, for example a provider that returns a URL, a title and link text for a related record. Register a value adapter for the control's JavaScript component:

```xml
<type name="Hyva\AdminCompatibility\Model\Form\FieldExtensions">
    <arguments>
        <argument name="valueAdapters" xsi:type="array">
            <item name="Vendor_Items/js/form/element/link" xsi:type="object">Vendor\ItemsHyva\Model\Form\RecordLink</item>
        </argument>
    </arguments>
</type>
```

Implement `FieldValueAdapterInterface::prepare(array $configuration, mixed $value, bool $hasRecord): ?NativeFieldValue`. Check the merged configuration and actual value. Return a `NativeFieldValue` with the native field template, the display or transport value, and any parameters the template needs. Returning `null` hands the complete form back to Magento.

A registration is looked up by `<namespace>.<field>` first, then by JavaScript component, then by `<component>#<formElement>#<dataType>`. Key it by component to cover all uses of a control, or by field for a narrower override. The built-in date and time adapter is registered as `Magento_Ui/js/form/element/date#date#datetime`.

For a link, return the shared `Hyva_AdminCompatibility::form/field/link.phtml` template with the link text as the value and `url` and `title` parameters. An empty `url` renders the text without a link, which suits targets outside the admin's permissions. Display fields like this contribute no editable inputs.

### JavaScript that changes a stock field

A RequireJS mixin or a `map` replacement can change a known field without changing its merged XML. Hyvä reads every enabled module's `requirejs-config.js` and keeps a discovered form on Magento when a mixin or replacement targets a module that form uses. The author of the mixin does not have to know about Hyvä. In developer mode the fallback report names the mixin, for example `form-javascript-mixin` with `Vendor_Items/js/form/trim-mixin`.

Hyvä Admin already declares Page Builder's form mixins, including its file uploader mixin, which only connects the stock uploader's button to Uppy. A discovered form with a stock `fileUploader` or `imageUploader` field still uses the original form: the generic field translator has no uploader control, so the report names the field with `form-field-renderer-unsupported`. Neither a renderer nor a value adapter can take that field, because the translator only takes stock element types on the `ui/form/field` template. Cover such a fieldset with a form section instead ([Own one fieldset of a discovered form](#own-one-fieldset-of-a-discovered-form)), which can use the [shared file field](#use-the-shared-file-field).

Two cases need no declaration. A mixin on `Magento_Ui/js/lib/validation/validator` that only calls `addRule()` with new rule names is accepted, because a field has to name a rule before it runs and an unknown rule name already keeps the form on Magento. A mixin on a module the form does not use is ignored.

When a companion has checked that the native form behaves the same, it declares the mixin compatible in `etc/adminhtml/di.xml`. Use the replacement module's id for a `map` entry.

```xml
<type name="Hyva\AdminCompatibility\Model\Form\Compatibility">
    <arguments>
        <argument name="compatibleMixins" xsi:type="array">
            <item name="Vendor_Items/js/form/trim-mixin" xsi:type="boolean">true</item>
        </argument>
    </arguments>
</type>
```

### Keep a form on Magento

The same type takes an explicit list of what must stay on the original renderer. A key is a UI component name, `<ui component>.<field>`, or an AMD component id, which applies wherever that component occurs in discovered forms.

```xml
<type name="Hyva\AdminCompatibility\Model\Form\Compatibility">
    <arguments>
        <argument name="useOriginal" xsi:type="array">
            <item name="blog_comment_form.text" xsi:type="boolean">true</item>
        </argument>
    </arguments>
</type>
```

Remove the entry once a native adapter supports the behaviour.

### Controllers with dynamic ACLs

Hyvä normally reads the controller's Magento `ADMIN_RESOURCE`. If a vendor calculates permissions in `_isAllowed()`, its companion can declare the equivalent concrete ACL by HTTP method and concrete controller class under `PreparedAdminAction::dynamicResources` in admin DI. Verify the mapping against the vendor's controller.

```xml
<type name="Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction">
    <arguments>
        <argument name="dynamicResources" xsi:type="array">
            <item name="POST" xsi:type="array">
                <item name="Vendor\Items\Controller\Adminhtml\Item\Save" xsi:type="string">Vendor_Items::item_save</item>
            </item>
        </argument>
    </arguments>
</type>
```

Hyvä Admin's own registrations cover the Adobe Commerce customer segment and reminder rule forms this way. The original controller still receives and authorizes the request. A replacement controller needs its own matching declaration if it also calculates its ACL dynamically.

## Discovered PHP forms

A page built the stock Magento way from PHP blocks also gets the native form, with no page-specific code. The stock shape is a `Widget\Form\Container` in `content` whose `form` child is a `Widget\Form` that builds a `Magento\Framework\Data\Form` in `_prepareForm()`, optionally with a `Widget\Tabs` in `left` whose tabs are such form blocks too. Hyvä prepares those blocks once before the page renders, reads the elements Magento created and shows them as native sections.

What stays Magento's:

- The native form posts to the form's own action with the original field names and values and the form key. A disabled multiselect still posts Magento's `<name>_disabled` marker.
- The save controller's ACL decides: if the user may not post to the form action, the original page is kept.
- If the container names a validation URL, the native form posts to it first exactly as Magento does and only saves when the answer has no error. The error message Magento returns is shown above the form.
- Draft recovery is the controller's own: after a rejected save, the controller's `setFormData()` values are what its form blocks read, so the native form shows them. If the form is rejected, the session data the blocks consumed is restored for the original page.

Anything outside the stock shape keeps the original page with a `form.legacy.*` reason (see the [playbook](compatibility-playbook.md#fallback-reasons)). A module adjusts that through `LegacyFormExtensions` in its `etc/adminhtml/di.xml`.

### Vendor elements and renderers

An `elements` entry keyed by element class or renderer class says how to read it. Put a one-line comment above each entry saying what was checked.

```xml
<type name="Hyva\AdminCompatibility\Model\Form\LegacyFormExtensions">
    <arguments>
        <argument name="elements" xsi:type="array">
            <!-- A text input with a different CSS hook; renders and posts like Magento's text element. -->
            <item name="Vendor\Rates\Block\Element\Code" xsi:type="array">
                <item name="as" xsi:type="string">text</item>
            </item>
            <!-- Only adds a wrapper class around Magento's own element markup. -->
            <item name="Vendor\Rates\Block\Renderer\Wide" xsi:type="array">
                <item name="as" xsi:type="string">default</item>
            </item>
            <!-- Prints a heading only; it posts nothing. -->
            <item name="Vendor\Rates\Block\Element\Heading" xsi:type="array">
                <item name="ignore" xsi:type="boolean">true</item>
            </item>
            <item name="Vendor\Rates\Block\Renderer\Range" xsi:type="object">Vendor\Rates\Model\Hyva\RangeElement</item>
        </argument>
    </arguments>
</type>
```

- `as` on an element class names the stock element it behaves like: `text`, `textarea`, `select`, `multiselect`, `hidden`, `checkbox`, `checkboxes`, `radios`, `date`, `time`, `image`, `label`, `note` or `password`. An `image` shows the shared file field's drop zone and keeps Magento's preview, delete checkbox (`<name>[delete]`) and stored value (`<name>[value]`); the form then posts as `multipart/form-data`. Magento's `file` and `imagefile` elements, and a read-only image, keep the original page (`form.legacy.element_upload`). A `date` with a time format posts the date and time in the element's own format. A note may contain plain links.
- `as` = `default` on a renderer class says it draws the element the way Magento's own renderer does.
- `UseDefaultElementRenderer` reads a renderer that prints a "Use Default Value" checkbox beside the element on a store view scope. Declare it as a virtual type with the renderer's exact `template`, and the checkbox `name` and `value` as the template prints them (placeholders `{name}`, `{suffix}` and `{attribute_code}`). The renderer's own `canDisplayUseDefault()` and `usedDefault()` decide whether the checkbox shows and is checked; while it is checked the field is left out of the post, as Magento's `toggleValueElements()` does. The gift wrapping, catalog event and customer attribute renderers are declared this way.
- `ignore` drops an element that only displays. An ignored element that has a name is rejected, because it would post a value.
- An object implementing `LegacyElementAdapterInterface` returns the native fields for one element. It can call `LegacyFormElements::field()` for the stock parts and must return fields whose names are the ones Magento's renderer prints. `RewardRateElement` reads the Reward exchange rate renderer that prints two inputs (`rate[value]`, `rate[equal_value]`) for one element. `RuleConditionsElement` reads the condition trees of rules drawn by `Magento\Rule\Block\Conditions` and the target rule renderers; markup it does not know rejects the form with `form.legacy.rule_conditions`.
- An element that a module dresses with its own markup (a script or chooser in its `after_element_html`) is recognised by that markup rather than by class: implement `LegacyElementRecogniserInterface` and register it under the `recognisers` argument of `LegacyElementRecognisers`. `CartPriceRuleChooserElement` reads Magento's cart price rule chooser this way and rejects other shapes with `form.legacy.element_chooser`.

### Display-only blocks, style classes and opting out

```xml
<type name="Hyva\AdminCompatibility\Model\Form\LegacyFormExtensions">
    <arguments>
        <!-- Blocks beside the container or inside the form block that only print a notice. -->
        <argument name="ignoredBlocks" xsi:type="array">
            <item name="Vendor\Rates\Block\Adminhtml\Notice" xsi:type="boolean">true</item>
        </argument>
        <!-- CSS classes on elements that only style them, so they are not read as validation rules. -->
        <argument name="classes" xsi:type="array">
            <item name="vendor-wide" xsi:type="boolean">true</item>
        </argument>
        <!-- Keep these on Magento, by full action name or container class. -->
        <argument name="useOriginal" xsi:type="array">
            <item name="vendor_rates_rate_edit" xsi:type="boolean">true</item>
        </argument>
    </arguments>
</type>
```

### Forms the controller adds itself

Some controllers create the container with `_addContent()` and `_addLeft()` after the layout loads, so the layout names no container (`form.discovery.legacy_form`). Declare the blocks the controller adds by full action name:

```xml
<argument name="pages" xsi:type="array">
    <item name="vendor_rates_rate_edit" xsi:type="array">
        <item name="content" xsi:type="string">Vendor\Rates\Block\Adminhtml\Rate\Edit</item>
        <item name="left" xsi:type="string">Vendor\Rates\Block\Adminhtml\Rate\Edit\Tabs</item>
    </item>
</argument>
```

The declaration only describes the controller. When the page renders, the blocks the controller added are removed; if the controller added anything else, Hyvä redirects to the original page instead of showing a partial form.

### Blocks, scripts and tabs beside the form

Each of these is declared, never guessed. Anything undeclared keeps the original page with its `form.legacy.*` reason.

```xml
<type name="Hyva\AdminCompatibility\Model\Form\LegacyFormExtensions">
    <arguments>
        <!-- A block of this class anywhere on the page. -->
        <argument name="companions" xsi:type="array">
            <item name="Magento\Backend\Block\Store\Switcher" xsi:type="object">Hyva\AdminCompatibility\Model\Form\StoreSwitcherCompanion</item>
        </argument>
        <!-- A block by page and layout name: an adapter, or `ignore` for a block that is harmless or has a native equivalent. -->
        <argument name="pageCompanions" xsi:type="array">
            <item name="adminhtml_rma_item_attribute_edit" xsi:type="array">
                <item name="fieldset_element_renderer" xsi:type="string">ignore</item>
                <item name="js.magento_rma_attributes" xsi:type="object">Hyva\AdminCompatibility\Model\Form\AttributeInputTypesCompanion\Rma</item>
            </item>
        </argument>
        <!-- Container classes whose scripts only do what a native behaviour replaces (the gift wrapping image preview). -->
        <argument name="scripts" xsi:type="array">
            <item name="Magento\GiftWrapping\Block\Adminhtml\Giftwrapping\Edit" xsi:type="boolean">true</item>
        </argument>
        <!-- A tab block read by an adapter instead of as a plain form tab. -->
        <argument name="tabs" xsi:type="array">
            <item name="Magento\Rma\Block\Adminhtml\Rma\Item\Attribute\Edit\Tab\Options" xsi:type="object">Hyva\AdminCompatibility\Model\Form\AttributeOptionsTab</item>
        </argument>
        <!-- A rendering method that only adds markup the native form does not need. -->
        <argument name="renderers" xsi:type="array">
            <item name="Magento\Eav\Block\Adminhtml\Attribute\Edit\Main\AbstractMain::_afterToHtml" xsi:type="boolean">true</item>
        </argument>
    </arguments>
</type>
```

- A companion implements `LegacyCompanionInterface`. `scripts()` returns the inline element scripts that only call the block's own script, as `[element ID => [attribute => exact script]]`; any other script still rejects with `form.legacy.element_script`. `apply()` returns the prepared form with the block's behaviour added, and throws `LegacyFormRejected` when the block is not in the shape the adapter knows.
- Field dependencies are added with `LegacyPreparedFields::depend()` and applied by `legacy-form.js` after the page's other change handlers. A `fields` rule maps each value of a source field to target states: `show`, `hide` (hidden, still posted, as Magento hides a row), `on` and `off` (hidden and not posted). An `options` rule keeps only some options of a list, after its first (empty) option. A `required` rule makes a field required while other fields have given values. A field is named by its code, or by `#` and its HTML ID when several fields share a name.
- `StoreSwitcherCompanion` shows the page's store or website switcher in the native toolbar and keeps the parameter the original switcher sets.
- `AttributeInputTypesCompanion` reads the script block of the customer, customer address and RMA item attribute editors: per input type, the default value row, the line count, the file and date rows, and the listed input validations and filters. The editors' "Manage Label / Options" tab is `AttributeOptionsTab`, which shows the product attribute editor's own labels and option list.
- An AJAX tab that only shows a grid is declared on `LegacyGridTabs` under `tabs`, keyed by the route the tab loads (front name/controller/action), with the grid's `block` class or its layout `handle` and block `name` (plus `wrappers`), and the route `params` the tab URL carries. The grid shows below the native form and reloads from the form's own page. Email Reminders' and Customer Segments' matched customers are declared this way. An undeclared AJAX tab keeps the original page (`form.legacy.tab_ajax`); a declared grid that cannot be read reports `form.legacy.tab_grid`.
- `ImportBehaviourCompanion` and `ScheduledOperationAfterCompanion` read the scheduled import and export blocks: the import behaviour list of each entity type, and the server fields of each server type.

## Extend the theme editor

Content > Design > Themes > edit renders natively when every toolbar button and General field is known. Magento's General tab is required. The editor is editable when the toolbar has a save button, so a module that saves its own tabs for a physical theme can add Save to it.

Every other tab renders one of two ways. A tab with a tab adapter renders natively. A tab without one renders as a legacy tab: Magento's own editor in a frame, showing only that tab. The native save posts the fields of that tab with its own, so one save still covers the theme. A read-only theme shows every tab beyond General as a legacy tab.

Magento's CSS and JavaScript tabs are removed in both admins, as CSS and JavaScript an admin user writes there reach the storefront unchecked. Magento deprecated them in 2.2 and 2.3. Their uploads answer with a 404, and a theme save never writes custom CSS, so an existing `custom.css` stays as it is.

```xml
<!-- A tab block, keyed by class: the same contract as a tab of a discovered PHP form. -->
<type name="Hyva\AdminCompatibility\Model\Form\LegacyFormExtensions">
    <arguments>
        <argument name="tabs" xsi:type="array">
            <item name="Vendor\Theme\Block\Adminhtml\Theme\Edit\Tab\Colors" xsi:type="object">Vendor\ThemeCompatibility\Model\ColorsTab</item>
        </argument>
    </arguments>
</type>
<type name="Hyva\AdminCompatibility\Model\Form\ThemeEditorExtensions">
    <arguments>
        <!-- A display-only element a module adds to the General fieldset, by element ID. -->
        <argument name="fields" xsi:type="array">
            <item name="vendor_swatches" xsi:type="array">
                <item name="ignore" xsi:type="boolean">true</item>
            </item>
        </argument>
        <!-- A toolbar button beyond back, save, save and continue, reset and delete, by button key. -->
        <argument name="buttons" xsi:type="array">
            <item name="vendor_duplicate_button" xsi:type="object">Vendor\ThemeCompatibility\Model\DuplicateButton</item>
        </argument>
    </arguments>
</type>
```

- A tab adapter implements `LegacyTabAdapterInterface` and returns `groups` and `hidden` fields. A group with a `section` (`template` and `data`) renders that template with the data as `section`; its inputs post inside the theme form, so keep the names the save controller reads. The adapter is called after the tab list rendered, so `$tab->getForm()` is the form Magento built, including values a refused save kept. Returned `handles` are added to the page.
- A button adapter implements `ThemeEditorButtonInterface` and returns a `template` and `data`, rendered in the save bar inside the theme form. Put a dialog with its own form in the `hyva.admin.theme.edit.after` container, or in a `<template>` the script moves out of the form.
- A delete button that posts to a module's own action keeps that target, method and message, after the target resolves to an admin action the user may call. Magento's own delete action stays a GET.
- Scripts and styles go in `hyva_admin_theme_view.xml`, the layout of the native theme editor. It does not load on the original page.
- A legacy tab reports `theme.editor.legacy_tab` in the embedded mode. After a refused save the frame shows only what Magento itself kept for that tab, so prefer an adapter for a tab people edit often.
- An unknown button or General field keeps the original page with a `theme.editor.*` reason.

## Match an existing element template

A module can keep Magento’s JavaScript component and provide its own `elementTmpl`. Register that exact combination in the companion’s `etc/adminhtml/di.xml`. This example maps one input to the companion’s existing PHTML across discovered, Product, Category, CMS and Customer forms.

```xml
<type name="Hyva\AdminCompatibility\Model\Form\FieldExtensions">
    <arguments>
        <argument name="elementTemplates" xsi:type="array">
            <item name="Magento_Ui/js/form/element/abstract" xsi:type="array">
                <item name="input" xsi:type="array">
                    <item name="Vendor_Items/form/element/reference" xsi:type="string">Vendor_ItemsHyva::form/reference.phtml</item>
                </item>
            </item>
        </argument>
    </arguments>
</type>
```

When Magento omits `elementTmpl`, use `ui/form/element/<formElement>` as the key. A missing target PHTML or an active dependency such as a field-value listener causes translation to fall back. Use a renderer object when the companion implements richer behaviour.

## Scope a validation adapter to a field

Discovered and CMS forms accept `fieldValidators` in the same DI type. Key each entry by the UI component namespace and field data scope, e.g. `cms_block_form.preview_url_key`. Under `rules`, declare the complete set of active rule names and typed settings from the original field. Under `validator`, reference a `FieldValidatorInterface` object. A change in those active rules returns the whole form to Magento. Rule order does not affect matching.

The Commerce CMS companion uses this registration for the existing preview URL key. Its `PatternValidation` translates Magento’s `no-whitespace` and `pattern` combination to one browser constraint. Other fields can continue using the independently registered single-rule validators.

## Keep a vendor block in its Magento position

A compatibility module can register an existing PHP block/template pair once under its original parent. Discovery supports the main `content` area and the left side of the editor header (`header.inner.left`). For example, this entry belongs under the `formBlocks` array argument of `Hyva\AdminCompatibility\Model\Ui\LayoutPresentation`.

```xml
<item name="header.inner.left" xsi:type="array">
    <item name="Magento\Backend\Block\Template" xsi:type="array">
        <item name="vendor_items_feedback" xsi:type="string">Vendor_Items::feedback_button.phtml</item>
    </item>
</item>
```

Register a template when it can run with the native theme's assets. Magento still creates the actual block and controls its name, alias, placement, ACL and conditional output. The entry works across discovered forms. A changed class or template identifier or an unrecognised child causes original rendering. An override under the same template identifier remains the responsibility of the overriding extension or theme.

## Describe a control that is not stock Magento

Magento's "choose records in a modal listing and show them as rows" fieldset is translated automatically: a button, a modal with one `insertListing`, and one `dynamicRows` grid fed by that listing. The native picker takes its labels, description, request parameters and posted input names from that configuration. It supports product listings, which map `id` from `entity_id`.

When a module swaps in its own JavaScript component for one of those controls, the translation layer stops there. Say what the component is under `controls`, keyed by its AMD id.

```xml
<type name="Hyva\AdminCompatibility\Model\Form\Compatibility">
    <arguments>
        <argument name="controls" xsi:type="array">
            <!-- Behaves like the stock rows grid. -->
            <item name="Vendor_Items/js/form/member-rows" xsi:type="array">
                <item name="as" xsi:type="string">Magento_Ui/js/dynamic-rows/dynamic-rows-grid</item>
            </item>
            <!-- Display only. The native form does not need it. -->
            <item name="Vendor_Items/js/form/member-banner" xsi:type="array">
                <item name="ignore" xsi:type="boolean">true</item>
            </item>
        </argument>
    </arguments>
</type>
```

`as` names the stock component the control behaves like. `ignore` drops a display-only control. `options` passes named settings to the translator; the picker accepts `linkAttributes`, `empty` and `description`. The Linked Products companion is the worked example: four entries, no PHP, template or layout file.

Write a section class, described next, only when a fieldset has behaviour no stock pattern covers.

## Open the product selector

Related, Up-Sell, Cross-Sell, grouped and bundle products, linked product groups, and SKU conditions in catalog and cart price rules and Page Builder open one product selector: search by name or SKU, filter by type and status, sort, page, review the selection, and confirm.

Every product picker in the admin opens the same selector: a large dialog with search across name and SKU, type and status filters, sorting, paging, multi- or single-select and a "Selected only" review. Products that are already added are shown as such and cannot be chosen twice.

**For a form field**, declare nothing beyond stock Magento. A fieldset with a button, a modal holding one `insertListing` of a product listing, and a `dynamicRows` grid (described above) opens the selector over that listing and posts the chosen rows with the form. The listing's `imports`/`exports` pairs are still sent, read live from the form.

**From your own script**, add the layout handle to the page and call the JavaScript API:

```xml
<!-- view/adminhtml/layout/hyva_vendor_items_edit.xml -->
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <update handle="hyva_admin_product_selector"/>
</page>
```

```js
const products = await window.hyvaAdminProductSelector.open({
    title: 'Add featured products',
    confirmLabel: 'Add products',
    // Any Magento product listing served by mui/index/render. `params` may be a function, read on every request.
    source: { url: listingRenderUrl, namespace: 'related_product_listing', params: { current_product_id: 42 } },
    added: ['12', '15'],          // entity ids already on the record, shown as "Added"
});
if (products) products.forEach(product => addRow(product.entity_id, product.name, product.sku));
```

`open()` resolves with the chosen rows exactly as the listing returned them, or `null` when cancelled. Options:

| Option | Default | Purpose |
| --- | --- | --- |
| `source` | — | `{ url, namespace, params }` for a product listing, or `async ({ search, filters, sort, page, pageSize, signal }) => ({ items, total })` for any other endpoint. A function source may return `{ prompt }` to show a message instead of rows, or throw an error with `closeReason` to close the selector with that reason. |
| `multiple` | `true` | `false` shows radios and allows one product. |
| `title`, `description`, `confirmLabel` | generic | Dialog texts. |
| `added` | `[]` | Keys shown as already added. |
| `selected` | `[]` | Rows selected when the selector opens. |
| `key` | `entity_id`, `id` or `value` | `item => string` identity of a row. |
| `include` | — | `item => boolean` to leave rows out. |
| `unavailable` | — | `(item, selectedItems) => string`; a non-empty reason disables the row and shows the reason as its badge. It is checked again whenever the selection changes. |
| `filters`, `sortable` | type and status, sortable for listings; none for functions | Which filters (`type`, `status`) and whether Product, SKU and Price sort. |
| `extraFilters` | `[]` | More filter selects after type and status: `[{ name, label, all, options, value }]`. `options` is `[{ value, label }]` or `{ value: label }`; `all` is the empty option's text. The value reaches a function source in `filters[name]`; a listing receives it as the request parameter `name`. |
| `onConfirm` | — | `async (items, signal) => boolean`; `false` keeps the selector open with `applyError`. |
| `onClose` | — | `(reason, items)` with `confirm`, `cancel` or a source's `closeReason`. |
| `opener` | focused element | Receives focus when the selector closes. |

For listings the selector adds `hyva_product_selector=1` and its search and filter parameters (`hyva_product_search`, `hyva_product_type`, `hyva_product_status`). Any listing whose data provider extends Magento's `ProductDataProvider` answers them and adds type, status and visibility labels and the default-source quantity, whatever columns it declares.

## Choose categories

The product selector's sibling for categories: a dialog with search across the whole tree (each hit shows its path, "Default Category / Women / Tops"), a tree whose branches load as they open, multi- or single-select, "Select all inside" and "Clear inside" per branch, "n selected inside" on closed branches, a "Selected" review with remove, and inactive categories dimmed and labelled. Arrow keys move through the tree, Space or Enter selects, Shift+Space selects or clears a whole branch, and typing searches. The product Categories field and category rule conditions use it.

**For a field**, add the layout handle to the page and mark the field's own control. The control keeps its name and value shape — a `<select>` keeps its selected options (`name[]`), a text input keeps comma-separated IDs — and is hidden behind removable chips (path as tooltip, "+12 more" past eight) and a "Choose categories" button:

```xml
<update handle="hyva_admin_category_selector"/>
```

```php
<?php $categories = $viewModels->require(\Hyva\AdminCompatibility\ViewModel\CategorySelector::class); ?>
<select name="item[category_ids][]" multiple <?= $categories->fieldAttribute(['store' => $storeId, 'selected' => $ids]) ?>>
    <?php foreach ($ids as $id): ?><option value="<?= (int) $id ?>" selected><?= (int) $id ?></option><?php endforeach; ?>
</select>
<input type="text" name="item[category]" value="<?= (int) $id ?>" <?= $categories->fieldAttribute(['multiple' => false]) ?>>
```

`fieldAttribute()` takes `multiple` (default `true`), `store` (whose names are shown), `selected` (IDs whose chips render without a request), `title`, `description`, `chooseLabel` and `chipLimit` (chips before "+n more", default 8). Two more options change the look. `appearance` `tokens` draws a select-looking box with each category as a token keyed by its path, with `summary` (`['one' => '%1 category…', 'many' => '%1 categories…']`) as the line under it. `presentation` `inline` opens the list under the field instead of in a dialog, with `footerAction` (`['label' => …, 'target' => element ID]`), a button under the list that closes it and clicks that element. An unknown option, or an `appearance` or `presentation` value the selector does not have, is reported as a [declaration mistake](start-maintainers.md#report-declaration-mistakes). Controls added later are attached by dispatching `hyva:admin-category-selector:mount` on their container, or with `window.hyvaAdminCategorySelector.attach(control, { multiple, store })`. An attached control dispatches `input` and `change` when the selection changes, then `hyva:admin-category-selector:change` with `detail: { ids, categories }`; a script that changes the control itself only needs to dispatch `change`.

**From your own script**:

```js
const categories = await window.hyvaAdminCategorySelector.open({ selected: ['3', '12'], store: 1, multiple: true });
if (categories) categories.forEach(({ id, name, path, active }) => addRow(id, [...path, name].join(' / ')));
```

`open()` resolves with `{ id, name, path, parents, active, children }` per category, or `null` when cancelled. Options: `multiple`, `store`, `selected` (IDs or categories), `title`, `description`, `confirmLabel`, `allowEmpty` (confirm with nothing selected), `labels`, `opener` and `onClose(reason, categories)`. `lookup(ids, store)` resolves saved IDs to categories.

The data comes from `hyva_admin_config/category/selector` (GET only; `mode=children|search|lookup|branch`). It answers admins allowed `Magento_Catalog::categories` or any resource in the controller's `resources` argument; a page with its own ACL resource adds it in `di.xml`:

```xml
<type name="Hyva\AdminCompatibility\Controller\Adminhtml\Category\Selector">
    <arguments>
        <argument name="resources" xsi:type="array">
            <item name="vendor_items" xsi:type="string">Vendor_Items::items</item>
        </argument>
    </arguments>
</type>
```

## Use the shared file field

A custom control that renders its own `<input type="file">` gets the native drop zone by adding the attribute that [FileField](../src/AdminCompatibility/Ui/FileField.php) prints. The input stays in your form and is what posts; a dropped file is assigned to it, so the request does not change. Keep any stored-value markup (Magento's `[delete]` checkbox and `[value]` hidden input) after the input.

```php
<?php
use Hyva\AdminCompatibility\Ui\FileField;
/** @var \Hyva\AdminFoundation\Model\ViewModelRegistry $viewModels */
$styles = $viewModels->require(\Hyva\AdminShell\Ui\Styles::class);
?>
<input type="file" name="<?= $escaper->escapeHtmlAttr($name) ?>" accept=".csv"
    <?= /* @noEscape */ FileField::attribute($escaper, ['maxSize' => 2097152], $styles) ?>>
```

Always pass `$styles` as the last argument. Calling `attribute()` or `current()` without it is deprecated: the field then prints the default classes, which a theme's `hyva_admin_styles.xml` cannot reach.

Options: `image` shows a thumbnail of a chosen image and offers the Media Gallery as **From the gallery** (when `accept` admits an image type, the admin user may open the Media Gallery and the store's media URL is on the admin's own origin; the page then renders the shared picker once): the chosen asset is fetched from its media URL and assigned to the input like a dropped file, so your controller still receives an upload, `hint` replaces the accepted-types line built from `accept`, `maxSize` refuses larger files, and `list: false` leaves the chosen file to your own markup (for AJAX uploads), and `layout` (`zone` or `row`) overrides the default (the zone for images, the row for other files). Files outside `accept` are refused with a message, and `multiple` controls whether several can be dropped. `file-field.js` loads on every native page. To show a stored file under the drop zone, print `FileField::current($escaper, $path, $url, $caption, $control, $styles)`, where `$control` is your delete control as HTML. The stored-file row, its named styles (`image-upload.*`, `image-row.*`) and a combined sample are in [Image upload and image row](ui-components.md#image-upload-and-image-row).

## Show a stepped choice

A select whose options are steps of one scale (a width, a size, a level) can show each step as a small meter: "N of M" steps, drawn as one filled block over N steps, then the empty ones. It is the shared select picker (`picker.js`) with two attributes, so it keeps the picker's keyboard use, screen reader names, dark mode, disabled and inherited states and closing animation, and the `<select>` still posts its value.

- `data-picker-steps="M"` on the `<select>` (which also carries `data-config-picker` and an `id`): how many steps the meter has.
- `data-picker-step="N"` on an `<option>`: how many steps it fills (0 to M). An option without it shows no meter.
- `data-picker-meta="25%"` on an `<option>`, optional: a short value shown at the end of the option's row and, when the option is chosen, in the field in place of its name. The name stays in the field's accessible name ("Quarter, 25%").

```php
<?php
/** @var \Hyva\AdminFoundation\Model\ViewModelRegistry $viewModels */
$styles = $viewModels->require(\Hyva\AdminShell\Ui\Styles::class);
?>
<label class="sr-only" for="vendor-width">Width of Email</label>
<select id="vendor-width" name="item[width]" class="<?= $escaper->escapeHtmlAttr($styles->get('control.input')) ?>"
        data-config-picker data-picker-steps="4">
    <option value="0" data-picker-step="1" data-picker-meta="25%">Quarter</option>
    <option value="1" data-picker-step="2" data-picker-meta="50%" selected>Half</option>
    <option value="2" data-picker-step="3" data-picker-meta="75%">Three quarters</option>
    <option value="3" data-picker-step="4" data-picker-meta="100%">Full width</option>
</select>
```

The page must load `Hyva_AdminCompatibility::js/picker.js` (Configuration and the discovered, Product, Category and Customer forms do). Label the select with a `<label for>`: the picker uses it as the field's name and the list's title. A select added after the page loaded is enhanced when its container dispatches `hyva:admin-picker:mounted`. The picker opens with Enter or Space, the arrow keys, Home and End move in the list, Enter chooses and Escape closes.

In Configuration, a plain `select` field in `system.xml` needs no template: `<attribute type="hyva_admin_steps">1</attribute>` makes its options a scale, where the n-th option with a value fills n of as many steps as there are such options. A field in a UI component form takes the attributes through its own field template ([Register a custom control](#register-a-custom-control)).

## Reorder rows

Rows the merchant puts in order, dragged by a grip or moved from the keyboard. [SortableList](../src/AdminCompatibility/Ui/SortableList.php) prints the list's attribute; the classes of the design's rows are the named styles `sortable-list.*` (`frame`, `head`, `list`, `item`, `handle`, `position`). `sortable-list.js` loads on every Hyvä Admin page.

- The list carries `SortableList::attribute($escaper)`, the announcements as JSON. Pass `['handle' => …, 'lifted' => …]` to replace any of them (`%1` name, `%2` position, `%3` count).
- Each row is a direct child with `data-sortable-item="<name>"`, the name the announcements use.
- In each row, a `<button type="button" data-sortable-handle>` is the grip. Give it `aria-describedby` pointing at a visible or hidden instruction.
- Optional: `[data-sortable-position]` shows the position, and an input with `data-sortable-order` posts it. Both are renumbered from 1 after every move, and the moved row's order input fires `input` and `change`, so the form knows it changed. The list also fires `hyva:admin-sortable:moved` with `detail: { item, from, to }`.

Drag the grip: the row follows the pointer and the rows it passes slide aside (they jump with reduced motion), and Escape puts it back. From the keyboard: Space or Enter picks the row up, the arrow keys, Home and End move it, Space or Enter drops it, and Escape puts it back. A polite live region, added after the list, says what happened ("Postcode, position 9 of 18"). A row whose grip or order input is disabled does not move. The grip follows its order input, so in Configuration (where the order input carries `data-config-input`) it is disabled exactly when the row's other controls are: always for a locked field, and like any value of an inherited field, moving a row makes it this scope's own.

```php
<?php
use Hyva\AdminCompatibility\Ui\SortableList;
/** @var \Hyva\AdminFoundation\Model\ViewModelRegistry $viewModels */
$styles = $viewModels->require(\Hyva\AdminShell\Ui\Styles::class);
?>
<p id="vendor-order-help" class="sr-only">Drag a row by its grip, or press Space on it and use the arrow keys.</p>
<ol class="<?= $escaper->escapeHtmlAttr($styles->get('sortable-list.list')) ?>"<?= /* @noEscape */ SortableList::attribute($escaper) ?>>
    <?php foreach ($items as $index => $item): ?>
        <li class="<?= $escaper->escapeHtmlAttr($styles->get('sortable-list.item')) ?> flex items-center gap-3"
            data-sortable-item="<?= $escaper->escapeHtmlAttr($item['name']) ?>">
            <button type="button" class="<?= $escaper->escapeHtmlAttr($styles->get('sortable-list.handle')) ?>" data-sortable-handle
                    aria-label="<?= $escaper->escapeHtmlAttr(SortableList::handleLabel($item['name'], $index + 1)) ?>"
                    aria-describedby="vendor-order-help">⋮⋮</button>
            <span class="<?= $escaper->escapeHtmlAttr($styles->get('sortable-list.position')) ?>" data-sortable-position><?= (int) $index + 1 ?></span>
            <input type="hidden" name="items[<?= (int) $item['id'] ?>][position]" value="<?= (int) $index + 1 ?>" data-sortable-order>
            <?= $escaper->escapeHtml($item['name']) ?>
        </li>
    <?php endforeach; ?>
</ol>
```

`SortableList::attribute()` and `handleLabel()` print no classes, so they take no `$styles`. Wrap the list in an element with `sortable-list.frame` and put a `sortable-list.head` row of column headings above it to get the data grid's frame. A list added after the page loaded works as soon as it is in the page; dispatch `hyva:admin-sortable:mount` on its container to number it and add its live region before the first use. Dispatch it again after adding or removing rows to renumber them. Hyvä Checkout's address form fields in Configuration use both components, and so does a field array with `hyva_admin_sortable` ([Extend Configuration](#extend-configuration)).

## Own one fieldset of a discovered form

A fieldset built from a picker, a modal listing or dynamic rows cannot be translated field by field. Register a section for that fieldset alone. Magento's merged configuration still renders every other fieldset, including fields other modules add to them.

```xml
<type name="Hyva\AdminCompatibility\Model\Form\Compatibility">
    <arguments>
        <argument name="sections" xsi:type="array">
            <item name="vendor_item_form.members" xsi:type="object">Vendor\ItemsHyva\Model\Form\MembersSection</item>
        </argument>
    </arguments>
</type>
```

Implement `FormSectionInterface::translate(UiComponentInterface $section, ?array $record, string $namespace): ?NativeSection`. The record is `null` while Hyvä checks the form's structure. Check the fieldset's children and return `null` for a structure the section does not recognise, which keeps the complete form on Magento. Return a `NativeSection` with the PHTML template, its data and the provider record keys whose inputs the template posts. Hyvä leaves those keys out of the values it carries for the provider, and rejects the form if a field elsewhere uses the same name.

The template receives the data as `$block->getData('section')` and renders inside the form, so its inputs post to the original save action with every other field. Load its script from `hyva_<ui_component_name>.xml`. A section registered here takes precedence over the automatic picker for that fieldset.

The category editor consults the same registry for **Products in Category** (`category_form.assign_products`) when the fieldset is not Magento's stock product grid. Adobe Commerce Visual Merchandiser is handled this way. Its template also receives the prepared editor as `$block->getData('form')`. To keep the posted values when Magento rejects a save, also implement `FormSectionDraftInterface::restore(NativeSection $section, array $values): ?NativeSection`. The values are the posted inputs of the section's record keys. Return the section with those values applied, or `null` to open the original editor. A section that posted values but does not implement the interface also opens the original editor.

A fieldset that the category editor would otherwise list under **More category tools** becomes a native section when a module registers one under `category_form.<fieldset>`. Adobe Commerce Category Permissions (`category_form.category_permissions`) works this way, through `PermissionsSection`. When `translate()` returns `null`, the fieldset stays a link to Magento's page.

## Add a panel to a discovered form

For a UI component named `vendor_item_form`, add `view/adminhtml/layout/hyva_vendor_item_form.xml` to the companion module. The actions, sidebar and after-form slots accept independent blocks. Put fields that participate in Save into the prepared form so validation, names and scope remain available.

```xml
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <referenceContainer name="hyva.admin.discovered.form.after">
            <block class="Magento\Backend\Block\Template" name="vendor.items.reference.help"
                   template="Vendor_ItemsHyva::form/reference-help.phtml"/>
        </referenceContainer>
    </body>
</page>
```

Create the referenced template under the companion's `view/adminhtml/templates/form`. Keep extra actions behind their own backend ACL and scope checks. For a purpose-built route with a dedicated layout and capability, use the [route registry](architecture.md#own-a-route).

## Add a store view switcher

Every store view, website and scope menu in Hyvä Admin is the same switcher: `Hyva\AdminCompatibility\Block\Adminhtml\Scope\Switcher` with `scope/switcher.phtml` and `store-switcher.js`, which loads on any Hyvä Admin page that renders a switcher (also one that arrives later, the first time it is used). A page that only needs the store views of its own route declares the block in layout XML. Each store view links to the route with `store` set, and “All store views” clears it:

```xml
<referenceContainer name="hyva.admin.discovered.form.after">
    <block class="Hyva\AdminCompatibility\Block\Adminhtml\Scope\Switcher" name="vendor.items.store">
        <arguments>
            <argument name="route" xsi:type="string">vendor/items/index</argument>
            <argument name="levels" xsi:type="array">
                <item name="all" xsi:type="string">all</item>
                <item name="website" xsi:type="string">website</item>
                <item name="view" xsi:type="string">view</item>
            </argument>
        </arguments>
    </block>
</referenceContainer>
```

The block reads the store views through Magento’s store switcher, so permission modules that narrow it narrow the menu, and it shows nothing in single-store mode, as Magento’s own switcher does. Use `param` and `website_param` for other request parameter names, and `default` instead of `all` when the first row is the default scope of a record. To pass your own options, call it from a template:

```php
<?= $block->getLayout()->createBlock(Switcher::class)->setData([
    'options' => [
        ['level' => 'all', 'value' => $allUrl, 'current' => $storeId === 0],
        ['level' => 'view', 'id' => 1, 'value' => $storeUrl, 'current' => $storeId === 1],
    ],
    'select_id' => 'vendor-item-store',
])->toHtml() ?>
```

Levels are `all`, `default`, `website`, `group` and `view`; the switcher takes names, codes and URLs from the store and groups store views under their website and store. A `label` replaces the name. A pick then:

- with `select_id`, selects the matching option of that select and fires its `change` event, so the page’s own handler can confirm unsaved changes (options are matched once by value, so a script may rewrite option values later);
- with `name`, sets a hidden field in the surrounding form and fires `change`, and submits the form when `submit` is true (`required` blocks submitting without a pick and shows `required_message`, “<label> is required.” by default);
- otherwise, follows the option’s URL. `link_attributes` adds attributes to the links, for example `data-grid-request` for an in-place grid refresh.

Before that, the switcher fires a cancelable `hyva-admin:scope-select` event with `detail.value`, `detail.type` and `detail.label`. Call `preventDefault()` to handle the pick in your own script. Other data: `label` (the menu’s accessible name, “Store view” by default), `variant` (`inline` beside a page’s meta line, or `quiet` among toolbar buttons), `placeholder`, `search` (shown from five store views unless set) and `id`.

## Compact attribute escaping in your templates

Magento’s `escapeHtmlAttr()` writes every space and punctuation mark of a value as an entity, so long class lists can make up a third of a page. On Hyvä Admin pages, the templates of opted-in modules receive an `$escaper` whose `escapeHtmlAttr()` encodes only `"`, `'`, `&`, `<` and `>`. The browser reads the same attribute value either way, but only inside a quoted attribute. Opt a module in once every `$escaper->escapeHtmlAttr()` in its templates is echoed inside `"…"` or `'…'` (or as element text), never in an unquoted attribute, a `<script>` or `<style>` element, or a JavaScript string:

```xml
<!-- etc/adminhtml/di.xml -->
<type name="Hyva\AdminFoundation\Plugin\UseCompactEscaper">
    <arguments>
        <argument name="modules" xsi:type="array">
            <item name="Vendor_Module" xsi:type="string">Vendor_Module</item>
        </argument>
    </arguments>
</type>
```

Templates of other modules and every page rendered by Magento’s own admin theme keep Magento’s escaper. `$block->escapeHtmlAttr()` is not affected.

## Add or restyle a product collection kind

Custom options, related products / up-sells / cross-sells, grouped products, bundle items, downloadable files, tier
prices and module link lists (Linked Products) all render through one pipeline: a section translator returns
the array from `section()` of an injected `CollectionTranslator` (an instance method) (template `Hyva_AdminCompatibility::product/collection.phtml`, never rename it:
drafts and rejected-save recovery key on it), and `product-collections.js` draws the rows from the JSON spec and keeps
the posted hidden inputs (`[data-collection-payload]`) in step. The section's **kind** picks its presentation:

| Kind | Collections | Partial (`templates/product/collection/`) | Script |
| --- | --- | --- | --- |
| `grouped` | `links[associated]` | `grouped.phtml` (prints the card) | `product-collection-grouped.js` (count, “Starting at” price, columns, grips, row actions) |
| `related` | every `links[…]` list with no settings per row (related, up-sell, cross-sell, Linked Products, a module's link mode) | `related.phtml` (prints a card per list) | `product-collection-related.js` (count, Related list, Add field, Manage products past 10; Linked Products keeps the generic rows, restyled) |
| `bundle` | `bundle_options[bundle_options]` | `bundle.phtml` (the Ship the items cards, the Options card, the Edit option dialog) | `product-collection-bundle.js` (options as cards with their items in columns, the price range, Edit option, Manage products; the generic rows when the option or item fields differ) |
| `downloadable` | a section with `data.downloadable` | `downloadable.phtml` | `product-collection-downloadable.js` (the "downloadable product" switch) |
| `options` | `product[options]` | `options.phtml` | `product-collection-options.js` (option blocks: head with grip, title, type as a sentence and Required; price, SKU and limits; values as Repeating rows; empty state, Import from a product) |
| `list` | anything else (tier prices, listing pickers, unknown) | `list.phtml` | `product-collection-rows.js` for a row editor with `layout` `table` and `columns` (tier prices): Repeating rows with addons, count and empty state (`emptyTitle`, `empty`); every other list stays generic |

`Hyva\AdminCompatibility\ViewModel\ProductCollectionKinds` resolves the kind (`kind($data)`; a translator may set
`data.kind` itself) and its template. Add a kind, or restyle one from a child theme or module, with its `templates`
argument in `di.xml` (kind => template).

**The partial** is rendered inside the collection's root (`[data-product-collection][data-collection-kind]`) with the
block data `section` and `kind`. It may print:

- `<template data-collection-kind-config data-classes="{…}" data-labels="{…}"></template>`: JSON merged over the
  shared class strings and labels in `collection.phtml`. Restyling the generic rendering needs nothing more.
- `<template data-collection-icon="name">` icons the script clones with `api.icon('name')`.
- its script, once per page: `<?php if ($kinds->claim('script:<kind>')): ?><script defer src="…"></script><?php endif; ?>`
  (see `downloadable.phtml`). `product-collections.js` starts on `DOMContentLoaded`, so a deferred script printed
  in the page is registered in time; no layout change is needed.

**The script** registers the kind:

```js
(window.hyvaAdminProductCollectionKinds ??= {}).bundle = {
    // Optional, once per section, before the lists: build around them. Every key is optional.
    setup(api) {
        return {
            container,            // where the section's fields and lists go (default api.target)
            payload(append) {},   // append(name, value): extra posted inputs, after the markers
            posts: () => true,    // false: the section's fields and rows are not posted
            ready() {},           // after the lists are drawn, before the first sync
        };
    },
    // Optional, for every list, top level and nested (a bundle option's selections): return an element to draw it
    // yourself, or undefined for the generic list (api.genericList(collection, rows, readonly, parent)).
    list(api, collection, rows, { readonly, parent }) {},
};
```

The `api` holds what the generic rendering uses: `root`, `form`, `config` (the spec), `classes`, `labels`, `target`;
`make(tag, className, text)`, `button(text, className, onClick)`, `icon(name)`, `read`/`write(object, 'a.b', value)`,
`string(value)`, `array(value)`; `control(field, value, update, missing, inline)` (one field's input, returns
`{ wrapper, input }`), `thumbnail(url)`, `sourceReadout(items, label)`; for a row that is a product,
`productName(row, identityKey)` (its name, else SKU, else `#id`), `productUrl(row)` (its `http(s)` address or `''`),
`productText(row, name, { tag, sku })` (the name, a link when it has an address, over its stock, status and SKU),
`productActions(row, name, { removeLabel, remove })` (Open product and Remove at the end of the row, or `null`) and
`removeButton(label, onClick, icon)`; `changed()` (after you change `rows`: syncs
the payload and tells the page), `sync()` (payload only), `announce(message)` (the section's alert);
`refreshDependencies()` (re-checks the fields and lists that depend on another field);
`orderRows(collection, rows)` (renumbers `orderKey` from `orderStart`), `deleteRow(collection, row, rows, index)`;
`openPicker(collection, rows, afterAdd, opener)` (the collection's product picker); `productSelector()` (resolves
with `window.hyvaAdminProductSelector`, loading `product-selector.js` first, or `null`); `pickerSource(collection)`
(the collection's picker listing as a selector `source`); `rowFromItem(collection, item)` (a listing item as a row of
the collection); `reorderer({ cards, rows,
collection, status, help })` (drag and keyboard reordering of rows that are the direct children of `cards`, each
`[data-collection-product]` in the order of `rows`; returns `handle(card, row, name)` for a row's grab handle and
`reset()` before you redraw); `list(...)`/`genericList(...)`; `pickers(element, 'mounted' | 'unmounting')` (tell
picker.js about selects you add or remove); `nextId(name)`.

Rules for a kind:

- Change `rows` (the collection's own array, `collection.rows`) and call `changed()`; never write hidden inputs
  yourself. What is posted for a row is decided by `rowData()` (`postFields`, or for link rows `id`, the order key and
  the row's `fields`), so extra keys on a row (a URL, a stock flag) are never posted.
- Keep input names, values and `inputCount` as the translator made them; compare a save's POST before and after
  (intercept it, do not save sample products).
- Print cards, not a section heading: the page shell prints the section frame and title
  (the `section-frame.*` named styles, see [Section frame](ui-components.md#section-frame)).
- Unknown collections keep the generic rendering; a kind script that is missing must leave the section working.
- To fill cards the frame holds directly, print them in the partial with `data-section-card` (the product editor then
  leaves out its own card) and return the card from `list()`: grouped prints its card with the count, and its script
  fills it.
- Link rows (`links[…]`) carry `url` (the product's edit page), `enabled`, `inStock` (null when unknown) and
  `priceValue` from `Model\Product\LinkedProductDetails`, for saved rows, rows a draft restores and rows the picker
  adds (`openPicker` reads them from the listing, which `SelectorFields` gives `is_in_stock`). None of them is posted.

## Translate a product section

Register a [section translator](../src/AdminCompatibility/Model/Product/SectionTranslatorInterface.php) on `FormFields` in adminhtml DI for controls with specialized metadata or save contracts. It receives the prepared component, provider data, and product. It can return normalized fields or a named PHTML template with its data, input count, and any preserved payload prefixes the template owns.

## Add a product type to order creation

Additional composite product types can register an [order configuration adapter](../src/AdminCompatibility/Model/Sales/OrderCompositeConfigurationInterface.php) in the order configuration DI registry and add a named child template to [the configuration layout](../src/AdminCompatibility/view/adminhtml/layout/hyva_admin_order_configuration.xml).

## Extend Configuration

What Configuration covers is in [What the translation layer covers](admin-compatibility.md#configuration).

Add a section, group, or field through your module’s `system.xml`. Standard fields use the shared controls automatically, including fields that explicitly declare Magento’s default field renderer. Any field array (a frontend model that extends Magento’s `AbstractFieldArray`, in any module) uses the shared rows control without DI. The adapter reads what Magento’s own table reads: the columns, each column’s cell from `renderCellTemplate()`, and the rows from `getArrayRows()`. A column is reproduced when its cell is a single text input or a single select (option values only, no option groups) posting Magento’s `<field>[<row id>][<column>]` name, and its classes are looks or supported validators. The form then posts the same names, row ids and values as Magento’s table, so `ArraySerialized`, `Serialized` and custom backend models save as before. A field array that overrides `render()`, `_getElementHtml()`, `_toHtml()` or its template, or whose cell is anything else (a checkbox, a hidden input, extra markup, a script, `disabled`, `maxlength`, a multiple select), keeps the original form. To keep the original form for one field array, register its frontend model with `false` in the registry’s `frontendModels` (`<item name="Vendor\\Module\\Block\\MyArray" xsi:type="boolean">false</item>`); a registered adapter for the class always wins over the generic one. Magento prepares source options, dependencies, saved values, and scope inheritance. If a required renderer or validator needs an adapter, the section is shown as Magento’s original form in a frame at the same scope. [Magento system.xml reference](https://experienceleague.adobe.com/en/docs/commerce-operations/configuration-guide/files/config-reference-systemxml)

For a custom field, implement [`FieldRendererInterface`](../src/AdminCompatibility/Model/Config/Renderer/FieldRendererInterface.php) and register the adapter in adminhtml DI on [`RendererRegistry`](../src/AdminCompatibility/Model/Config/RendererRegistry.php). The registry accepts Magento frontend model classes, frontend model parent classes (`frontendModelParents`), frontend class declarations, configuration paths, and field types. Register the adapter by class name (`<item name="carriers/vendor/type" xsi:type="string">Vendor\Module\Model\Config\Renderer\Type</item>`) so the registry builds it only when a field needs it. Magento still inspects every renderer constructor during `setup:di:compile`. Keep optional module classes out of constructor signatures and resolve them only after checking availability, as [UpsType](../src/AdminCompatibility/Model/Config/Renderer/UpsType.php) does. An object item (`xsi:type="object"`) still works, but it is built with the editor on every Configuration page. The adapter receives the original prepared element, form, and normalized field data. Preserve the prepared name, value, inheritance, and disabled state for any editable control. Returning `null` tells the editor to use Magento’s standard form for the section.

For a custom control, add a PHTML block under `hyva.admin.config.field` in `hyva_admin_configuration.xml` and return its alias as `controlBlock` from the adapter. Return `'wide' => true` as well when the control needs the whole row under its label, as the Hyvä Checkout address Form Fields table does. The child block receives `field` and the escaped shared `control_attributes`. See the [VAT action](../src/AdminCompatibility/view/adminhtml/templates/config/control/vat.phtml) for an example. A child theme can override these PHTML files through normal inheritance. Add module-owned CSS in a [module source stylesheet](../src/AdminShell/view/adminhtml/tailwind/README.md) and load JavaScript through the same layout handle.

Use [PickerConfig](../src/AdminCompatibility/Ui/PickerConfig.php) for page-level picker labels and classes. Set `data-picker-labels` and `data-picker-classes` on the enclosing element, add `data-config-picker` to labelled selects, and include `Hyva_AdminCompatibility::js/picker.js` through layout XML. Opt in to inline choices with `data-config-choices` on ungrouped selects with two or three options. A stepped choice is described in [Show a stepped choice](#show-a-stepped-choice), and reordered rows in [Reorder rows](#reorder-rows). [ControlClasses](../src/AdminShell/Ui/ControlClasses.php) supplies button variants and sizes.

Extensions can register [PreparedDisplayList](../src/AdminCompatibility/Model/Config/Renderer/PreparedDisplayList.php) for read-only note renderers that output a plain list.

[JsonRows](../src/AdminCompatibility/Model/Config/Renderer/JsonRows.php) accepts prepared arrays stored as JSON and reuses the same field-array controls; register it for a field array whose `render()` decodes a JSON value the backend model leaves as a string. For the Hyvä CMS configuration tables, daemon controls, and Media Optimisation, see the CMS, Tailwind Compiler, and Media Optimization modules in `hyva-themes/commerce-admin-theme-compat`.

### Reorderable field array rows

When the order of a field array's rows is the setting (a header menu, a curated list of posts, pages or products), add `<attribute type="hyva_admin_sortable">1</attribute>` to the field. The rows control then prints each row with a grip, as in [Reorder rows](#reorder-rows): drag it, or press Space on it and use the arrow keys. Magento saves a field array's rows in the order they are posted, and the form posts them in page order, so moving a row is what changes the value; the order input the list uses has no name and posts nothing. A move marks the field changed like editing a cell does, rows added with Add or Add after get a grip too, and the grips are disabled whenever the row's other controls are. `0` or no attribute leaves the control as it was.

```xml
<field id="links" translate="label" type="text" sortOrder="10" showInDefault="1" showInWebsite="1" showInStore="1">
    <label>Header Menu</label>
    <frontend_model>Vendor\Menu\Block\Adminhtml\Form\Field\Links</frontend_model>
    <backend_model>Magento\Config\Model\Config\Backend\Serialized\ArraySerialized</backend_model>
    <attribute type="hyva_admin_sortable">1</attribute>
</field>
```

The flag works wherever the field renders through [Rows](../src/AdminCompatibility/Model/Config/Renderer/Rows.php) or a subclass such as JsonRows: a field array found by its parent class, a `frontendModels` entry, or `hyva_admin_renderer`. On any other field it is reported as `config-unsupported-field-metadata` and the section keeps Magento's form. A field array that adds Magento's jQuery sortable by overriding `_getElementHtml()` is not taken by parent detection (it changes the output), so map its frontend model to Rows as well, either in adminhtml DI:

```xml
<type name="Hyva\AdminCompatibility\Model\Config\RendererRegistry">
    <arguments>
        <argument name="frontendModels" xsi:type="array">
            <item name="Vendor\Menu\Block\Adminhtml\Form\Field\Links" xsi:type="string">Hyva\AdminCompatibility\Model\Config\Renderer\Rows</item>
        </argument>
    </arguments>
</type>
```

or in the field itself with `<attribute type="hyva_admin_renderer">Hyva\AdminCompatibility\Model\Config\Renderer\Rows</attribute>`. Rows still reads the columns and rows from the frontend model and declines cells it cannot reproduce; the override's own script does not run in the native editor.

## Adapt one control

Start from the fallback report ([Diagnose a page that falls back](architecture.md#diagnose-a-page-that-falls-back)). For example, `config-unsupported-frontend-model` names the `system.xml` field and PHP class to adapt.

- A module can declare a native field renderer in its own `system.xml` using `<attribute type="hyva_admin_renderer">Vendor\Module\Model\Config\Renderer</attribute>`. The class implements [FieldRendererInterface](../src/AdminCompatibility/Model/Config/Renderer/FieldRendererInterface.php) and receives the prepared Magento element. To keep the module independent of the admin theme, choose `Hyva\AdminCompatibility\Model\Config\Renderer\LayoutControl` and implement `getHyvaAdminField($element, array $field = [])` on the original frontend block; `$field` is the normalised field (name, value, configPath, validation, inherit and disabled state; the element carries `scope` and `scope_id`). Return an array with the `controlBlock` alias and the values the template needs. Declare that child block under `hyva.admin.config.field` in `hyva_admin_configuration.xml`. Existing integrations can also register a renderer by original frontend model in the [renderer registry](../src/AdminCompatibility/Model/Config/RendererRegistry.php).
- Register a [legacy grid column renderer](../src/AdminCompatibility/Model/Grid/Column/LegacyRendererInterface.php) in [LegacyColumns](../src/AdminCompatibility/Model/Grid/LegacyColumns.php) under a unique key in `renderers`. The renderer decides which prepared columns it supports. Other columns continue through the shared grid.
- Register [native form fields and validators](#register-a-custom-control) when a custom control participates in the original Save. Use a named optional slot for independent panels and actions.
- Add blocks, scripts, and templates in `view/adminhtml/layout/hyva_<handle>.xml`. That handle can also run on the compatibility shell. Attach native controls to named blocks that exist on the native layout. Child themes can override those controls through Magento inheritance.
- Use Tailwind classes in the module’s templates and add a `view/adminhtml/tailwind/hyva-admin.json` manifest so the stylesheet build scans them. [Admin styles](../src/AdminShell/view/adminhtml/tailwind/README.md)

## Sales payment details

A custom group in the shared Payment Methods configuration section can declare `<attribute type="hyva_admin_native_group">1</attribute>` in `system.xml`. The native editor checks that it can render each child field.

A payment method that uses Magento's default payment information block can opt in to the native summary with `<hyva_admin_simple_payment>1</hyva_admin_simple_payment>` under its payment method in `etc/config.xml`. For a server-rendered payment detail, set the original block's `hyva_admin_native_template` layout argument to its exact native-compatible template. Repeat the declaration on any custom child templates. Use a layout move in the corresponding native handle to place the existing block in one of the following containers.

| Native handle | Container |
| --- | --- |
| `hyva_admin_order_view` | `hyva.admin.order.payment.extensions` |
| `hyva_admin_sales_document_create` | `hyva.admin.document.create.before.totals` |
| `hyva_admin_sales_document_view` | `hyva.admin.document.payment.extensions` |

Declare boolean credit memo choices under `default/admin/hyva_admin/creditmemo_flags` in `etc/config.xml`, using each Magento form field name as the configuration key with value `1`. A rejected submission restores its checked or unchecked value on the signed retry page.

## Recover a rejected save on a new page

When Magento rejects a save (a duplicate URL key, a failed validation), the page should come back with what the admin typed. Two shared services do the work, so a new page needs a few lines and no key, signing or message-counting code of its own:

- `Model\Draft\DraftStore` keeps drafts in the admin session. `slot($prefix, ...$owner)` returns a `DraftSlot` keyed by the prefix, the signed-in admin user and the record (`hyva_admin_x_draft_<user>_<id>_<flow>`). Another admin user or another record never reads it. `signedFlow()` reads an editing tab's flow id from the URL only when its proof (`slot->sign($intent)`, bound to the key, the intent and the form key) matches.
- `Model\Draft\SaveGuard` decides whether a save request may be watched (`accepts()`: POST, ACL, valid form key posted in the body) and reads its outcome from the messages Magento adds (`snapshot()`, then `succeeded()` or `failed()`).

An around plugin on the save controller, with the editor's action and reset URLs signed the same way:

```php
public function aroundExecute(Save $action, callable $proceed): mixed
{
    $request = $action->getRequest();
    $id = (int) $request->getPostValue('id');
    $flow = $this->drafts->signedFlow($request, self::FLOW, self::PROOF, 'save', self::PROOF, $id);
    if ($flow === null || !$this->guard->accepts($request, Save::ADMIN_RESOURCE)) {
        return $proceed();
    }
    $slot = $this->drafts->slot(self::PROOF, $id, $flow);
    $before = $this->guard->snapshot();
    $result = $proceed();
    if ($this->guard->succeeded($before)) {
        $slot->clear();
    } elseif ($result instanceof Redirect && $this->guard->failed($before)) {
        $slot->save(array_intersect_key($request->getPostValue(), array_flip(self::FIELDS)));
        $result->setUrl($this->editUrl($id, $flow));
    }

    return $result;
}
```

On the edit page, `$slot->discardIfRequested($request, self::DISCARD)` honours the reset link, `$slot->values()` returns the values to put back into the prepared fields, and `$slot->discardProof(self::DISCARD)` is the proof for the reset link (null when there is no draft). Restore a value only into a field that can show it, and open Magento's page when a value cannot be shown. A page whose retry link carries a one-off token instead of a signed flow uses `$slot->stash($payload)` when the save fails and `$slot->claim($token)` on the next page. A record editor with signed edit, save and "save and continue" links can extend `Model\Draft\EditorDraft`, as the CMS and promotion rule drafts do. A draft whose stored shape no longer matches is ignored, so changing what a page stores never breaks an admin's open session.
