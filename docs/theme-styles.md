# Change the admin's look with layout XML

The look of the shared parts of the admin (buttons, inputs, labels, panels, dialogs, menus, section frames, cards, tables, pickers…) is a list of Tailwind classes with a name, such as `control.input` or `section-frame.card`. An admin theme or a module changes any of them with layout XML: no plugin, preference, class rewrite or template override.

```xml
<!-- app/design/adminhtml/Acme/operations/Hyva_AdminShell/layout/hyva_admin_styles.xml -->
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <referenceBlock name="hyva.admin.styles">
            <arguments>
                <argument name="styles" xsi:type="array">
                    <item name="panel" xsi:type="string">ha-panel rounded-none border-2 border-black bg-white p-6</item>
                    <item name="button.primary" xsi:type="array">
                        <item name="remove" xsi:type="string">bg-action border-action</item>
                        <item name="add" xsi:type="string">bg-black border-black</item>
                    </item>
                </argument>
            </arguments>
        </referenceBlock>
    </body>
</page>
```

Clean the layout cache (`bin/magento cache:clean layout`) after editing the file. The next page uses the new classes, and the stylesheet build compiles them (see [Build](#build)).

## Find a name

```sh
bin/magento hyva:admin:styles:list                       # every public style with its default
bin/magento hyva:admin:styles:list "section-frame.*"     # a group; patterns use *
bin/magento hyva:admin:styles:list panel                 # a name or alias
bin/magento hyva:admin:styles:list --parts "*button*"    # include the private parts other styles are built from
bin/magento hyva:admin:styles:list --theme Acme/operations --overridden   # what a theme changes, and its result
bin/magento hyva:admin:styles:list --json
```

The command also reports override names that match no style.

### Naming

Every string constant of a registered class is a style named `<prefix>.<constant in kebab case>`:

| Class | Prefix | Example |
| --- | --- | --- |
| `Hyva\AdminShell\Ui\ControlClasses` | `control` | `INPUT` → `control.input`, `PRIMARY_BUTTON` → `control.primary-button` |
| `Hyva\AdminShell\Ui\AppearanceClasses` | `appearance` | `OPTION` → `appearance.option` |
| `Hyva\AdminCompatibility\Ui\SectionFrame` | `section-frame` | `CARD_HEAD` → `section-frame.card-head` |
| `Hyva\AdminCompatibility\Ui\ColourField` | `colour-field` | `PANEL` → `colour-field.panel` |
| `Hyva\AdminCompatibility\Ui\PickerConfig` | `picker` | `CHIP` → `picker.chip` |

The other AdminCompatibility `Ui` classes follow the same rule: `record-header`, `section-index`, `editor-row`, `choice-cards`, `data-table`, `value-pill`, `product-list`, `repeating-rows`, `sortable-list`, `form-card`, `tree`, `card-empty`, `advanced-card`, `date-picker`, `image-row`, `image-upload`, `image-gallery`, `file-tile`, `editor-toolbar`. A constant added to one of these classes is a style straight away.

Private constants are styles too. They are the parts other styles are built from, for example `control.button-frame` (the shape every button shares) and `control.primary` (the primary colours). `ControlClasses::button()` adds a few parts no constant holds: `control.button-size-small|large|xl` (height, radius and text size), `control.button-padding[-small|-large|-xl|-link]` and `control.button-width[-small|-large|-xl]` (an icon button's width).

### Aliases

Short names for the styles a theme changes first. An alias and its style are the same thing.

| Alias | Style | Alias | Style |
| --- | --- | --- | --- |
| `button` | `control.button-frame` | `panel` | `control.panel` |
| `button.size`, `button.size.small`… | `control.button-size`… | `card`, `card.head`, `card.title`, `card.body` | `section-frame.card`… |
| `button.primary`, `.secondary`, `.quiet`, `.link`, `.tinted`, `.destructive` | `control.primary`… | `section`, `section.title`, `section.cards` | `section-frame.frame`… |
| `input` | `control.input-base` | `dialog`, `dialog.head`, `.title`, `.description`, `.body`, `.foot`, `.close` | `control.dialog`… |
| `textarea`, `label`, `field-label`, `help`, `help.error` | `control.…` | `menu`, `menu.item`, `menu.item.destructive`, `menu.label`, `menu.separator` | `control.view-menu`… |
| `checkbox`, `switch` | `control.check`, `control.switch` | `heading`, `tabs`, `tab` | `control.heading`… |

## Override, add or remove

An item in the `styles` argument changes the style it names:

| Item | Effect |
| --- | --- |
| `<item name="panel" xsi:type="string">…</item>` | Replaces the classes. |
| `<item name="panel" xsi:type="array"><item name="add" …>ring-2 ring-black</item></item>` | Appends the classes that are not there yet. |
| `<item name="panel" xsi:type="array"><item name="remove" …>rounded-panel p-*</item></item>` | Removes classes; `*` matches any characters (`p-*` removes `p-5`, not `px-4`). |
| `<item name="panel" xsi:type="array"><item name="value" …>…</item><item name="add" …>…</item></item>` | Replaces, then removes, then adds. |
| `<item name="panel" xsi:type="null"/>` | Back to the default, undoing what an earlier file did (a parent theme or a module). |

Files apply in Magento's layout order: modules in their sequence order, then `Hyva/admin`, then each child theme down to the active one. Each item applies on top of the result so far, so a child theme can add to what its parent theme replaced.

### Parts reach the styles built from them

A style written as a concatenation of other styles is rebuilt from their current values. `control.primary-button` is `control.button-frame` + `control.button-size` + `control.button-padding` + `control.primary`, so an override of `button.primary` changes `PRIMARY_BUTTON`, every `button('…', 'primary')` and every component built on them; an override of `button` changes every button's shape. An item on a composite style applies after its parts. With no overrides, every style is its constant, byte for byte.

Keep the `ha-` classes (`ha-panel`, `ha-button`, `ha-input`…) when you replace a style: scripts and a few CSS rules find elements by them.

## From a module

A module ships the same file as `view/adminhtml/layout/hyva_admin_styles.xml`. Its classes are compiled only when the module has a [stylesheet manifest](../src/AdminShell/view/adminhtml/tailwind/README.md) that scans its layout folder, for example `"view/adminhtml": ["phtml", "xml"]`.

A module can also name its own styles: register the class that holds its constants, then use the names in its templates.

```xml
<!-- etc/di.xml -->
<type name="Hyva\AdminShell\Model\Styles\Catalog">
    <arguments>
        <argument name="holders" xsi:type="array">
            <item name="acme-board" xsi:type="string">Acme\Board\Ui\BoardClasses</item>
        </argument>
        <argument name="aliases" xsi:type="array">
            <item name="board" xsi:type="string">acme-board.panel</item>
        </argument>
    </arguments>
</type>
```

## In templates and PHP

```php
<?php
use Hyva\AdminShell\Ui\Styles;
/** @var \Hyva\AdminFoundation\Model\ViewModelRegistry $viewModels */
$styles = $viewModels->require(Styles::class);
?>
<section class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.card')) ?>">
    <button type="button" class="<?= $escaper->escapeHtmlAttr($styles->button('small', 'primary')) ?>">…</button>
</section>
```

`get()` takes a name or an alias. An unknown name throws in developer mode, and in production logs a warning and returns no classes. In PHP, inject `Hyva\AdminShell\Ui\Styles` in the constructor. The constants stay where the look is defined; print them through `Styles` so a theme can change them. `dev/styles-codemod.php` moves templates and classes from the constants to `Styles` (run it from the Magento root; add `--write` to apply).

## In scripts

A script that builds markup reads the same styles from `window.hyvaAdminStyles` (`Hyva_AdminShell::js/style-classes.js`, loaded on every Hyvä Admin page):

```js
input.className = hyvaAdminStyles.get('control.input');
remove.className = hyvaAdminStyles.button('small', 'quiet', true);
```

The page prints only the names its scripts ask for. Add yours to the `names` argument of the shell's `hyva.admin.style.classes` block, in the layout file that adds your script: a name (`control.input`), every public style of a prefix (`picker.*`) or a button (`button(small,quiet,icon)`).

```xml
<referenceBlock name="hyva.admin.style.classes">
    <arguments>
        <argument name="names" xsi:type="array">
            <item name="acme-chip" xsi:type="string">picker.chip</item>
        </argument>
    </arguments>
</referenceBlock>
```

A component that already passes its classes in a data attribute (`data-picker-classes`) keeps doing so; build the attribute from `$styles` and read it with `hyvaAdminStyles.from(element, 'data-picker-classes')`.

## Build

The stylesheet build reads Tailwind classes from the `layout` folders of each child theme between the active theme and `Hyva/admin`, and from modules with a manifest that scans `xml`. The classes in `hyva_admin_styles.xml` are therefore compiled like those in templates. A class you remove from a default stays in the stylesheet because the constant still contains it; that costs a few bytes and changes nothing on the page.

## Which pages and requests

The overrides come from the `hyva_admin_styles` handle, which is never part of a page. `Styles` merges it on its own through Magento's layout processor for the admin theme whose stylesheet the request uses, and caches the result with the layout. Native pages, original pages shown in the compatibility shell, AJAX fragments (grid reloads, category tree branches, pickers, dialogs) and the console all get the same result, whatever handles the request loaded. Nothing is added to Magento's original admin pages.

## What layout XML cannot reach

- **One-off classes written in a template.** Only named styles can be overridden. Most templates also carry layout utilities of their own (`grid gap-3`, `mt-1`) that are not named. Change those with a template override, or ask for the part to become a named style.
- **Design tokens.** Colours, radii, shadows, font sizes and densities are CSS custom properties in `Hyva_AdminShell::tailwind/theme.css`, shared by every utility. To change the accent colour or every panel's radius, override the token in the theme's stylesheet rather than each style.
- **Magento's original pages in the compatibility shell.** Their controls are styled by the hand-written `css/compatibility-*.css`, keyed on Magento's own classes. Add a theme stylesheet (`<head><css src="css/operations.css"/></head>`) for those.
- **Class strings composed in PHP helpers or scripts that have not moved to `Styles`.** Until a helper takes the `Styles` instance, its output keeps the constants.
