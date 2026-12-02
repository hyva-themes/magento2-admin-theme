# Extend a Magento admin form

Contribute ordinary fields in the owning module’s Magento UI component XML. Hyvä reads Magento’s prepared configuration, options and values. The same field renderer and validation registry applies to discovered forms and to the Product, Category, CMS and Customer editors.

A read-only template that simply displays the field value can use the shared text renderer. It escapes the displayed value and preserves the original input name on submission. A widget with formatting logic or interaction can register its own renderer.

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

`PatternValidation` maps a single additional enabled input rule to an HTML pattern and its message. Register the renderer and validator independently if a module uses just one. Supply any JavaScript and styles for the control from the module’s layout. A discovered form loads `hyva_admin_native_form_<ui_component_name>` after successful preparation.

## Adapt a provider value for a discovered form

Magento sometimes supplies a structured value to a display control. Magefan Blog's Comment provider returns a URL, a title and link text for the post, author and parent comment. One companion adapter handles all three uses of its JavaScript component.

```xml
<type name="Hyva\AdminCompatibility\Model\Form\FieldExtensions">
    <arguments>
        <argument name="valueAdapters" xsi:type="array">
            <item name="Magefan_Blog/js/form/element/link" xsi:type="object">HyvaPrototype\MagefanBlog\Model\CommentLink</item>
        </argument>
    </arguments>
</type>
```

Implement `FieldValueAdapterInterface::prepare(array $configuration, mixed $value, bool $hasRecord): ?NativeFieldValue`. Check the merged configuration and actual value. Return the native field template, display or transport value, and any parameters the template needs. Returning `null` hands the complete form back to Magento. Key the registration by JavaScript component to cover all its uses, or by `<namespace>.<field>` for a narrower override. The field-specific registration takes precedence.

The Magefan adapter uses the shared link template. The original provider identifies the target and supplies the text. For an admin author, the adapter translates Magefan’s signed link into Magento’s canonical user-edit route. A permitted admin link and an email address render as links. A link outside the merchant's permissions renders as text. These display fields contribute no editable inputs. Magento’s normal text, status and supported date/time fields use the built-in controls.

### Keep a form on Magento after decorating JavaScript

If a RequireJS mixin changes a known field without changing its merged XML, the server can see the same field configuration before and after installation. In the decorating module’s admin DI, register the shared refusal adapter for that field under `FieldExtensions.valueAdapters`.

```xml
<item name="blog_comment_form.text" xsi:type="object">Hyva\AdminCompatibility\Model\Form\UseOriginalForm</item>
```

This keeps the complete discovered form on Magento. A key such as `Magefan_Blog/js/form/element/link` applies the decision to that component wherever it occurs in discovered forms. A native adapter can replace the registration once it supports the changed behaviour.

### Controllers with dynamic ACLs

Hyvä normally reads the controller's Magento `ADMIN_RESOURCE`. If a vendor calculates permissions in `_isAllowed()`, its companion can declare the equivalent concrete ACL by HTTP method and concrete controller class under `PreparedAdminAction::dynamicResources` in admin DI. Verify the mapping against the vendor's controller. For example, Magefan uses distinct resources for viewing, saving and deleting a comment. The original controller still receives and authorizes the request. A replacement controller needs its own matching declaration if it also calculates its ACL dynamically.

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

A compatibility module can register an existing PHP block/template pair once under its original parent. The discovery prototype supports the main `content` area and the left side of the editor header. For example, this entry belongs under the `formBlocks` array argument of `Hyva\AdminCompatibility\Model\Ui\LayoutPresentation`.

```xml
<item name="header.inner.left" xsi:type="array">
    <item name="Magento\Backend\Block\Template" xsi:type="array">
        <item name="magefan_blog_feedback" xsi:type="string">Magefan_Blog::feedback_button.phtml</item>
    </item>
</item>
```

Register a template when it can run with the native theme's assets. Magento still creates the actual block and controls its name, alias, placement, ACL and conditional output. The entry works across discovered forms. A changed class or template identifier or an unrecognised child causes original rendering. An override under the same template identifier remains the responsibility of the overriding extension or theme.

## Add a panel to a discovered form

For a UI component named `vendor_item_form`, add `view/adminhtml/layout/hyva_admin_native_form_vendor_item_form.xml` to the companion module. The actions, sidebar and after-form slots accept independent blocks. Put fields that participate in Save into the prepared form so validation, names and scope remain available.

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

Create the referenced template under the companion's `view/adminhtml/templates/form`. Keep extra actions behind their own backend ACL and scope checks. For a purpose-built route with a dedicated layout and capability, use the [route registry](../src/AdminShell/docs/compatibility-modules.md#own-a-route).
