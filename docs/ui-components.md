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
It is not offered when other rows of the listing have their own Delete (a row without one cannot be deleted), and it
always asks first, even when the bulk action posts without asking. A listing with no row actions at all still gets the
"⋯" when it has such a bulk delete (newsletter subscribers). A legacy grid whose rows only link to an edit page with a
Delete can declare it in `LegacyGrid`'s `rowDeletes` (di.xml, keyed by the grid's layout name: route, request param,
row id field, row name field, optionally `when` row field values); the route also needs its ACL in `RowActions`'
`postResources`. Catalog and cart price rules, tax rules, ratings, attribute sets, user roles and (merchant-added) product attributes use it.
An optional `guard` (`Model\Grid\RowDelete\GuardInterface`) leaves Delete out for records Magento always refuses:
the entity type's default attribute set, and a role the signed-in administrator has.

A listing can add to its row menu with the `row_menu` presentation option, next to `icon_columns`
(`GridRowExtras`): `label` heads the menu (`Order #%1`, %1 is the row's primary value), `labels` renames its own row
actions (`view` → View order), and `actions` adds items in order. An item with `bulk` posts one of the listing's bulk
actions (its key) for this row alone, with the bulk action's URL, fields and ACL; a download (PDF) runs at once, others
ask with the item's `confirm` (`title`, `message`, %1 is the record) or the bulk action's own message. An item with
`route`, `params` (request param → row field, `massaction_id` for the row's id) and `resource` (ACL) links there; with
`confirm` it asks first and then opens the URL (Magento's own `confirmSetLocation`). Either can take a `guard`
(`Model\Grid\RowMenu\RowGuardInterface`, given the row and the page's rows) that decides per row. An item missing its
bulk action, its ACL or a param value is left out. Orders use it for View order, Print packing slip (orders with a
shipment), Resend confirmation (`sales/order/email`, `Magento_Sales::email`) and Cancel order… (states Magento can
cancel); invoices, shipments and credit memos for View and Print.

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

Products ships Type (`catalog/package`, `boxes`, `package-open`, `layers`, `calendar-check`, `download`, and `gift` for
Adobe Commerce gift cards) and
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

## Default choice

`Hyva\AdminCompatibility\Model\Form\FieldPresentationInterface` + `picker.js` (`data-picker-toggles`) – a field shown
as a dropdown of toggles (design system Default choice, record inputs I-10): a head with the question and an "n of m"
count, one row per option with a Toggle (and a star when one option is the default), and a short note. The stock
select stays in the form and is the only thing posted; the control writes to it and fires `input` and `change`, so
scope hints, "Use default value", drafts, reset and save keep working. When the field's options are not the ones the
hint expects, the field keeps the normal select.

Two modes:

- **Values** (product Visibility): a single select whose option values each stand for a set of rows on. The hint
  lists the rows and, under `values`, which rows each option value means; the option values must match exactly.
  `none` is the button text when every row is off.
- **Default** (category sort options): a multiselect for "which" plus a second select, named in `default`, for "which
  one first". Each row's star sets the default select; the default's toggle and the last toggle on stay on. The
  default select's field is hidden, and its "Use Config Settings" follows the list's (both are still posted).

A hint is declarative: add a `FieldPresentationInterface` to `FieldExtensions`' `presentations` in
`etc/adminhtml/di.xml`. `present()` gets the field's UI component configuration and returns `null` (not this field) or
hints merged into the field array; `product/field.phtml` prints `toggles` as `data-picker-toggles`.

```php
public function present(array $configuration): ?array
{
    if (($configuration['dataScope'] ?? '') !== 'visibility') {
        return null;
    }
    return ['toggles' => [
        'heading' => (string) __('Shoppers find it in'),
        'none' => (string) __('Not visible individually'),
        'note' => (string) __('Both off: sold only as a variant of another product.'),
        'rows' => [['key' => 'catalog', 'label' => (string) __('Catalog'), 'description' => (string) __('Category pages')], …],
        'values' => ['1' => [], '2' => ['catalog'], '3' => ['search'], '4' => ['catalog', 'search']],
    ]];
}
```

For default mode return `'default' => '<name of the default select>'`, with optional `descriptions` by option value
and `first` ("%1 first", shown in the button). Labels for the star come from `PickerConfig::labels()`.

## Record header

`Hyva\AdminCompatibility\Ui\RecordHeader` holds the parts of a record page header (Page header, Record and Scoped
editor presets). The product page uses it in `product/toolbar/frame.phtml`.

| Constant | Part |
| --- | --- |
| `HEADER`, `TOP`, `LEFT` | The header (`@container/header`), its title side and actions; under 560px the actions drop under the title |
| `LEAD`, `BACK`, `BACK_VIEW` | "← Products · Seating": the back link and the grid view it returns to |
| `RECORD_NAV`, `RECORD_STEP`, `RECORD_COUNT` | "‹ 3 of 16 ›"; the count hides under 560px |
| `TITLE_ROW`, `TITLE` | The h1 and its badges (`StatusPill`) |
| `META`, `ID`, `ID_VALUE`, `COPY`, `SEPARATOR`, `DIRTY` | "SKU **X** [copy] · € 549 · 12 in stock · Unsaved changes" |
| `STATUS`, `STATUS_LINK` | One line for a dated state, with a View link |
| `ACTIONS_SLOT`, `ACTIONS` | The actions; one row, right-aligned, left-aligned under the title on phones |
| `SLIMBAR`, `SLIM`, `SLIM_BACK`, `SLIM_TITLE` | The slim bar that slides in once the header has scrolled away |
| `TABS`, `TAB`, `TAB_COUNT` | The header's last row of underline tabs ("Information · Invoices 1 · Shipments 1"); the tabs are links, the current one `aria-current` (`"true"` for a panel on the page, `"page"` for the page itself); the row scrolls sideways and fades at a hidden end while it has `data-scroll-start` / `data-scroll-end` |

The page wrapper is `group/editor`. The slim bar shows while the wrapper has `data-product-slim`, and the unsaved
parts while it has `data-product-dirty`. Wrap a button that hides with the state in a `hidden …:contents` span: a
button's own `inline-flex` would win over `hidden`.

`back-links.js` fills the record navigation. Mark it `[data-admin-record-nav][data-record-id]` with
`data-count="%1 of %2"` and `data-label`, and give it two `[data-admin-record-step="-1|1"]` links, a
`[data-admin-record-count]` and, in the back link, a `[data-admin-back-view]`. Opening a record from a grid
remembers that grid page's records in order. The record shows its place and steps within that page when it was
reached from the grid or from a neighbouring record. At the page's ends the step is `aria-disabled`.

### Order tabs

The order page (`order/view.phtml`, `Model\Sales\OrderTabs`) builds its tabs from Magento's `sales_order_tabs`
block, so a tab another module adds there appears without further work:

- Information comes first and holds the order's cards. Invoices, Shipments, Credit memos, Comments and Transactions
  follow in that order, each only when the admin user may see it (its ACL resource) and the order has at least one;
  the count shows beside the label. An order with nothing but Information shows no tab row.
- A document tab with exactly one record (one invoice, one shipment, one credit memo, one transaction) links straight
  to that record's page and has no panel; with several it opens the panel listing them, each row linking to its page.
  The link is only given when the admin may open that page (`Model\Sales\OrderDocumentLinks`); otherwise the tab
  keeps its panel. Comments is always a panel. Module tabs are unchanged.
- The invoice, shipment and credit memo pages keep their own header (number, state, actions) and show the order's
  row below it (`OrderTabs::forDocument()`, `order/tabs.phtml`) with their own tab `aria-current="page"`:
  Information returns to the order, a tab with one record goes to its page, and any other tab (or the current one
  when the order has several of its kind) to the order with that tab open (`#shipments`). Only Magento's own tabs
  are shown there.
- A module's tab follows, in its `after` order, when its `canShowTab()` is true and `isHidden()` false. A tab block
  whose class includes `ajax` (or `skip_generate_content`) and has a `getTabUrl()` loads that URL by POST, with the
  form key, the first time it opens; any other tab renders its block (or a DataObject tab's `content`) in its panel.
  Loaded markup has its scripts, iframes, objects and embeds removed, so a tab that needs its own scripts should be
  used through the panel's "Open on the original page" link, which opens the stock page on that tab. Blocks inside
  `sales_order_tabs` do not make the page fall back (`StockSalesLayout::prepare()` with `tabSlots`).
- The row is a navigation landmark of links, not a `tablist`, because some of its tabs leave the page: Tab and Enter
  move through and open them. `order-tabs.js` shows one panel at a time and marks its link `aria-current="true"`; the
  open panel is in the URL hash (`#invoices`), so it can be linked to and survives a reload. Without scripts the
  panel links jump to sections shown one after another. On every page the row scrolls sideways when it does not
  fit, with the current tab in view.
- The listing view (`?active_tab=order_invoices`) shows the same row as links, the current one `aria-current="page"`.

To add a tab, add a block to `sales_order_tabs` as for the stock page:

```xml
<referenceBlock name="sales_order_tabs">
    <action method="addTab">
        <argument name="name" xsi:type="string">order_vendor_points</argument>
        <argument name="block" xsi:type="string">vendor_points_tab</argument>
    </action>
</referenceBlock>
```

The tab's id without `order_` becomes its hash (`#vendor-points`).

### Order actions menu icons

The order's "⋯" menu shows an icon beside each action, chosen by the toolbar button's key (its id without
`_button`) in `Model\Sales\ActionIcons`: Edit, Send order email, Hold, Unhold, Reorder, Invoice, Ship, Credit memo,
Cancel and Void have one. A button without an entry shows its label alone. A module names the icon for its own
button through `di.xml` (the `icons` argument of `ActionIcons`, button key => icon name such as `menu/eye`; an
empty name removes a default).

## Section index

`Hyva\AdminCompatibility\Ui\SectionIndex` holds the "On this page" list beside section frames.

- `ROOT`, `HEAD`, `TITLE`, `SEARCH_BUTTON`: the list and its heading. The search button shows from 12 entries
  (sections and cards).
- `LIST`, `ITEM`: one entry per section. The current one has `aria-current="location"` (accent, with a 2px bar). An
  entry gets `data-dirty` once a field in it changed (`DOT` shows) and `data-error` while one is invalid (red).
- `SUB_LIST`, `SUB_ITEM`: the current section's cards, indented; the card in view has `data-on`.

On the product page, `product-navigation.js` keeps these states. Under `page-lg` the index hides, and the header's
More menu lists the sections under "Go to section" (`[data-product-goto]`, `[data-product-toolbar-link]`).

Side-column frames carry `data-product-join="<section id>"`. When the workspace is narrower than the two columns
(64rem), their cards move into that section after its first card, and move back when there is room.

## Product lists

`Hyva\AdminCompatibility\Ui\ProductList` holds the classes of lists of products on a record page and the controls
that fill them. Used by grouped products and related products (`product/collection/grouped.phtml`, `related.phtml`)
and by Manage products.

- Rows: `THUMB_SM` (32px) or `THUMB` (40px) with `IMAGE` over the placeholder icon; `NAME_LINK` (the product's name,
  a quiet link to its page) or `NAME`; `SUB`, the line under the name, with `BADGE` (Disabled) or `BADGE_WARNING`
  (Out of stock) before the SKU.
- Remove: `ControlClasses::button('small', 'quiet', true)` plus `REMOVE`, neutral at rest and red on hover. Removing
  is undone with Cancel or by not saving, so it asks nothing.
- Row actions: `ROW_ACTIONS` is a white plate at the end of a `group/row relative` row with icon buttons (Open
  product, Remove). It shows on hover or focus, and always on touch screens.
- An ordered list with columns (grouped products): `ORDERED` around `ORDERED_HEAD` and `ORDERED_ROW`, both with the
  same `COLUMNS_*` grid; `GRIP` for the grab handle, `ORDERED_CELL` and `ORDERED_NUMBER` for the columns after the
  product. Below 36rem of card width the columns wrap under the product. A row with `data-off` (a disabled product)
  is toned down. A column heading's explanation is a `TIP` button with `data-admin-tooltip`.
- `TITLE_ROW` and `COUNT`: a card title with its count ("Related products 2").

## Related list and Add field

A card's short list of products (related products, up-sells, cross-sells): `ProductList::RELATED` with a
`RELATED_ITEM` per product (a 32px thumbnail, the name as a quiet link, Disabled / Out of stock badges, and remove,
neutral at rest and red on hover), the card's title with its `COUNT`, then the Add field. Past 10 products the list
shows the first 10 and a "Show all N in Manage products" button.

The Add field (`templates/ui/add-product-field.phtml`, `js/ui-add-product-field.js`) finds products by name or SKU
and adds them one at a time. The results show under the field (40px thumbnails, the match in accent, "+ Add" on the
active row, "Added" for products already in the list, the count and the keys in the foot). ↑ ↓ move, Enter or a click
adds, Escape closes the results and nothing else. Typing in it does not mark the form as changed.

```js
const field = window.hyvaAdminAddProductField.create({
    label: 'Add a related product by name or SKU',
    source: window.hyvaAdminProductSelector.listingSource({ url, namespace, params }),
    include: item => item.entity_id !== currentId,
    isAdded: item => ids.has(String(item.entity_id)),
    onAdd: item => { /* add a row */ },
    more: { label: 'Paste SKUs or put the list in order in Manage products', onClick: openManage }, // optional
});
card.append(field.element);   // field.refresh() after the list changed elsewhere, field.close()
```

Print the template once per page (`ProductCollectionKinds::claim('ui:add-product-field')`); Manage products prints it
for its own search.

## Manage products

The products of a list in one dialog (`templates/ui/manage-products.phtml`, `js/ui-manage-products.js`). Add them by
name or SKU (a combobox with a results list: ↑ ↓ move, Enter adds, Escape closes the results first), paste a list of
SKUs (Paste SKUs: found, already in the list and not found, then "Add N products"), put them in order (the
[Reorder rows](form-extensions.md#reorder-rows) list: drag the grip, or Space and the arrow keys), look at the
enabled, disabled or out of stock ones (a view shows when it would leave out some rows; the order changes only in
All), remove some, then Done. Nothing changes on the page until Done; Cancel, Escape and × leave it as it was.

Print the template once per page, after the product selector (`product/selector.phtml`), and load the script:

```php
<?php if ($kinds->claim('ui:manage-products')): ?>
    <?= $block->getLayout()->createBlock(Template::class)
        ->setTemplate('Hyva_AdminCompatibility::ui/manage-products.phtml')->toHtml() ?>
    <script defer src="<?= $escaper->escapeUrl($block->getViewFileUrl('Hyva_AdminCompatibility::js/ui-manage-products.js')) ?>"></script>
<?php endif; ?>
```

```js
const rows = await window.hyvaAdminManageProducts.open({
    title: 'Products in Trio Candlesticks',
    rows,                       // [{ id, name, sku, thumbnail, price, enabled, inStock }]; the same objects come back
    source: { url, namespace, params },          // a product listing, as for the product selector
    toRow: item => ({ id: item.entity_id }),     // a listing item as a new row
    key: row => String(row.id),
    ordered: true,                               // grips and positions
    opener,                                      // focus returns here
});
// rows: the new list in order, or null when cancelled
```

It reads the listing through `window.hyvaAdminProductSelector.listingSource(source)`, so load the selector first
(`api.productSelector()` in a collection kind). Paste SKUs sends the SKUs as `hyva_product_skus`, one per line, at
most 200; `Model\Product\SelectorFields` filters on them exactly, and the listing items carry `is_in_stock`. Grouped
products open it from Add products. The category grid variant (Category products) is not part of it yet.

## Category tree

`Hyva\AdminCompatibility\Ui\Tree` holds the classes of the category tree panel (`category/tree.phtml`,
`category/tree-node.phtml`). Rows are `a[role=treeitem]` inside `ul[role=tree][data-ui-tree]`; `ui-tree.js` gives any
such tree roving focus, arrow keys, Home/End and Shift+F10 for the row's `[data-ui-tree-more]` menu. The current row
has `data-current` (style it with `data-current:` variants, not base classes). Counts come from one grouped query
(`Model\Category\TreeFacts`). Below 64rem the panel is a popover drawer.

## Category placement

`Hyva\AdminCompatibility\Model\Category\Placement` maps category form fields to sections and cards. Extend it in
`di.xml` through its `sections`, `cards` and `fields` arguments (`section`, `card`, `label`, `sublabel`, `advanced`,
`sortOrder`). An unmapped field in a stock fieldset gets a card named after the fieldset; a module's own fieldset gets
its own section after the mapped ones. Field names and values posted are unchanged.

## Image drop zone

`category/image.phtml`: with no image, a dashed zone uploads (click or drop) and, when the category has four product
images, a Suggested column offers them with Browse all; otherwise From the gallery sits in the zone's corner. With an
image, a row shows it with a Replace menu (upload, or the Media Gallery) and Remove. The dragging state is
`data-dragging` on the field; style it with `in-data-dragging:`.

## Editor row

`Hyva\AdminCompatibility\Ui\EditorRow` + `ui/editor-row.phtml` – content edited somewhere else (design system Editor
row, record inputs I-15 Hyvä CMS and I-16 Page Builder): an icon tile (`brand` tints it for Hyvä CMS), the editor's
name, a state badge (Live, Draft, Fallback…; a state, never an action), a meta line (the date, "No content yet"), the
button that opens the editor ("Add content" when there is none; `newTab` adds the external-link icon, and its
`ariaLabel`/`tooltip` say it opens a new tab), "⋯" for the rest (a `role="menu"` popover on `ControlClasses::VIEW_MENU*`,
items with an optional second line `note`, a destructive one last after a rule) and an optional strip under it:
`info` (what shoppers see, in the subtle colour) or `brand` (an offer to move to Hyvä CMS, with its own action). The
main part gives its bottom corners to a strip that is not `hidden`. Load `grid-actions.js` for the menu.

```php
<?php use Hyva\AdminCompatibility\Ui\EditorRow; ?>
<?= /* @noEscape */ EditorRow::render($block, [
    'id' => 'product-description-cms',
    'brand' => true, 'icon' => 'content/layout-template', 'name' => __('Hyvä CMS'),
    'badge' => ['label' => __('Live'), 'tone' => 'success'],        // optional; 'hidden' => true keeps it for a script
    'meta' => __('Published %1', '2 Dec'),
    'action' => ['label' => __('Edit'), 'href' => $url, 'newTab' => true,
        'ariaLabel' => __('Edit in Hyvä CMS, opens a new tab'), 'tooltip' => __('Opens Hyvä CMS in a new tab')],
    'menuLabel' => __('More for the description'),
    'menu' => [['label' => __('Stop showing it on the storefront'), 'icon' => 'content/eye-off',
        'note' => __('Shoppers see the description from Magento again; nothing is deleted.'), 'data' => ['my-hook' => 75]]],
    'strip' => ['kind' => 'info', 'text' => __('Replaces the description defined in Magento.'),
        'actions' => [['label' => __('Show Magento’s description'), 'quiet' => true]]],
    'data' => ['my-row' => 75],                                     // data-* on the row; also on action, items, strip
    'hidden' => false, 'pending' => false,                          // pending: the dashed draft look
]) ?>
```

Controls without `href` are buttons; `data` keys must be plain names (others are dropped). Every Page Builder field
(`product/widgets/page-builder.phtml`: product, category and CMS page forms) is an editor row: Page Builder, Live and
the number of rows, Edit (Add content when empty) opening the stage dialog, and "⋯" with Edit HTML source (unfolds the
posted textarea) and Remove content. The textarea, its name and value are unchanged.

Another editor can take a Page Builder field over without touching the theme: add a child block to the field's
`pageBuilder` block (`hyva.admin.product.page-builder`, `hyva.admin.category.page-builder`). Each child is rendered
twice with `field`, `fallback` (the id of Page Builder's part) and `slot`: `above` (its own row, printed above Page
Builder's) and `strip` (one strip element attached under Page Builder's row). A child that takes the field over sets
block data `takeover` while rendering `above`; Page Builder's row then starts folded (still posted). A
`[data-editor-fallback-toggle]` button with `aria-controls` = `fallback` unfolds it (`data-label-collapsed` /
`data-label-expanded` swap its text), and dispatching `hyva:admin-editor-row:takeover` (`detail.active`) on the
`[data-product-page-builder]` widget folds or unfolds it later; the badge then reads Fallback or Live. Hyvä CMS does
this in `module-cms` (`catalog/cms-row.phtml`).

## Bundle option dialog

`product/bundle-option-dialog.phtml` (claimed as `bundle:option-dialog`) prints a `<template data-bundle-option-dialog-template>`
with a native `<dialog>` (`ControlClasses::DIALOG*`): Name (required, with hint and error), "Shoppers pick" as four
radio tiles styled like Choice cards in two groups (One item: Radio buttons / Drop-down; Several items: Checkboxes /
Multi-select), a Required switch, and Cancel / Apply. `product-collection-bundle.js` clones it once into `document.body`
(outside the product form, so its inputs are never posted) and opens it with `open({ mode: 'edit' | 'add', option,
typeOptions, opener })`, which resolves `{ title, type, required }` or null. Add mode titles it "Add an option" with
the button "Add option". An option type Magento offers that is not one of the four gets a tile of its own under
Other. Focus goes to Name and returns to the opener; Escape, the backdrop and Cancel resolve null.


## File tile

`Ui\FileTile`: a file on a small white tile whose icon shows its type, read from the end of its name (`files/*`
icons: archive, text, image, video, audio, 3D model, spreadsheet, code, font, licence key; a link shows `files/link`,
anything else `files/file`). `TILE` (32px, list rows) or `TILE_LG` (40px, a file on its own) with `ICON` / `ICON_LG`;
`FileTile::icon($fileName, $isLink)` picks the icon in a template, and `FileTile::types()` (ending => icon) and
`FileTile::icons()` hand the same map to a script that names files itself.

## Edit file dialog

`product/downloadable-file-dialog.phtml` (claimed as `ui:downloadable-file`) prints a `<template data-downloadable-dialog>`
with a native `<dialog>` (`ControlClasses::DIALOG*`, `ha-dialog-form`) for the downloadable Files and Free previews:
Title, the file as an `ha-segmented` Upload / Link setting (upload through Magento's downloadable upload endpoints, a
current file shows on a File tile with Replace), a Free sample (Upload / Link, or none), Price (only when files are
sold separately) and Access (Downloads per purchase Unlimited / Limited with a number, Sharing Store setting / Allowed
/ Not allowed with a note saying what the store setting means). `product-collection-downloadable.js` clones it once
into `document.body`, so its inputs are never posted, and opens it with `window.hyvaAdminDownloadableFile.open()`,
which writes the row only on Apply ("Add file" / "Add preview" when adding) and resolves true, or false on Cancel,
Escape or the backdrop. Focus goes to Title and returns to the opener. A segmented setting in a dialog is a label row
with the `ha-segmented` group on its right and the pane it chooses underneath (`[data-dl-pane]`).

## Card empty state

`Hyva\AdminCompatibility\Ui\CardEmpty` – the empty state of a card that is one list (customisable options, tier
prices), as in the product page design: on one line a 40px icon tile (`ICON`), what is missing in bold (`TITLE`) with
one sentence under it (`DESC`, both in `TEXT`), and the action that adds the first one at the end (`ACTIONS`, small
secondary button). Under 35rem of card width the action drops under the words. The card's head keeps its title.

## Repeating rows in product collections

Tier prices (and any translated row editor with `'layout' => 'table'` and `'columns'`) are drawn by
`product-collection-rows.js` with the `RepeatingRows` constants: column headings, inputs named for their row ("Price,
row 2"), the currency (the row's website's) or % joined to the amount, a remove that is neutral at rest and red on
hover, "Add a tier price" under the rows, the row count beside the card's title and the card empty state. A column
whose only choice is the one every row has (a single website) is left out; its value is still posted. Under 35rem the
first cell takes a line, the others go two to a line with a caption over each input. Customisable options use the
same rows for an option's values (`product-collection-options.js`), with a grip before each row.


## Image gallery

`Hyva\AdminCompatibility\Ui\ImageGallery` (I-14), used by `product/widgets/gallery.phtml` and `product-gallery.js`:
tiles in order with the Main badge on the image with Magento's base role (`image`), its label (alt text, or "No
alt text") under each tile, an Add images tile (Upload, From the gallery, Add a video), and a help line. Each tile
has a "⋯" menu (Make main, Edit label or Edit video, Hide on the product page, Roles as checkable rows, then Remove
in red after a separator). Reorder by dragging (touch: long press) or from the keyboard (Space or Enter lifts,
arrows move, Space drops, Escape cancels), announced in a status region. Uploads show a progress tile with
Cancel. Removed images leave an Undo tile until saved. The posted fields are unchanged.

## Image upload and image row

`Hyva\AdminCompatibility\Ui\ImageUpload` (I-13a) and `Ui\ImageRow` (I-13b, I-23). `FileField::attribute()` gives
image fields the U1 zone (icon plate, "Drag and drop or click to upload", a line with the types, size and "or paste
with ⌘V", From the gallery in the corner when the Media Gallery picker is on the page) and other files the U3 row;
pass `layout` to choose. A chosen file becomes an Image row: thumbnail (or a tile with the file's type), name,
"W × H · size", Replace (a menu with Upload and From the gallery, or a button) and Remove (`ImageRow::removeButton()`,
neutral at rest, red on hover). `FileField::current()` draws the stored file as the same row, with the caller's
delete control at the end; a single-file field shows it instead of the zone until a new file is chosen or the
stored one is marked for deletion. The category image uses the same constants.

## Date picker

`Hyva\AdminCompatibility\Ui\DatePicker` and `ui-date-picker.js` (I-12), loaded on every page with
`ui/date-picker.phtml`. Every `<input type="date">` becomes a text field with the date written out in the admin's
locale and a calendar button; typing works ("12/12", "dec 12", "2026-12-12", "t"), with errors under the field
("There’s no November 31."). A pair joined by `ui-fields.js` (Date range) becomes one field with two months, presets
(Custom range first; Today, Tomorrow, Next 7 or 30 days, This or Next month, This year), a summary and Clear, Cancel,
Apply. The month and year in the header open month and year grids. Keyboard: arrows, Page Up and Down (Shift for a
year), Home and End, Enter, Escape. Under 40rem the panel is a sheet at the bottom with presets as chips. The native
inputs stay in the form, visually hidden, with their names, values, min and max, required, disabled and read-only
state, and the picker writes them with input and change events. `datetime-local` fields stay native. Opt a field
out with `data-date-picker="off"` or `[data-date-picker-skip]` around it.

## Advanced card

`Hyva\AdminCompatibility\Ui\AdvancedCard` – the last card of a section holding settings few people change, folded
behind a disclosure (category and product page designs: Content, Stock and shipping, SEO, Design): a native `<details>`
with `SectionFrame::CARD . ' ' . DETAILS`, a `SUMMARY` with the `CHEVRON` (`compatibility/chevron-right`), the title
"Advanced" and `COUNT` ("Show 9 fields", hidden while open), then `SectionFrame::CARD_BODY . ' ' . BODY`. Open it from
the server while one of its fields holds something other than the default (a setting that no longer uses the
configuration or the default scope, text someone wrote). On the product page a placement map card with `advanced`
prints it (`ProductSections`), and `product-navigation.js` opens it for a field that is invalid, matches a search or
is the target of a link.

## Card summary

`Hyva\AdminCompatibility\Ui\CardSummary` + `Hyva_AdminCompatibility::ui/card-summary.phtml` – a card's fields
folded behind one line that says what they hold, for settings that are usually empty (design: Scheduled design update,
"None planned. Plan one"; once set, the planned dates and Change). The fields stay in the form, so what is posted does
not change. The action (a link-styled button with `aria-expanded`/`aria-controls`) shows them and puts focus in the
first; a field that is invalid while folded shows them by itself. Behaviour in `ui-fields.js` (loaded on every page).

```php
<?php use Hyva\AdminCompatibility\Ui\CardSummary; ?>
<?= /* @noEscape */ CardSummary::render($block, [
    'id' => 'my-card-fields',                     // the folded block's id
    'text' => __('None planned.'),                // or __('Planned from %1 to %2.', $from, $to)
    'action' => __('Plan one'),                   // or __('Change')
    'actionLabel' => __('Plan a design update'),  // optional accessible name
    'body' => $fieldsHtml,                        // the card's field grid
    'open' => false,                              // optional: show the fields from the start
]) ?>
```

Named styles: `card-summary.root`, `.text`, `.action`, `.body`. The product page uses it for Design › Scheduled design
update; the category page's Schedule Design Update fields can use the same call.

## Product placement map menu links

A `ProductSections` group entry may be `['menuLink' => ['label', 'route', 'idParam', 'resource', 'icon']]` instead of a
"section/card": the group leaves the page for a link in the header's More menu to its own admin page for this product
(`route` with `idParam` => the product ID), shown only to users allowed `resource`. Only a group that posts nothing
(no fields, no inputs) goes; otherwise it stays a section. Magento_Review's Product Reviews tab is mapped this way
(Marketing › Reviews filtered to the product), as the design asks.

## Two fields in a row

Short fields pair up two to a row. When one label wraps to two lines, `ui-fields.js` gives the label rows of the
fields beside it the same height and sets their labels at the bottom, so the controls share a line. Switch rows (label
beside the switch) are left alone. It works on any grid of `.ha-field` elements and follows size changes.

## Product placement map labels and narrow fields

`ViewModel\ProductSections` field entries may be arrays: `place` ("section/card") and `label`, the design's words for
a stock field ("Product name", "Tax class", "Meta keywords"). The label goes through `__()`; Magento's own stays on
the field as `labelOriginal`, printed as `data-product-field-alias`, so the page's search finds either. Unmapped and
third-party fields keep Magento's labels. A card holding one field named like the card shows the name once, in its
title. `wide` (true) gives a short field the card's full width (the product name, so SKU and
attribute set pair up as in the design).

Every field of `product/field.phtml` is a size container (`@container/field`). Under 20rem the scope tag shrinks to
its icon (its label is the tooltip) and moves from inside the control to the end of the label's line; a switch's
two-line label keeps its second line full width. Without a visible label the icon stays inside the control, or, beside
chips, at the end of their row. A tag without an icon (an inherited "Default" or "Settings", "Overridden") keeps its
word, and the label line or control makes room for it.

## Colour field

`Hyva\AdminCompatibility\Ui\ColourField` and `ui-colour-field.js` (I-22), loaded on every page with
`ui/colour-field.phtml`. Every `<input type="color">`, and any input marked `data-colour-field`, becomes one field: the
swatch inside it (6px in, the field's radius minus that inset), the hex code (typable: "#abc", "abc", "#aabbcc"; checked
when left or on Enter, "Type a hex code like #1A1A1A." under the field, written out as #RRGGBB), the colour's name
quietly after it (`data-colour-field-name`) and a chevron. The swatch or the chevron (or ↓ in the hex code) opens the
picker: a saturation and brightness square (drag, or arrows with Shift for 10, Page Up/Down, Home/End), a hue slider,
the hex code, a pipette where the browser has the EyeDropper API, and swatches: the input's `datalist` and the other
inputs with the same `data-colour-field-group` (label from `data-colour-field-swatches`). Escape closes it and the focus
goes back to whatever opened it. Under 40rem the picker is a sheet at the bottom. Read-only keeps the swatch and loses
the chevron. The native input stays in the form, visually hidden, keeps its name and posts; the field writes it in the
input's own format (lower case for a colour input, the case the text had, `data-colour-field-format="bare"` for
RRGGBB) with input and change events, and follows a script setting `.value`, a reset and `disabled`/`readonly`.
`data-colour-field="inline"` draws the picker in place without the field (the Appearance accent colour), with
`data-colour-field-hex="off"` when the page has its own hex input; `data-colour-field="off"` or
`[data-colour-field-skip]` leaves an input alone.

A value that may also be an image (a visual swatch): `data-colour-field-image='{"upload":…,"media":…,"template":…}'`.
The picker then has Colour and Image (`ha-segmented`); Image shows the image as an Image row (48px thumbnail, name,
Replace, Remove neutral then red) or, with none, the shared upload zone cloned from the `<template>` with that id (an
`<input type="file">` with `FileField::attribute()`, so drag and drop, paste and From the gallery come with it). The file
goes to `upload` (form key and `datafile`), and the `file_path` it answers is the value; while it uploads the native
input carries `data-colour-field-uploading`. Used by the swatch options of visual swatch attributes
(`product-attribute/visual-swatch.phtml`, Magento's `swatches/iframe/show`), the Appearance colours (`COLOR_INPUT`),
and configuration text fields holding one colour (`ColourField::configFormat()`: `single-hex-color-validator`, Google
Ads' conversion colour).

## Choice chips with an empty option, and the inherited Default choice

A select field with `emptyChoice` (placement hint) shows its empty option as a choice chip too: `'emptyChoice' => ''`
makes the empty option a chip of its own (the category theme's "No change"); any other value leaves the empty option
out and shows that value's chip as chosen while the select is empty (the category's display mode: empty reads as
`PRODUCTS`). `field.phtml` prints it as `data-picker-empty-choice` and counts the chips when it places the scope tag;
`picker.js` (`SelectControl.isChosen()`) does the rest. Nothing changes in what posts: the select keeps its value.

The Default choice (`data-picker-toggles`) takes `inherited: {on: [keys], default: key}`: while the field's fieldset is
off (Use Config Settings), the rows show what the configuration gives instead of the select's own empty value.
`Model\Category\FormFields` fills it from `Model\Category\InheritedSettings` for the category sort options; the price
step's placeholder shows the configured step the same way.

## Move a category (Move into)

`category/tree-move.phtml` with `category-tree-move.js` (D-053): "Move <name>", "Now in <path>", then "Move into"
with the whole tree as the picker (the tree's own expand-all response, its rows made choices: catalogue headings,
counts, guides), an Expand or collapse all button, a warning (`ha-alert-warning`) when the new parent is in another
catalogue, and the footer naming where it goes ("Pick where it goes", "Into <b>Fireplaces</b>"), Cancel and Move. The
category itself, what is inside it and its current parent can't be picked. Arrows, Home/End, Right/Left to open and
close, Space to pick, Enter to pick and move; Escape closes and focus goes back where it was. It is the one move flow:
"Move to…" (row menu and the page header's ⋯ menu, through `hyva:category-move-open` on a row's grip) opens it with
nothing picked and moves the category last inside the new parent; a drop in the tree opens it with the drop's parent
picked and keeps the drop's place ("Into Living Room, after Tables") unless another parent is picked.

## Category page header: slim bar and new categories

The category header scrolls away like the product page's; `RecordHeader::SLIMBAR`/`SLIM`/`SLIM_BACK`/`SLIM_TITLE`
give the bar that slides in (back to the parent category, the name, the unsaved note), and `category.js` moves the
actions (`[data-category-actions]`) between `[data-category-actions-slot="header"]` and `"slim"`, as
`product-savebar.js` does. The editor root carries `group/editor`, `data-product-slim` and `data-product-dirty`, so
the same `group-data-[…]/editor` variants work on both pages; Discard shows while there are changes (it loads the
page again, as on the product page) and the scope shows only its icon in the slim bar. "On this page" sticks under
whichever is at the top (`--ha-category-toolbar-height`).

A category that is not created yet is titled "Untitled category" (it follows the name as it is typed, in the
breadcrumb's last item and in the tree too) with a "Not created yet" `StatusPill`, "Goes inside <parent>, last,
number N" below, and Create as the save label, unavailable until it has a name. The tree opens to the parent and
shows the new category as its last row (`Ui\Tree::NEW_ROW`, dashed, with a "New" badge, `NEW_BADGE`;
`Block\Adminhtml\Category\Tree::getPendingParent()`). The URL key says "(optional)" (`showOptional`) and its
placeholder shows the key Magento makes from the name. Only General shows,
with an info `ha-alert` saying more settings come once it exists: the other sections stay in the form, `hidden`, and
post exactly what they posted before (a section with an empty required field that is switched on stays visible).

## Small additions for the category design

- Primary buttons, disabled, grey out (muted fill, disabled text, no shadow) instead of fading, as every design file
  draws `.btn[disabled]` (`ControlClasses::PRIMARY`).
- Search result preview (`ui/search-preview.phtml`): the result reads as both designs draw it (body-size medium title
  in accent-strong, 16px padding, large radius). `labelHidden` (placement hint `searchPreviewLabelHidden`) drops the
  visible "How it may look in search results", which the product design shows and the category design does not.
- Joined date pairs (`field.phtml` `$dateRanges`): placement hints `dateRangeLabel` and `dateRangeHint` word the pair
  for a page ("Active from and to" on the category's Design schedule); `wide` gives a field the full width.
- Category products summary: the first four products as a small pile that fans out on hover, without a "+N"; with no
  products of its own, an empty state naming how many its subcategories show (`ProductsSummary` `inside`).
