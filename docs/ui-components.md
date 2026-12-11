# Shared UI components

Building blocks shared by the record pages (product, category, CMS, configuration…). Each entry says what the
component is, where it lives and how to print it. Reuse these before building your own; add an entry here (append
only) when you add a shared component.

## Section frame

`Hyva\AdminCompatibility\Ui\SectionFrame` – the section of a record page in the Framed, inset style: a grey frame
(`bg-subtle`, 1px line, `rounded-panel`) with the section's title in its band, and the section's cards 4px in, on
the surface colour, as one white block. Cards are separated by a 1px line; the first card takes the block's top
corners, the last its bottom corners. Sections stack 20px apart and each one is an entry in the page's section index.

| Constant | Use |
| --- | --- |
| `FRAMES` | the stack of sections |
| `FRAME` | one section (give it an `id` for the section index) |
| `BAND`, `TITLE`, `DESC` | the band with the section title and an optional one-line description |
| `CARDS` | the white block holding the cards |
| `CARD` | one card (a container: `FIELD_GRID` responds to its width) |
| `CARD_HEAD`, `CARD_TITLE`, `CARD_DESC`, `CARD_ACTIONS` | optional card head: title, description, buttons on the right |
| `CARD_BODY` | the card's content (fields stacked 16px apart) |
| `FIELD_GRID` | two columns of fields, one under 560px; `col-span-full` spans both |

The page shell prints the frame, band and block; a section's own template (variants, bundle items, related
products, category products…) prints only its `CARD`s and never its own section heading or outer panel.

```php
<?php use Hyva\AdminCompatibility\Ui\SectionFrame; ?>
<div class="<?= $escaper->escapeHtmlAttr(SectionFrame::FRAMES) ?>">
    <section id="product-section-price" class="<?= $escaper->escapeHtmlAttr(SectionFrame::FRAME) ?>"
             aria-labelledby="product-section-price-title">
        <div class="<?= $escaper->escapeHtmlAttr(SectionFrame::BAND) ?>">
            <h2 id="product-section-price-title" class="<?= $escaper->escapeHtmlAttr(SectionFrame::TITLE) ?>">
                <?= $escaper->escapeHtml(__('Price')) ?>
            </h2>
        </div>
        <div class="<?= $escaper->escapeHtmlAttr(SectionFrame::CARDS) ?>">
            <section class="<?= $escaper->escapeHtmlAttr(SectionFrame::CARD) ?>">
                <header class="<?= $escaper->escapeHtmlAttr(SectionFrame::CARD_HEAD) ?>">
                    <h3 class="<?= $escaper->escapeHtmlAttr(SectionFrame::CARD_TITLE) ?>">
                        <?= $escaper->escapeHtml(__('Selling price')) ?>
                    </h3>
                </header>
                <div class="<?= $escaper->escapeHtmlAttr(SectionFrame::CARD_BODY) ?>">
                    <div class="<?= $escaper->escapeHtmlAttr(SectionFrame::FIELD_GRID) ?>">…fields…</div>
                </div>
            </section>
            <section class="<?= $escaper->escapeHtmlAttr(SectionFrame::CARD) ?>">…</section>
        </div>
    </section>
</div>
```

A table or list that ends the last card follows the block's inner corners: `CARDS` rounds the last child of the
last card. If the table sits deeper (inside a wrapper), give its scroll wrapper `overflow-hidden` or round the outer
cells of its last row with `rounded-b-[calc(var(--radius-control)-1px)]`, and drop the last row's bottom line.

## Choice cards

`Hyva\AdminCompatibility\Ui\ChoiceCards` + `Hyva_AdminCompatibility::ui/choice-cards.phtml` – one of a few (2–5)
options that each need a short explanation (design system Choice cards, record inputs I-11): white cards with a
hairline, a title, one line of text, an optional icon and a radio mark; the chosen card is tinted with an accent
edge. Short labels without explanations are choice chips instead (the shared picker does that for a select). Use
icons for every card in a group or for none.

The cards are native radios inside labels, so arrow keys, Space, focus rings, `disabled` and form reset work without
a script, and what is posted stays Magento's:

- **Posting itself:** give the group the field's `name`; the checked card posts `name=value`, exactly what the
  select it replaces would post. When no option matches `value`, the first available option is checked, as a select
  would.
- **Driving a select already on the page:** give the select's `id` in `select` (and hide the select, for example
  with `hidden`). The cards then belong to no form and post nothing; `picker.js` (loaded on every native form) copies
  a picked card to the select and fires `input` and `change` on it, and moves or disables the cards when the select
  changes or is disabled elsewhere (reset, restored draft, "Use default value"). Use this where other scripts read
  the select.

```php
<?php use Hyva\AdminCompatibility\Ui\ChoiceCards; ?>
<?= /* @noEscape */ ChoiceCards::render($block, [
    'id' => 'product-shipment-type',           // fieldset id; card inputs get id-0, id-1…
    'label' => __('Ship the items'),           // the legend; 'labelHidden' => true keeps it for screen readers only
    'name' => 'product[shipment_type]',        // or 'select' => 'id-of-the-select-it-drives'
    'value' => $field['value'],
    'columns' => 2,                            // optional: at most two columns (one under ~400px)
    'help' => __('…'),                         // optional line under the cards
    'disabled' => false,                       // optional
    'options' => [                             // Magento option arrays or [value => label]
        ['value' => '0', 'label' => __('Together'), 'description' => __('In one parcel, as one product'),
         'icon' => 'catalog/package'],
        ['value' => '1', 'label' => __('Separately'),
         'description' => __('Each item ships on its own, from its own stock'), 'icon' => 'catalog/boxes'],
    ],
]) ?>
```

`$block` is any `Template` block (the template's own `$block` is fine). For markup a script builds (a dialog's radio
tiles), use the class constants directly: `GROUP`, `LEGEND`, `CARDS` / `CARDS_2`, `CARD` (the `<label>`), `INPUT`
(the radio, `sr-only`), `ICON`, `TEXT`, `TITLE`, `DESC`, `MARK` with `MARK_ICON` (Icons `compatibility/check`,
`stroke-width` 3). `ChoiceCards::options($options, $value)` returns the normalised option list the template prints.

## Menu

A short list of actions that opens from a button (the actions of a record, a row's "⋯", a card's overflow). Classes
in `Hyva\AdminShell\Ui\ControlClasses`:

| Constant | Use |
| --- | --- |
| `VIEW_MENU` | the menu surface (`popover`): at least 224px, 6px inside, laid out only while open |
| `VIEW_MENU_LABEL` | an optional first line naming the record ("Order #D1047"), `aria-hidden` when it repeats the menu's label |
| `VIEW_MENU_ITEM` | an item; add `group/item` so its icon follows the hover |
| `MENU_ICON` | the item's 16px leading icon (every item in the menu has one, or none has) |
| `VIEW_MENU_SEPARATOR` | an `<hr>` before the destructive group |
| `VIEW_MENU_ITEM_DESTRUCTIVE` | Delete, Cancel…: red, last, after the separator; its icon takes `MENU_ICON_DESTRUCTIVE` |
| `ROW_MORE` | the row "⋯" trigger: a 30px icon button on a white plate, shown while its row (`group/row`) is hovered or has focus, while its menu is open (`aria-expanded`), while the grid is used from the keyboard (`data-grid-keys` on an ancestor) and always on touch screens |

Put the menu right after its trigger and load `Hyva_AdminCompatibility::js/grid-actions.js`, which positions it,
keeps `aria-expanded` in step and, for `role="menu"`, gives it the keyboard: arrow keys move and wrap, Home and End
jump, a letter jumps to the next item starting with it, Tab and Escape close it and focus returns to the trigger.
Items that open the shared confirmation dialog are buttons with `data-grid-action-post` or `data-grid-action-get`,
`data-grid-action-title` and `data-grid-action-message` (see `grid/cell/actions.phtml`).

```php
<button type="button" class="<?= $escaper->escapeHtmlAttr(ControlClasses::ROW_MORE) ?>" aria-haspopup="menu"
        aria-expanded="false" aria-label="<?= $escaper->escapeHtmlAttr(__('Actions for %1', $name)) ?>"
        popovertarget="record-7-actions" data-grid-actions-trigger data-admin-tooltip>
    <?= $icons->ellipsisHtml('size-4') ?>
</button>
<div id="record-7-actions" popover="auto" role="menu" data-grid-actions-menu
     aria-label="<?= $escaper->escapeHtmlAttr(__('Actions for %1', $name)) ?>"
     class="<?= $escaper->escapeHtmlAttr(ControlClasses::VIEW_MENU) ?>">
    <a role="menuitem" class="<?= $escaper->escapeHtmlAttr(ControlClasses::VIEW_MENU_ITEM) ?> group/item" href="…">
        <?= $icons->renderHtml('compatibility/pencil', ControlClasses::MENU_ICON) ?> <?= $escaper->escapeHtml(__('Edit')) ?>
    </a>
    <hr class="<?= $escaper->escapeHtmlAttr(ControlClasses::VIEW_MENU_SEPARATOR) ?>">
    <button type="button" role="menuitem" class="<?= $escaper->escapeHtmlAttr(ControlClasses::VIEW_MENU_ITEM_DESTRUCTIVE) ?>" …>
        <?= $icons->renderHtml('menu/trash-2', ControlClasses::MENU_ICON_DESTRUCTIVE) ?> <?= $escaper->escapeHtml(__('Delete')) ?>
    </button>
</div>
```

### Grid row actions

Every row of the shared grid has one "⋯" menu (`grid/cell/actions.phtml`, ordered by
`Hyva\AdminCompatibility\ViewModel\GridRowMenu`): the action that opens the record first, then every other row action
Magento or a module declares, in their order (Quick edit follows the first), then destructive actions (delete, remove,
cancel, void…) in red after a rule. Icons come from each action's key and label. When a listing has no row delete
but a plain bulk delete, the menu offers Delete for the row: it posts the bulk action's own URL, fields and
confirmation with this record as the whole selection, so the ACL stays Magento's. Clicking the row still opens it.

## Grid icon columns

A listing can show a select column's options as icons, with the option's label as the tooltip and accessible name.
Declare `icon_columns` with the listing's other presentation options (`DiscoveredListing` `presentation`, or the
`hyva.admin.grid` block's arguments in a `hyva_<handle>.xml` layout): column → option value → icon name, or an array
with `icon` and `muted` (hint colour, for "off" values). An option without a mapping, a multi-value cell and a
missing icon show the text as before; sorting, filtering, column choice and export are unaffected.

```xml
<item name="product_listing" xsi:type="array">
    <item name="icon_columns" xsi:type="array">
        <item name="type_id" xsi:type="array">
            <item name="simple" xsi:type="string">catalog/package</item>
            <item name="configurable" xsi:type="string">catalog/boxes</item>
        </item>
        <item name="visibility" xsi:type="array">
            <item name="1" xsi:type="array">
                <item name="icon" xsi:type="string">catalog/eye-off</item>
                <item name="muted" xsi:type="boolean">true</item>
            </item>
        </item>
    </item>
</item>
```

Products ships Type (`catalog/package`, `boxes`, `package-open`, `layers`, `calendar-check`, `download`) and
Visibility (`catalog/eye`, `layout-grid`, `search`, `eye-off`). A module adds its own product type by adding an item
under `type_id` with a `Vendor_Module::name` icon.

## Data table in a card

`Hyva\AdminCompatibility\Ui\DataTable` – a table that fills a section card edge to edge (variants, bundle items,
linked products…): `SCROLL` (sideways scroll on narrow screens), `TABLE`, `HEAD_CELL`, `ROW` (hover tint, `group/row`
for `ControlClasses::ROW_MORE`, a row with `data-off` is toned down), `CELL`, `NUM` (right-aligned tabular numbers),
an identity cell (`IDENTITY`, `THUMB` 48px, `NAME_LINK` – the name as a quiet link to the record – or `NAME`, and `SUB`
for the SKU line), `MORE_CELL` for the row "⋯" menu and `BADGE` / `BADGE_INFO` for "Disabled" / "New" on the SKU line.
Give rows `data-off-page:hidden` when the table is paged.

Footer: `templates/ui/table-pager.phtml` with `js/ui-table-pager.js` (load it in the page's layout head). It pages
rows that are all on the page: put `data-pager-scope` on a common ancestor and `data-pager-rows` on the `<tbody>`;
rows with `hidden` are not counted, rows on other pages get `data-off-page`. Rows added or hidden later are picked up
on their own; the page-size select is never posted and never marks the form as changed.

```php
<?= $block->getLayout()->createBlock(Template::class)->setTemplate('Hyva_AdminCompatibility::ui/table-pager.phtml')
    ->setData('pager', ['one' => __('1 variant'), 'many' => __('%1 variants'), 'size' => 20,
        'sizes' => [20, 30, 50, 100], 'label' => $tableLabel, 'count' => $count])->toHtml() ?>
```

## Value pill

`Hyva\AdminCompatibility\Ui\ValuePill` – an attribute value as a quiet outlined pill (`PILL`), with a 12px swatch
(`SWATCH`) when it has one: an `<svg viewBox="0 0 12 12"><circle cx="6" cy="6" r="6" fill="#hex"/></svg>` for a colour
(no inline style needed) or an `<img>` for an image swatch. `OPTION`, `NAME` and `PILLS` lay out an option's name
followed by its values. `Model\Product\ConfigurableSwatches::forOptions()` returns Magento's visual swatches by
option ID (none when the attribute has no visual swatches). Used by the variants section
(`product/widgets/configurations.phtml`).

## Product collections: add or restyle a kind

Custom options, related products / up-sells / cross-sells, grouped products, bundle items, downloadable files, tier
prices and module link lists (Linked Products) all render through one pipeline: a section translator returns
`CollectionTranslator::section()` (template `Hyva_AdminCompatibility::product/collection.phtml`, never rename it:
drafts and rejected-save recovery key on it), and `product-collections.js` draws the rows from the JSON spec and keeps
the posted hidden inputs (`[data-collection-payload]`) in step. The section's **kind** picks its presentation:

| Kind | Collections | Partial (`templates/product/collection/`) | Script |
| --- | --- | --- | --- |
| `grouped` | `links[associated]` | `grouped.phtml` | `product-collection-grouped.js` |
| `related` | every `links[…]` list with no settings per row (related, up-sell, cross-sell, Linked Products, a module's link mode) | `related.phtml` | `product-collection-related.js` |
| `bundle` | `bundle_options[bundle_options]` | `bundle.phtml` | — (generic) |
| `downloadable` | a section with `data.downloadable` | `downloadable.phtml` | `product-collection-downloadable.js` (the "downloadable product" switch) |
| `options` | `product[options]` | `options.phtml` | — (generic) |
| `list` | anything else (tier prices, listing pickers, unknown) | `list.phtml` | — (generic) |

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
`{ wrapper, input }`), `thumbnail(url)`, `sourceReadout(items, label)`; `changed()` (after you change `rows`: syncs
the payload and tells the page), `sync()` (payload only), `announce(message)` (the section's alert);
`orderRows(collection, rows)` (renumbers `orderKey` from `orderStart`), `deleteRow(collection, row, rows, index)`;
`openPicker(collection, rows, afterAdd, opener)` (the collection's product picker); `reorderer({ cards, rows,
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
  (`Hyva\AdminCompatibility\Ui\SectionFrame`, above).
- Unknown collections keep the generic rendering; a kind script that is missing must leave the section working.

## Record field labels (Text inputs)

`product/field.phtml` (the field renderer of every native form) prints the label above the control in
`ControlClasses::FIELD_LABEL`. Required fields carry no marker (they keep `required` and validation); a field that
may stay empty ends its label with "(optional)" in `ControlClasses::OPTIONAL_MARK`. Switches, two- or three-option
choices, selects without an empty option, read-only values and the category selector get no marker. A field array
may set `hideOptional` to drop it. Templates that print their own labels use the same two constants.

## Input group with addon

A unit, currency or address joined to an input (Record inputs I-03, I-04). `field.phtml` prints it for any text
input whose field array has `addBefore` (Magento's `addbefore`: currency) or `addAfter` (`addafter`: the weight
unit, shown as "kg"/"lb"); `ViewModel\FieldAddons` adds the storefront address before a product's or category's URL
key. The addon is part of the input's description, and a click on it focuses the input (`ui-fields.js`).

```php
<div class="<?= $escaper->escapeHtmlAttr(ControlClasses::INPUT_GROUP) ?>">
    <span class="<?= $escaper->escapeHtmlAttr(ControlClasses::ADDON_BEFORE) ?>" id="price-before" data-input-addon><span>€</span></span>
    <span class="<?= $escaper->escapeHtmlAttr(ControlClasses::INPUT_IN_GROUP) ?>">
        <input class="<?= $escaper->escapeHtmlAttr(ControlClasses::INPUT . ' rounded-s-none tabular-nums') ?>" aria-describedby="price-before" …>
    </span>
</div>
```

`ADDON_AFTER` goes after the input's span, with `rounded-e-none` on the input. The URL key's redirect switch
(`url_key_create_redirect`, same name and value) is relabelled "Redirect the old URL when this changes" and sits
full width under the URL key.

## Counter

"43 of 60" on the hint line of a text input or textarea with a recommended length (I-02, I-05); amber
(`data-over`) past it, never blocking. `field.phtml` adds it to `meta_title` (60) and `meta_description` (160), or to
any field array with `recommendedLength` (and `recommendedHint`). Elsewhere: put `data-ui-count="60"`,
`data-ui-count-text="%1 of %2"` and `data-ui-count-over="…"` on the input, and in its hint
(`ControlClasses::FIELD_COUNT`) a `<span class="ControlClasses::COUNT" data-ui-count-for="<input id>">` plus an
empty `<span class="sr-only" role="status" data-ui-count-status="<input id>">`. Screen readers hear only the crossing
of the recommendation. Script: `AdminCompatibility::js/ui-fields.js` (every shell page).

## Search result preview

`templates/ui/search-preview.phtml`: how the record may look in search results (site › path › URL key, title,
description), updated live from the fields of its form, found by `data-product-field-code` (title: `meta_title`, then
`name`/`title`; description: `meta_description`; key: `url_key`/`identifier`, else the name as a slug).
`field.phtml` prints it inside the `meta_description` field, so it follows that field wherever a page shell moves
it (product, category and CMS page SEO sections). To print it elsewhere, set block data `search_preview`
(`site`, `path`, `title`, `text`, `key`, `id`; `FieldAddons::preview($field)` gives `site` and `path`) and fetch
the template from the same block.

## Category tokens

The category selector field (`ViewModel\CategorySelector::fieldAttribute()`) takes `appearance => 'tokens'` for the
Record inputs I-19 field: a select-looking box (it opens the category picker), each category a token with its path
as a quiet key ("Living Room › **Seating**", root left out), and `summary => ['one' => …, 'many' => '%1 …']` for the
line under it. The product's Categories field uses it; the posted `product[category_ids][]` is unchanged.

## Code textarea

A textarea for layout XML (`custom_layout_update`, `layout_update_xml`, `validate-xml`, or a field array with
`code`) gets `ControlClasses::CODE_TEXTAREA` (mono font), no spell check and no counter.

## Date range

Magento's date pairs (`news_from_date`/`news_to_date`, `special_from_date`/`special_to_date`,
`custom_design_from`/`custom_design_to`) show as one field: one label ("Show as new"), the two real date inputs
side by side with an en dash, each with an aria-label for its end, and a help line. `field.phtml` marks the start
field with `data-ui-date-range="<end code>"` (+ `-label`, `-hint`, `-from`, `-to`); `ui-fields.js` joins them when
both are plain (no Use Default Value); without the script they stay two fields. Names, formats and posting are
unchanged.

## Repeating rows

`Hyva\AdminCompatibility\Ui\RepeatingRows` (I-21): `FRAME` (container), `HEAD` (column headings from 35rem),
`ROWS`, `ROW`, `CELLS` (+ the template's own `@min-[35rem]:grid-cols-[…]`), `FIRST` (the cell that takes its own
line under 35rem), `REMOVE` (icon button, neutral at rest, red on hover; Lucide `menu/trash-2`), `ADD` (tertiary
"+ Add a …" under the rows), `EMPTY`. Every input has a label naming its row ("Price, row 2"), renumbered after
adds and removes. Used by `product/amount-rows.phtml` (gift card amounts); the tier price table
(`product/collection*.phtml`) can adopt the same constants.
