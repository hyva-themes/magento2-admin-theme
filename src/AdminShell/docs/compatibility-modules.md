<!--
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */
-->

# Hyvä Admin compatibility modules

An admin compatibility module adds Hyvä Admin support to an existing Magento extension. Keep it independently installable and declare dependencies on the original extension and the Hyvä Admin components you use. This follows the same extension boundary as Hyvä storefront compatibility modules. [Hyvä compatibility module guidelines](https://docs.hyva.io/hyva-themes/compatibility-modules/development-guidelines.html)

Start with Magento’s standard layout XML, UI listing, data provider, and controller ACL. Hyvä Admin discovers supported listings automatically, including standard toolbar controls and the `as`, `before`, and `after` placement attributes. Standard `system.xml` configuration fields also translate from Magento’s prepared form. [Translation coverage](../../AdminCompatibility/README.md)

For alpha, `Hyva_AdminCompatibility` owns Magento Open Source and selected Adobe Commerce adapters. Hyvä Commerce and Dashboard widget adapters live in separate packages. Mage-OS modules and third-party modules use automatic translation and the shared fallback. Maintainers can ship their own adapters using the same contracts.

The [Vendor Item sample](../../../examples/vendor-item/README.md) runs in stock Magento on its own. Its companion adds a native renderer, validation, and an optional panel, while both admin themes use the same Save controller. For a module built for Hyvä Admin, own the route and compose its view from native layout blocks.

## Adapt one control

In developer mode, filter the console for `[Hyvä Admin]` when a page falls back. The warning identifies the route, how Magento rendered it, and the reason. For example, `config-unsupported-frontend-model` names the `system.xml` field and PHP class to adapt.

- Register a [configuration field renderer](../../AdminCompatibility/Model/Config/Renderer/FieldRendererInterface.php) in the [renderer registry’s](../../AdminCompatibility/Model/Config/RendererRegistry.php) `frontendModels` DI argument, keyed by the original frontend model’s class. Continue to use the prepared value, settings, and original save.
- Register a [legacy grid column renderer](../../AdminCompatibility/Model/Grid/Column/LegacyRendererInterface.php) in [LegacyColumns](../../AdminCompatibility/Model/Grid/LegacyColumns.php) under a unique key in `renderers`. The renderer decides which prepared columns it supports. Other columns continue through the shared grid.
- Register [native form fields and validators](../../../docs/form-extensions.md) when a custom control participates in the original Save. Use a named optional slot for independent panels and actions.
- Add blocks, scripts, and templates in `view/adminhtml/layout/hyva_<handle>.xml`. That handle can also run on the compatibility shell. Attach native controls to named blocks that exist on the native layout. Child themes can override those controls through Magento inheritance.
- Ship Tailwind styles as a module fragment. Register the source and compiled stylesheet in `view/adminhtml/tailwind/hyva-admin.json` and use the shell’s tokens. [Admin asset registration](../view/adminhtml/tailwind/README.md)

## Own a route

For a custom workflow, declare its Magento full action name and ACL in `etc/adminhtml/di.xml` and build its layout in `view/adminhtml/layout/hyva_vendor_feature_record_index.xml`.

```xml
<type name="Hyva\AdminFoundation\Plugin\SelectTheme">
    <arguments>
        <argument name="routes" xsi:type="array">
            <item name="vendor_feature_record_index" xsi:type="string">Vendor_Feature::records</item>
        </argument>
    </arguments>
</type>
```

If the route can only render certain records or controls natively, register a [theme-aware capability object](../../AdminFoundation/Model/Routing/ThemeRouteCapabilityInterface.php) as the DI item instead. Check the original ACL and inspect the prepared page in `prepareForTheme()`. Returning `false` lets the shared fallback handle that request. Reuse Magento’s providers and send writes through the original signed controllers.

Test with the adapter enabled and disabled, and with a role that lacks access to the original action.
