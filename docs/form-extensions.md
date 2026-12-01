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
