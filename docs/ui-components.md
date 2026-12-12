# Shared UI components

A shared component is a building block the record pages (product, category, CMS, order, configuration…) and grids
have in common. Reuse one before you build your own, and add a section here when you add a component. Templates print
classes as named styles from the `Styles` view model, never as class constants
([Change the admin's look with layout XML](theme-styles.md)). Every class name below is a named style, so a theme ([child theme](child-theme.md)) or
module can change it in `hyva_admin_styles.xml` without plugins or rewrites.

Each section has the same parts, in this order: **What and when**, **Print it**, **Options**, **Named styles**,
**Script and events**, **Extend**. Samples assume these view models; `$block` is any `Template` block:

```php
<?php
/** @var \Hyva\AdminFoundation\Model\ViewModelRegistry $viewModels */
$styles = $viewModels->require(\Hyva\AdminShell\Ui\Styles::class);
$icons = $viewModels->require(\Hyva\AdminFoundation\ViewModel\Icons::class);
?>
```

`bin/magento hyva:admin:styles:list "<prefix>.*"` lists every name of a prefix with its classes
([Find a name](theme-styles.md#find-a-name)).

## Index

- **Page structure:** [Section frame](#section-frame) · [Record header](#record-header) ·
  [Section index](#section-index) · [Advanced card](#advanced-card) · [Card summary](#card-summary) ·
  [Card empty state](#card-empty-state)
- **Actions and menus:** [Buttons](#buttons) · [Menu](#menu)
- **Grids:** [Grid row menu](#grid-row-menu) · [Grid presentation options](#grid-presentation-options)
  ([`row_menu`](#row_menu), [`icon_columns`](#icon_columns))
- **Fields and inputs:** [Field labels](#field-labels) · [Input group with addon](#input-group-with-addon) ·
  [Counter](#counter) · [Code textarea](#code-textarea) · [Two fields in a row](#two-fields-in-a-row) ·
  [Date range](#date-range) · [Date picker](#date-picker) · [Colour field](#colour-field) ·
  [Choice cards](#choice-cards) · [Choice chips with an empty option](#choice-chips-with-an-empty-option) ·
  [Default choice](#default-choice) · [Category tokens](#category-tokens) ·
  [Search result preview](#search-result-preview)
- **Lists and tables:** [Data table in a card](#data-table-in-a-card) · [Repeating rows](#repeating-rows) ·
  [Value pill](#value-pill) · [Product lists](#product-lists) · [Related list and Add field](#related-list-and-add-field) ·
  [Manage products](#manage-products)
- **Media and files:** [File tile](#file-tile) · [Image upload and image row](#image-upload-and-image-row) ·
  [Image gallery](#image-gallery) · [Category image](#category-image)
- **Editors and dialogs:** [Editor row](#editor-row) · [Bundle option dialog](#bundle-option-dialog) ·
  [Edit file dialog](#edit-file-dialog)
- **Category page:** [Category tree](#category-tree) · [Move a category](#move-a-category) ·
  [Category placement](#category-placement) · [Category page header](#category-page-header) ·
  [Category products summary](#category-products-summary)
- **Order page:** [Order tabs](#order-tabs) · [Order actions menu icons](#order-actions-menu-icons)
- **Product page placement:** [Placement labels and narrow fields](#placement-labels-and-narrow-fields) ·
  [Placement menu links](#placement-menu-links)

## Page structure

### Section frame

**What and when.** A section of a record page in the Framed, inset style: a grey frame with the title in its band, and
the section's cards 4px in as one white block, separated by 1px lines. Sections stack 20px apart; each is an entry in
the [section index](#section-index).

**Print it.** The page shell prints the frame, band and block. A section's own template (variants, bundle items,
related products…) prints only its cards, never its own heading or outer panel.

```php
<div class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.frames')) ?>">
    <section id="product-section-price" class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.frame')) ?>"
             aria-labelledby="product-section-price-title">
        <div class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.band')) ?>">
            <h2 id="product-section-price-title" class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.title')) ?>">
                <?= $escaper->escapeHtml(__('Price')) ?>
            </h2>
        </div>
        <div class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.cards')) ?>">
            <section class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.card')) ?>">
                <header class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.card-head')) ?>">
                    <h3 class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.card-title')) ?>">
                        <?= $escaper->escapeHtml(__('Selling price')) ?>
                    </h3>
                </header>
                <div class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.card-body')) ?>">
                    <div class="<?= $escaper->escapeHtmlAttr($styles->get('section-frame.field-grid')) ?>">…fields…</div>
                </div>
            </section>
        </div>
    </section>
</div>
```

**Named styles.** `section-frame.*`:

| Name | Use |
| --- | --- |
| `frames` | the stack of sections |
| `frame` | one section (give it an `id` for the section index) |
| `band`, `title`, `desc` | the band: section title and an optional one-line description |
| `cards` | the white block holding the cards |
| `card` | one card (a container: `field-grid` responds to its width) |
| `card-head`, `card-title`, `card-desc`, `card-actions` | optional card head: title, description, buttons on the right |
| `card-body` | the card's content (fields 16px apart) |
| `field-grid` | two columns of fields, one under 560px; `col-span-full` spans both |
| `panel`, `panel-title` | a plain white panel with a title |

Aliases `section`, `section.title`, `section.cards`, `card`, `card.head`, `card.title` and `card.body` restyle every
section and card at once. A table that ends the last card follows the block's inner corners (`cards` rounds the last
child of the last card). If it sits deeper, give its scroll wrapper `overflow-hidden` or round the outer cells of its
last row with `rounded-b-[calc(var(--radius-control)-1px)]`, and drop the last row's bottom line.

### Record header

**What and when.** The parts of a record page header (Page header, Record and Scoped editor presets). The product page
uses it in `product/toolbar/frame.phtml`; see also [Category page header](#category-page-header).

**Named styles.** `record-header.*`:

| Names | Part |
| --- | --- |
| `header`, `top`, `left` | the header (`@container/header`), its title side and actions; under 560px the actions drop under the title |
| `lead`, `back`, `back-view` | "← Products · Seating": the back link and the grid view it returns to |
| `record-nav`, `record-step`, `record-count` | "‹ 3 of 16 ›"; the count hides under 560px |
| `title-row`, `title` | the h1 and its badges (`StatusPill`) |
| `meta`, `meta-small`, `fact`, `id`, `id-value`, `copy`, `dirty` | "SKU **X** [copy] · € 549 · 12 in stock · Unsaved changes": every item is a `fact`, which draws the dot before it in the line's gap (CSS, hidden from screen readers); the line clips its start edge, so a fact that wraps to the start of a line loses its dot and no line starts or ends with one. A part that must not get a dot (an unsaved note) goes inside the fact before it |
| `status`, `status-item`, `status-link`, `status-more` | one line for a dated state: the state, then `status-item fact` parts; View and "+n more" go inside the last part |
| `separator`, `status-separator` | a dot printed as an element (`aria-hidden="true"`), for lines that do not wrap |
| `actions-slot`, `actions` | the actions: one row, right-aligned; left-aligned under the title on phones |
| `slimbar`, `slim`, `slim-back`, `slim-title` | the slim bar that slides in once the header has scrolled away |
| `tabs`, `tab`, `tab-count` | the last row of underline tabs, as links; the current one has `aria-current` (`"true"` for a panel on the page, `"page"` for the page itself); the row scrolls sideways and fades at a hidden end while it has `data-scroll-start` / `data-scroll-end` |

**Script and events.** The page wrapper is `group/editor`. The slim bar shows while it has `data-product-slim`, the
unsaved parts while it has `data-product-dirty`. Wrap a button that hides with the state in a `hidden …:contents` span
(a button's own `inline-flex` would win over `hidden`).

`back-links.js` fills the record navigation: mark it `[data-admin-record-nav][data-record-id]` with
`data-count="%1 of %2"` and `data-label`, with two `[data-admin-record-step="-1|1"]` links, a
`[data-admin-record-count]` and, in the back link, a `[data-admin-back-view]`. Opening a record from a grid remembers
that grid page's records; the record shows its place and steps within that page when reached from the grid or a
neighbouring record. At the page's ends the step is `aria-disabled`.

### Section index

**What and when.** The "On this page" list beside section frames.

**Named styles.** `section-index.*`:

- `root`, `head`, `title`, `search-button`: the list and its heading. The search button shows from 12 entries.
- `list`, `item`: one entry per section. The current one has `aria-current="location"`. An entry gets `data-dirty`
  once a field in it changed (`dot` shows) and `data-error` while one is invalid.
- `sub-list`, `sub-item`: the current section's cards; the card in view has `data-on`.

**Script and events.** On the product page `product-navigation.js` keeps these states. Under `page-lg` the index
hides, and the header's More menu lists the sections under "Go to section" (`[data-product-goto]`,
`[data-product-toolbar-link]`). Side-column frames carry `data-product-join="<section id>"`: when the workspace is
narrower than 64rem, their cards move into that section after its first card, and back when there is room.

### Advanced card

**What and when.** The last card of a section, holding settings few people change, folded behind a disclosure
(Content, Stock and shipping, SEO, Design). Open it from the server while one of its fields holds something other than
the default (a setting off the configuration or default scope, text someone wrote).

**Print it.** A native `<details>` with `section-frame.card` and `advanced-card.details`; a `<summary>` with
`advanced-card.summary`, the `advanced-card.chevron` icon (`compatibility/chevron-right`), "Advanced" and
`advanced-card.count` ("Show 9 fields", hidden while open); then the fields in `section-frame.card-body` and
`advanced-card.body`.

**Script and events.** On the product page a placement map card with `advanced` prints it (`ProductSections`);
`product-navigation.js` opens it for a field that is invalid, matches a search or is the target of a link.

### Card summary

**What and when.** A card's fields folded behind one line that says what they hold, for settings that are usually
empty (Scheduled design update: "None planned. Plan one"; once set, the dates and Change). The fields stay in the
form, so what is posted does not change. The product page uses it for Design › Scheduled design update.

**Print it.**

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

**Named styles.** `card-summary.*`: `root`, `text`, `action`, `body`.

**Script and events.** `ui-fields.js` (every page). The action, a button with `aria-expanded`/`aria-controls`, shows
the fields and focuses the first. A field that is invalid while folded shows them by itself.

### Card empty state

**What and when.** The empty state of a card that is one list (customisable options, tier prices): a 40px icon tile,
what is missing in bold with one sentence under it, and the action that adds the first one (a small secondary
button). Under 35rem of card width the action drops under the words. The card's head keeps its title.

**Named styles.** `card-empty.*`: `root`, `icon`, `text`, `title`, `desc`, `actions`, `inline`.

## Actions and menus

### Buttons

**Print it.** `$styles->button($size, $variant, $icon)`: size `default`, `small`, `large` or `xl`; variant `secondary`
(default), `primary`, `quiet` (a link-style text button, or a quiet icon button with `$icon`), `tinted`, `destructive`
or `menu`; `$icon` true for a square icon button.

```php
<button type="button" class="<?= $escaper->escapeHtmlAttr($styles->button('small', 'quiet', true)) ?>">…</button>
```

**Named styles.** `button` (the shape every button shares), `button.size`, `button.size.small|large|xl`,
`button.primary`, `.secondary`, `.quiet`, `.link`, `.tinted`, `.destructive`. A disabled primary button greys out
(muted fill, disabled text, no shadow) instead of fading. An override of a part reaches every button built from it
([Parts reach the styles built from them](theme-styles.md#parts-reach-the-styles-built-from-them)).

### Menu

**What and when.** A short list of actions that opens from a button: a record's actions, a row's "⋯", a card's
overflow.

**Print it.** Put the menu right after its trigger.

```php
<button type="button" class="<?= $escaper->escapeHtmlAttr($styles->get('control.row-more')) ?>" aria-haspopup="menu"
        aria-expanded="false" aria-label="<?= $escaper->escapeHtmlAttr(__('Actions for %1', $name)) ?>"
        popovertarget="record-7-actions" data-grid-actions-trigger data-admin-tooltip>
    <?= $icons->ellipsisHtml('size-4') ?>
</button>
<div id="record-7-actions" popover="auto" role="menu" data-grid-actions-menu
     aria-label="<?= $escaper->escapeHtmlAttr(__('Actions for %1', $name)) ?>"
     class="<?= $escaper->escapeHtmlAttr($styles->get('control.view-menu')) ?>">
    <a role="menuitem" class="<?= $escaper->escapeHtmlAttr($styles->get('control.view-menu-item')) ?> group/item" href="…">
        <?= $icons->renderHtml('compatibility/pencil', $styles->get('control.menu-icon')) ?> <?= $escaper->escapeHtml(__('Edit')) ?>
    </a>
    <hr class="<?= $escaper->escapeHtmlAttr($styles->get('control.view-menu-separator')) ?>">
    <button type="button" role="menuitem" class="<?= $escaper->escapeHtmlAttr($styles->get('control.view-menu-item-destructive')) ?>" …>
        <?= $icons->renderHtml('menu/trash-2', $styles->get('control.menu-icon-destructive')) ?> <?= $escaper->escapeHtml(__('Delete')) ?>
    </button>
</div>
```

**Named styles.** Aliases `menu`, `menu.item`, `menu.item.destructive`, `menu.label`, `menu.separator`.

| Name | Use |
| --- | --- |
| `control.view-menu` | the menu surface (`popover`): at least 224px, laid out only while open |
| `control.view-menu-label` | an optional first line naming the record ("Order #D1047"); `aria-hidden` when it repeats the menu's label |
| `control.view-menu-item` | an item; add `group/item` so its icon follows the hover |
| `control.menu-icon` | the item's 16px leading icon (every item has one, or none has) |
| `control.view-menu-separator` | an `<hr>` before the destructive group |
| `control.view-menu-item-destructive` | Delete, Cancel…: red, last, after the separator; its icon takes `control.menu-icon-destructive` |
| `control.row-more` | the row "⋯" trigger: a 30px icon button on a white plate, shown while its row (`group/row`) is hovered or focused, while its menu is open, while the grid is used from the keyboard (`data-grid-keys` on an ancestor) and always on touch screens |

**Script and events.** Load `Hyva_AdminCompatibility::js/grid-actions.js`. It positions the menu, keeps
`aria-expanded` in step and, for `role="menu"`, adds the keyboard: arrow keys move and wrap, Home and End jump, a letter
jumps to the next item starting with it, Tab and Escape close it and return focus to the trigger. Items that open the
shared confirmation dialog are buttons with `data-grid-action-post` or `data-grid-action-get`,
`data-grid-action-title` and `data-grid-action-message` (see `grid/cell/actions.phtml`).

## Grids

### Grid row menu

**What and when.** Every row of the shared grid has one "⋯" [menu](#menu) (`grid/cell/actions.phtml`). Clicking the
row still opens the record.

**Options.** `ViewModel\GridRowMenu` orders it: the action that opens the record, then every other row action Magento
or a module declares, in their order (Quick edit follows the first), then destructive actions (delete, remove, cancel,
void…) in red after a rule. Icons come from each action's key and label.

When a listing has no row delete but a plain bulk delete, the menu offers Delete for the row: it posts the bulk
action's URL, fields and confirmation with this record as the whole selection, so the ACL stays Magento's. It always
asks first, and is not offered when other rows have their own Delete (a row without one cannot be deleted). A listing
with no row actions but such a bulk delete still gets the "⋯" (newsletter subscribers).

**Extend.**

- Add, rename or promote items with the [`row_menu`](#row_menu) presentation option.
- A legacy grid whose rows only link to an edit page with a Delete declares it in `Model\Grid\LegacyGrid`'s
  `rowDeletes` (di.xml, keyed by the grid's layout name): `route`, `param` (request param), `id` (row id field),
  `name` (row name field), optionally `when` (row field => value) and `guard`. The route also needs its ACL in
  `Model\Grid\RowActions`' `postResources`. A `guard` (`Model\Grid\RowMenu\RowGuardInterface`, the same contract as a
  `row_menu` item's guard, given the record's data) leaves Delete out for records Magento always refuses (the default attribute set, a role the signed-in administrator has). Price rules, tax
  rules, ratings, attribute sets, user roles and merchant-added product attributes use it.

### Grid presentation options

**What and when.** How a translated grid presents its columns, filters, pager and row menu. Every option is optional.

**Options.** `GridPresentation::OPTIONS` (`Hyva\AdminCompatibility\ViewModel\GridPresentation`):

| Option | Holds | Effect |
| --- | --- | --- |
| `primary_column` | column key | the column that names the row; it is pinned and opens the record |
| `identifier_columns` | list of column keys | columns that hold the record ID (default `id`, `entity_id`); they open the record |
| `link_columns` | list of column keys | further columns that open the record, such as a scope |
| `compact_columns` | list of column keys | columns that stay on the row on narrow screens; the others fold into its details |
| `quantity_columns` | list of column keys | columns shown as stock quantities |
| `status_tones` | column => option value => tone | shows the value as a status pill: `success`, `warning`, `danger`, `info` or `neutral` |
| `column_order` | list of column keys | the columns the grid starts with, in order; the rest follow. An admin's saved view keeps its own order |
| `filter_priority` | list of filter keys | the filters shown first, in order |
| `record_noun` | string | what the pager calls the records ("1–20 of 207 products"), translated. Without it the grid's title is used when it reads as a short plural noun, otherwise "results" |
| `icon_columns` | column => option value => icon | see [`icon_columns`](#icon_columns) |
| `row_menu` | `label`, `labels`, `actions` | see [`row_menu`](#row_menu) |

In a list the item values are the keys; item names are free.

**Print it.** Set options in either place; a block argument wins over the di.xml value of the same option:

- arguments of the `hyva.admin.grid` block in a `hyva_<handle>.xml` layout file
  ([Layout file names](compatibility-playbook.md#layout-file-names)), as `hyva_admin_orders.xml` does with
  `<argument name="column_order" xsi:type="array">…</argument>`;
- for a discovered listing, `DiscoveredListing`'s `presentation` argument in `etc/adminhtml/di.xml`, keyed by the
  listing name (the UI component name, or a legacy grid's layout name):

```xml
<type name="Hyva\AdminCompatibility\Model\Grid\DiscoveredListing">
    <arguments>
        <argument name="presentation" xsi:type="array">
            <item name="vendor_points_listing" xsi:type="array">
                <item name="primary_column" xsi:type="string">customer_name</item>
                <item name="identifier_columns" xsi:type="array">
                    <item name="entry_id" xsi:type="string">entry_id</item>
                </item>
                <item name="compact_columns" xsi:type="array">
                    <item name="points" xsi:type="string">points</item>
                    <item name="status" xsi:type="string">status</item>
                </item>
                <item name="status_tones" xsi:type="array">
                    <item name="status" xsi:type="array">
                        <item name="active" xsi:type="string">success</item>
                        <item name="expired" xsi:type="string">neutral</item>
                    </item>
                </item>
                <item name="filter_priority" xsi:type="array">
                    <item name="status" xsi:type="string">status</item>
                </item>
                <item name="record_noun" xsi:type="string">points entries</item>
            </item>
        </argument>
    </arguments>
</type>
```

**Errors.** An unknown option name in the di.xml `presentation`, and a `row_menu` or `icon_columns` value in the wrong
shape (from either place), throw in developer mode with what was expected:

```text
Hyvä Admin: Unknown grid option "compact_column" in the options of the "Points" grid. Did you mean "compact_columns"? Known: primary_column, identifier_columns, …
```

In production the message is logged once per request and the grid leaves out what it cannot use. The block reads only
the option names it knows, so a misspelt block argument is ignored without a message.

#### `row_menu`

**What and when.** Adds to the [grid row menu](#grid-row-menu) (`ViewModel\GridRowExtras`).

**Options.**

- `label` heads the menu (`Order #%1`; %1 is the row's primary value).
- `labels` renames the listing's own row actions (`view` → View order).
- `actions` adds items in order. Each needs a `label` and either `bulk` or `route`, not both:
  - `bulk` posts one of the listing's bulk actions (its key) for this row alone, with the bulk action's URL, fields
    and ACL. A download (PDF) runs at once; others ask with the item's `confirm` (`title`, `message`; %1 is the
    record) or the bulk action's own message.
  - `route` links to an admin route with `params` (request param => row field; `massaction_id` for the row's id) and
    `resource` (ACL, required). With `confirm` it asks first, then opens the URL (Magento's `confirmSetLocation`).
  - `guard`, on either: a `Model\Grid\RowMenu\RowGuardInterface`, given the row and the page's rows, that decides per
    row.

An item whose bulk action, ACL or param value is missing is left out. Orders use it for View order, Print packing slip
(with a `guard`: orders with a shipment), Resend confirmation and Cancel order…; invoices, shipments and credit memos
for View and Print.

```xml
<item name="sales_order_grid" xsi:type="array">
    <item name="row_menu" xsi:type="array">
        <item name="label" xsi:type="string">Order #%1</item>
        <item name="labels" xsi:type="array">
            <item name="view" xsi:type="string">View order</item>
        </item>
        <item name="actions" xsi:type="array">
            <item name="email" xsi:type="array">
                <item name="route" xsi:type="string">sales/order/email</item>
                <item name="params" xsi:type="array">
                    <item name="order_id" xsi:type="string">massaction_id</item>
                </item>
                <item name="resource" xsi:type="string">Magento_Sales::email</item>
                <item name="label" xsi:type="string">Resend confirmation</item>
                <item name="confirm" xsi:type="array">
                    <item name="title" xsi:type="string">Resend the confirmation of order #%1?</item>
                    <item name="message" xsi:type="string">The customer gets the order confirmation email again.</item>
                </item>
            </item>
        </item>
    </item>
</item>
```

#### `icon_columns`

**What and when.** Shows a select column's options as icons, with the option's label as tooltip and accessible name.

**Options.** Column => option value => icon name, or an array with `icon` and `muted` (hint colour, for "off" values).
An option without a mapping, a multi-value cell and a missing icon show the text; sorting, filtering, column choice
and export are unaffected.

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

Products ships Type (`catalog/package`, `boxes`, `package-open`, `layers`, `calendar-check`, `download`, and `gift`
for Adobe Commerce gift cards) and Visibility (`catalog/eye-off`, `layout-grid`, `search`, `eye`).

**Extend.** A module adds its own product type with an item under `product_listing` › `icon_columns` › `type_id` and a
`Vendor_Module::name` icon.

## Fields and inputs

### Field labels

**What and when.** `product/field.phtml`, the field renderer of every native form, prints the label above the control.
Required fields carry no marker (they keep `required` and validation); a field that may stay empty ends its label with
"(optional)". Switches, two- or three-option choices, selects without an empty option, read-only values and the
category selector get no marker.

**Options.** `hideOptional` in a field array drops the marker; `showOptional` shows it on a URL key.

**Named styles.** `control.field-label` (alias `field-label`), `control.optional-mark`. Templates that print their own
labels use the same two.

### Input group with addon

**What and when.** A unit, currency or address joined to an input (Record inputs I-03, I-04). `field.phtml` prints it
for a text input whose field array has `addBefore` (Magento's `addbefore`: currency) or `addAfter` (`addafter`: the
weight unit, "kg"/"lb"); `ViewModel\FieldAddons` adds the storefront address before a product's or category's URL key.

**Print it.**

```php
<div class="<?= $escaper->escapeHtmlAttr($styles->get('control.input-group')) ?>">
    <span class="<?= $escaper->escapeHtmlAttr($styles->get('control.addon-before')) ?>" id="price-before" data-input-addon><span>€</span></span>
    <span class="<?= $escaper->escapeHtmlAttr($styles->get('control.input-in-group')) ?>">
        <input class="<?= $escaper->escapeHtmlAttr($styles->get('control.input') . ' rounded-s-none tabular-nums') ?>" aria-describedby="price-before" …>
    </span>
</div>
```

`control.addon-after` goes after the input's span, with `rounded-e-none` on the input.

**Script and events.** `ui-fields.js`: a click on the addon focuses the input. The URL key's redirect switch
(`url_key_create_redirect`) is relabelled "Redirect the old URL when this changes" and sits full width under the key.

### Counter

**What and when.** "43 of 60" on the hint line of a text input or textarea with a recommended length (I-02, I-05);
amber (`data-over`) past it, never blocking. `field.phtml` adds it to `meta_title` (60) and `meta_description` (160),
and to any field array with `recommendedLength` (and `recommendedHint`).

**Print it.** Put `data-ui-count="60"`, `data-ui-count-text="%1 of %2"` and `data-ui-count-over="…"` on the input. In
its hint (`control.field-count`) put a `<span>` with `control.count` and `data-ui-count-for="<input id>"`, and an empty
`<span class="sr-only" role="status" data-ui-count-status="<input id>">`.

**Script and events.** `ui-fields.js` (every shell page). Screen readers hear only the crossing of the recommendation.

### Code textarea

**What and when.** A textarea for layout XML (`custom_layout_update`, `layout_update_xml`, `validate-xml`, or a field
array with `code`) gets `control.code-textarea` (mono font), no spell check and no counter.

### Two fields in a row

**What and when.** Short fields pair up two to a row. When one label wraps to two lines, `ui-fields.js` gives the
fields beside it label rows of the same height with the labels at the bottom, so the controls share a line. Switch rows
are left alone. It works on any grid of `.ha-field` elements and follows size changes.

### Date range

**What and when.** Magento's date pairs (`news_from_date`/`news_to_date`, `special_from_date`/`special_to_date`,
`custom_design_from`/`custom_design_to`) show as one field: one label ("Show as new"), the two date inputs side by side
with an en dash, each with an aria-label for its end, and a help line. Names, formats and posting are unchanged.

**Options.** Placement hints `dateRangeLabel` and `dateRangeHint` word the pair for a page ("Active from and to").

**Script and events.** `field.phtml` marks the start field with `data-ui-date-range="<end code>"` (and `-label`,
`-hint`, `-from`, `-to`); `ui-fields.js` joins them when both are plain (no Use Default Value). Without the script they
stay two fields. The [date picker](#date-picker) shows the pair as one range.

### Date picker

**What and when.** Every `<input type="date">` becomes a text field with the date written out in the admin's locale
and a calendar button (I-12). Typing works ("12/12", "dec 12", "2026-12-12", "t"), with errors under the field
("There’s no November 31."). A joined [date range](#date-range) gets two months, presets (Custom range; Today,
Tomorrow, Next 7 or 30 days, This or Next month, This year), a summary and Clear, Cancel, Apply. The header's month and
year open month and year grids. Under 40rem the panel is a bottom sheet with presets as chips. `datetime-local` stays
native.

**Named styles.** `date-picker.*` (`field`, `input`, `toggle`, `panel`, `grid`, `day`, `presets`…), handed to the
script by `DatePicker::config($styles)`.

**Script and events.** `ui-date-picker.js` with `ui/date-picker.phtml`, on every page. Keys: arrows, Page Up and Down
(Shift for a year), Home, End, Enter, Escape. The native inputs stay in the form, visually hidden, with their names,
values, min, max, required, disabled and read-only state; the picker writes them with `input` and `change` events. Opt
out with `data-date-picker="off"` on the input or `[data-date-picker-skip]` around it.

### Colour field

**What and when.** Every `<input type="color">`, and any input marked `data-colour-field`, becomes one field (I-22):
the swatch, the hex code (typable: "#abc", "abc", "#aabbcc"; checked on leaving or Enter, written out as #RRGGBB), the
colour's name and a chevron. The swatch, the chevron or ↓ opens the picker: a saturation and brightness square (drag,
or arrows with Shift for 10, Page Up/Down, Home/End), a hue slider, the hex code, a pipette where the browser has the
EyeDropper API, and swatches. Under 40rem the picker is a bottom sheet. Read-only keeps the swatch, not the chevron.

**Options** (attributes on the input):

| Attribute | Effect |
| --- | --- |
| `data-colour-field` | makes any input a colour field; `"inline"` draws the picker in place without the field (the Appearance accent colour); `"off"` leaves it alone |
| `data-colour-field-name` | the colour's name after the hex code |
| `data-colour-field-group`, `data-colour-field-swatches` | inputs of a group offer each other as swatches, under that label; a `datalist` adds more |
| `data-colour-field-format="bare"` | writes RRGGBB without `#` |
| `data-colour-field-hex="off"` | no hex input in an inline picker |
| `data-colour-field-image='{"upload":…,"media":…,"template":…}'` | the value may also be an image (a visual swatch) |
| `[data-colour-field-skip]` | around inputs to leave alone |

With `data-colour-field-image` the picker has Colour and Image (`ha-segmented`). Image shows an
[image row](#image-upload-and-image-row), or with none, the upload zone cloned from the `<template>` with that id (an
`<input type="file">` with `FileField::attribute()`). The file goes to `upload` (form key and `datafile`); the
`file_path` it answers is the value. While it uploads the native input has `data-colour-field-uploading`.

**Named styles.** `colour-field.*` (`field`, `swatch`, `hex`, `name`, `toggle`, `panel`, `area`, `hue`, `swatches`…),
handed to the script by `ColourField::config($styles)`.

**Script and events.** `ui-colour-field.js` with `ui/colour-field.phtml`, on every page. Escape closes the picker and
returns focus. The native input stays in the form, visually hidden, and posts. The field writes it in the input's own
format (lower case for a colour input, otherwise the case typed) with `input` and `change` events, and follows a
script setting `.value`, a reset and `disabled`/`readonly`. Used by visual swatch options
(`product-attribute/visual-swatch.phtml`), the Appearance colours and configuration fields holding one colour
(`ColourField::configFormat()`: `single-hex-color-validator`).

### Choice cards

**What and when.** One of 2–5 options that each need a short explanation (design system Choice cards, I-11): white
cards with a title, one line of text, an optional icon and a radio mark; the chosen card is tinted with an accent edge.
Short labels without explanations are choice chips instead. Use icons for every card in a group or for none.

The cards are native radios inside labels, so the keyboard, focus rings, `disabled` and form reset need no script.
Either the group posts itself (give it the field's `name`; when no option matches `value`, the first available one is
checked, as a select would), or it drives a select already on the page (give the select's `id` in `select` and hide the
select; the cards then post nothing). Use `select` where other scripts read the select.

**Print it.**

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

`ChoiceCards::options($options, $value)` returns the normalised option list the template prints.

**Named styles.** `choice-cards.*`: `group`, `legend`, `cards` / `cards-2`, `card` (the `<label>`), `input` (the radio,
`sr-only`), `icon`, `text`, `title`, `desc`, `mark` with `mark-icon` (`compatibility/check`, `stroke-width` 3). Markup
a script builds (a dialog's radio tiles) uses the same names.

**Script and events.** With `select`, `picker.js` (every native form) copies a picked card to the select, fires `input`
and `change` on it, and follows the select when it changes or is disabled elsewhere (reset, draft, "Use default
value").

### Choice chips with an empty option

**What and when.** A select shown as choice chips can show its empty option as a chip.

**Options.** Placement hint `emptyChoice`: `''` makes the empty option a chip of its own (the category theme's "No
change"); any other value leaves the empty option out and shows that value's chip as chosen while the select is empty
(display mode: empty reads as `PRODUCTS`).

**Named styles.** `picker.chips`, `picker.chip`.

**Script and events.** `field.phtml` prints `data-picker-empty-choice`; `picker.js` does the rest. The select keeps its
value, so what is posted does not change.

### Default choice

**What and when.** A field shown as a dropdown of toggles (design system Default choice, I-10): the question and an "n
of m" count, one row per option with a toggle (and a star when one option is the default), and a note. The stock
select stays in the form and is the only thing posted; the control writes to it and fires `input` and `change`, so
scope hints, "Use default value", drafts, reset and save keep working. When the options are not the ones the hint
expects, the field keeps the normal select.

**Options.** Two modes:

- **Values** (product Visibility): each option value of a single select stands for a set of rows that are on. The hint
  lists the `rows` and, under `values`, which rows each value means (the values must match exactly). `none` is the
  button text when every row is off.
- **Default** (category sort options): a multiselect for "which" plus a second select, named in `default`, for "which
  one first". Each row's star sets the default; the default's toggle and the last toggle on stay on. The default
  select's field is hidden and its "Use Config Settings" follows the list's. Optional `descriptions` by option value
  and `first` ("%1 first", in the button). Star labels come from `PickerConfig::labels()`.

`inherited: {on: [keys], default: key}` shows what the configuration gives while the fieldset uses Config Settings;
`Model\Category\FormFields` fills it from `Model\Category\InheritedSettings` for the category sort options.

**Script and events.** `picker.js`; `product/field.phtml` prints the hint's `toggles` as `data-picker-toggles`.

**Extend.** Add a `Hyva\AdminCompatibility\Model\Form\FieldPresentationInterface` to `Model\Form\FieldExtensions`'
`presentations` in `etc/adminhtml/di.xml`. `present()` gets the field's UI component configuration and returns `null`
(not this field) or hints merged into the field array. `Model\Form\Presentation\VisibilityToggles` and
`SortByDefaultChoice` are the shipped hints.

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

### Category tokens

**What and when.** The category selector field as Record inputs I-19: a select-looking box that opens the category
picker, each category a token with its path as a quiet key ("Living Room › **Seating**"), and a line under it. The
product's Categories field uses it; the posted `product[category_ids][]` is unchanged.

**Options.** `ViewModel\CategorySelector::fieldAttribute()` with `appearance => 'tokens'` and
`summary => ['one' => …, 'many' => '%1 …']`; other options in [Choose categories](form-extensions.md#choose-categories).

**Named styles.** `picker.token`, `picker.token-more`.

### Search result preview

**What and when.** How the record may look in search results (site › path › URL key, title, description), updated
live from its form. `field.phtml` prints it inside the `meta_description` field, so it follows that field on the
product, category and CMS page.

**Print it.** `templates/ui/search-preview.phtml`. Elsewhere, set block data `search_preview` (`site`, `path`,
`title`, `text`, `key`, `id`; `FieldAddons::preview($field)` gives `site` and `path`) and fetch the template from the
same block.

**Options.** `labelHidden` (placement hint `searchPreviewLabelHidden`) drops the visible "How it may look in search
results", as the category page does.

**Script and events.** It reads fields by `data-product-field-code`: title `meta_title`, then `name`/`title`;
description `meta_description`; key `url_key`/`identifier`, else the name as a slug.

## Lists and tables

### Data table in a card

**What and when.** A table that fills a section card edge to edge (variants, bundle items, linked products…).

**Named styles.** `data-table.*`: `scroll` (sideways scroll), `table`, `head-cell`, `row` (hover tint, `group/row` for
`control.row-more`; `data-off` tones it down), `cell`, `num` (right-aligned tabular numbers), the identity cell
(`identity`, 48px `thumb`, `name-link` or `name`, `sub` for the SKU line), `more-cell` for the row [menu](#menu),
`badge`, `badge-info`, `badge-danger`, `badge-neutral`, and `foot`. Give rows `data-off-page:hidden` when paged.

**Print it.** The pager is `templates/ui/table-pager.phtml`:

```php
<?= $block->getLayout()->createBlock(Template::class)->setTemplate('Hyva_AdminCompatibility::ui/table-pager.phtml')
    ->setData('pager', ['one' => __('1 variant'), 'many' => __('%1 variants'), 'size' => 20,
        'sizes' => [20, 30, 50, 100], 'label' => $tableLabel, 'count' => $count])->toHtml() ?>
```

**Script and events.** `js/ui-table-pager.js` (load it in the page's layout head) pages rows that are all on the page:
`data-pager-scope` on a common ancestor, `data-pager-rows` on the `<tbody>`. Rows with `hidden` are not counted; rows on
other pages get `data-off-page`. Rows added or hidden later are picked up; the page-size select never posts or marks the
form as changed.

### Repeating rows

**What and when.** Rows of inputs the merchant adds and removes (I-21): gift card amounts, tier prices, a customisable
option's values. Every input has a label naming its row ("Price, row 2"), renumbered after adds and removes. Remove is
neutral at rest and red on hover (`menu/trash-2`); "+ Add a …" sits under the rows.

**Print it.** `product/amount-rows.phtml` (gift card amounts) prints them in PHP. Tier prices, and any translated row
editor with `'layout' => 'table'` and `'columns'`, are drawn by `product-collection-rows.js`: the currency (the row's
website's) or % joined to the amount, the row count beside the card's title and the [card empty
state](#card-empty-state). A column whose only choice is the one every row has (a single website) is left out but still
posted. Under 35rem the first cell takes a line and the others go two to a line with captions. Customisable options
use the same rows (`product-collection-options.js`) with a grip per row ([Reorder rows](form-extensions.md#reorder-rows)).

**Named styles.** `repeating-rows.*`: `frame`, `head` (column headings from 35rem), `rows`, `row`, `cells` (plus the
template's own `@min-[35rem]:grid-cols-[…]`), `first` (the cell on its own line under 35rem), `remove`, `add`, `empty`.

**Extend.** [Add or restyle a product collection kind](form-extensions.md#add-or-restyle-a-product-collection-kind).

### Value pill

**What and when.** An attribute value as a quiet outlined pill, with a 12px swatch when it has one: an
`<svg viewBox="0 0 12 12"><circle cx="6" cy="6" r="6" fill="#hex"/></svg>` for a colour or an `<img>` for an image.
Used by the variants section (`product/widgets/configurations.phtml`).

**Named styles.** `value-pill.*`: `pill`, `swatch`, and `option`, `name`, `pills` for an option's name followed by its
values.

**Extend.** `Model\Product\ConfigurableSwatches::forOptions()` returns Magento's visual swatches by option ID.

### Product lists

**What and when.** Lists of products on a record page and their controls: grouped and related products
(`product/collection/grouped.phtml`, `related.phtml`) and [Manage products](#manage-products).

**Named styles.** `product-list.*`:

- Rows: `thumb-sm` (32px) or `thumb` (40px) with `image` over the placeholder icon; `name-link` or `name`; `sub` under
  the name, with `badge` (Disabled) or `badge-warning` (Out of stock) before the SKU.
- Remove: `$styles->button('small', 'quiet', true)` plus `product-list.remove`. Removing is undone with Cancel or by not
  saving, so it asks nothing.
- `row-actions`: a white plate at the end of a `group/row relative` row with icon buttons (Open product, Remove), shown
  on hover or focus and always on touch screens.
- Ordered list with columns (grouped products): `ordered` around `ordered-head` and `ordered-row`, both with the same
  `columns-*` grid; `grip`, `ordered-cell`, `ordered-number`. Below 36rem of card width the columns wrap under the
  product; `data-off` tones a row down. A column heading's explanation is a `tip` button with `data-admin-tooltip`.
- `title-row` and `count`: a card title with its count ("Related products 2").

### Related list and Add field

**What and when.** A card's short list of products (related products, up-sells, cross-sells): one row per product
(32px thumbnail, name link, Disabled / Out of stock badges, remove), the title with its count, then the Add field. Past
10 products it shows the first 10 and "Show all N in Manage products". The Add field finds products by name or SKU and
adds them one at a time; products already in the list show "Added". Typing in it does not mark the form as changed.

**Print it.** Print `ui/add-product-field.phtml` once per page and load its script, as `product/collection/related.phtml`
does (`$kinds` is `ViewModel\ProductCollectionKinds`):

```php
<?php if ($kinds->claim('ui:add-product-field')): ?>
    <?= $block->getLayout()->createBlock(Template::class)
        ->setTemplate('Hyva_AdminCompatibility::ui/add-product-field.phtml')->toHtml() ?>
    <script defer src="<?= $escaper->escapeUrl($block->getViewFileUrl('Hyva_AdminCompatibility::js/ui-add-product-field.js')) ?>"></script>
<?php endif; ?>
```

```js
const field = window.hyvaAdminAddProductField.create({
    label: 'Add a related product by name or SKU',
    source: window.hyvaAdminProductSelector.listingSource({ url, namespace, params }),
    include: item => item.entity_id !== currentId,
    isAdded: item => ids.has(String(item.entity_id)),
    onAdd: item => { /* add a row */ },
    more: { label: 'Paste SKUs or put the list in order in Manage products', onClick: openManage }, // optional
    lead: 'plus',                                // optional leading icon (default: search)
});
card.append(field.element);   // field.refresh() after the list changed elsewhere, field.close()
```

**Named styles.** `product-list.related`, `product-list.related-item`, `product-list.count`, `product-list.add-*`.

**Script and events.** ↑ ↓ move, Enter or a click adds, Escape closes the results and nothing else; Enter never
submits the form. `listingSource()` comes from the product selector
([Open the product selector](form-extensions.md#open-the-product-selector)).

### Manage products

**What and when.** The products of a list in one dialog: add by name or SKU, paste SKUs (found, already in the list,
not found, then "Add N products"), put them in order ([Reorder rows](form-extensions.md#reorder-rows)), view the
enabled, disabled or out of stock ones (the order changes only in All), remove some, then Done. Nothing changes on the
page until Done; Cancel, Escape and × leave it as it was. Grouped and related products open it.

**Print it.** Once per page, after the product selector (`product/selector.phtml`):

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

**Named styles.** `product-list.*` (`ordered*`, `paste*`, `add-*`), `control.dialog*`.

**Script and events.** It reads the listing through `window.hyvaAdminProductSelector.listingSource(source)` and uses
the Add field, so load the selector first (`api.productSelector()` in a
[collection kind](form-extensions.md#add-or-restyle-a-product-collection-kind)). Paste SKUs sends at most 200 SKUs as
`hyva_product_skus`, one per line; `Model\Product\SelectorFields` filters on them exactly, and listing items carry
`is_in_stock`. Category products do not use it.

## Media and files

### File tile

**What and when.** A file on a small white tile whose icon shows its type, read from the end of its name (`files/*`:
archive, text, image, video, audio, 3D model, spreadsheet, code, font, licence key; `files/link` for a link,
`files/file` otherwise).

**Print it.** `FileTile::icon($fileName, $link = false)` picks the icon. `FileTile::types()` (ending => icon) and
`FileTile::icons()` hand the map to a script.

**Named styles.** `file-tile.*`: `tile` (32px, list rows) or `tile-lg` (40px) with `icon` / `icon-lg`.

### Image upload and image row

**What and when.** The shared file field. Image fields get the U1 zone (I-13a: "Drag and drop or click to upload",
types and size, "or paste with ⌘V", From the gallery in the corner when the Media Gallery picker is on the page); other
files get the U3 row. A chosen file becomes an image row (I-13b, I-23): thumbnail (or a file-type tile), name,
"W × H · size", Replace (a menu with Upload and From the gallery, or a button) and Remove (neutral, red on hover).

**Print it.**

```php
<?php use Hyva\AdminCompatibility\Ui\FileField; ?>
<input type="file" name="<?= $escaper->escapeHtmlAttr($name) ?>" accept="image/*"
    <?= /* @noEscape */ FileField::attribute($escaper, ['image' => true], $styles) ?>>
<?= /* @noEscape */ FileField::current($escaper, $path, $url, $caption, $deleteControlHtml, $styles) ?>
```

`current()` draws the stored file as an image row with your delete control at the end; a single-file field shows it
instead of the zone until a new file is chosen or the stored one is marked for deletion.
`ImageRow::removeButton($styles)` and `ImageRow::replaceButton($styles)` give the row's button classes.

**Options.** `image`, `hint`, `maxSize`, `list`, and `layout` (`zone` or `row`; images default to the zone). See
[Use the shared file field](form-extensions.md#use-the-shared-file-field).

**Named styles.** `image-upload.*` (`zone`, `zone-corner`, `row`, `row-button`, `icon`, `title`, `hint`, `progress*`…)
and `image-row.*` (`row`, `thumb`, `image`, `file-type`, `text`, `name`, `meta`, `actions`, `remove`).

**Script and events.** `file-field.js`, on every native page.

### Image gallery

**What and when.** The product's images (I-14, `product/widgets/gallery.phtml`): tiles in order, the Main badge on the
image with Magento's base role (`image`), its label (alt text, or "No alt text") under each tile, an Add images tile
(Upload, From the gallery, Add a video) and a help line. Each tile's "⋯" menu has Make main, Edit label or Edit video,
Hide on the product page, Roles as checkable rows, then Remove. Uploads show a progress tile with Cancel; removed
images leave an Undo tile until saved. The posted fields are unchanged.

**Named styles.** `image-gallery.*` (`grid`, `item`, `thumb`, `label`, `main`, `more`, `add`, `uploading`, `removed`…).

**Script and events.** `product-gallery.js`. Reorder by dragging (touch: long press) or from the keyboard (Space or
Enter lifts, arrows move, Space drops, Escape cancels), announced in a status region.

### Category image

**What and when.** `category/image.phtml`. With no image, a dashed zone uploads (click or drop) and, when the category
has four product images, a Suggested column offers them with Browse all; otherwise From the gallery sits in the zone's
corner. With an image, an [image row](#image-upload-and-image-row) shows it with a Replace menu (upload, or the Media
Gallery) and Remove.

**Named styles.** `image-upload.*`, `image-row.*`. Dragging sets `data-dragging` on the field; style it with
`in-data-dragging:`.

## Editors and dialogs

### Editor row

**What and when.** Content edited somewhere else (design system Editor row, I-15 Hyvä CMS and I-16 Page Builder): an
icon tile, the editor's name, a state badge (Live, Draft, Fallback…; a state, never an action), a meta line, the button
that opens the editor ("Add content" when empty), "⋯" for the rest and an optional strip under it: `info` (what
shoppers see) or `brand` (an offer to move to Hyvä CMS, with its own action).

**Print it.**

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

**Options.** `brand` tints the tile for Hyvä CMS. Controls without `href` are buttons. `newTab` adds the external-link
icon; its `ariaLabel` and `tooltip` should say so. A menu item may have a second line, `note`; a `destructive` one goes
last after a rule. `data` keys must be plain names (others are dropped).

**Named styles.** `editor-row.*` (`root`, `main`, `main-pending`, `tile`, `tile-brand`, `name`, `meta`, `badge`,
`actions`, `strip`, `strip-info`, `strip-brand`, `menu-item-note`…). The menu uses `control.view-menu*`. The main part
gives its bottom corners to a strip that is not `hidden`.

**Script and events.** Load `grid-actions.js` for the menu. Every Page Builder field
(`product/widgets/page-builder.phtml`: product, category and CMS page forms) is an editor row: Page Builder, Live and
the number of rows, Edit (Add content when empty) opening the stage dialog, and "⋯" with Edit HTML source (unfolds the
posted textarea) and Remove content. The textarea, its name and value are unchanged.

**Extend.** Another editor can take a Page Builder field over without touching the theme: add a child block to the
field's `pageBuilder` block (`hyva.admin.product.page-builder`, `hyva.admin.category.page-builder`). Each child is
rendered twice with `field`, `fallback` (the id of Page Builder's part) and `slot`: `above` (its own row above Page
Builder's) and `strip` (one strip element under Page Builder's row). A child that takes over sets block data
`takeover` while rendering `above`; Page Builder's row then starts folded (still posted). A
`[data-editor-fallback-toggle]` button with `aria-controls` = `fallback` unfolds it (`data-label-collapsed` /
`data-label-expanded` swap its text). Dispatch `hyva:admin-editor-row:takeover` with `detail.active` on the
`[data-product-page-builder]` widget to fold or unfold it later; the badge then reads Fallback or Live. Hyvä CMS does
this in `module-cms` (`catalog/cms-row.phtml`).

### Bundle option dialog

**What and when.** Edits or adds a bundle option: Name (required), "Shoppers pick" as four radio tiles styled like
[choice cards](#choice-cards) in two groups (One item: Radio buttons / Drop-down; Several items: Checkboxes /
Multi-select), a Required switch, and Cancel / Apply. A type Magento offers beyond the four gets a tile under Other.

**Print it.** `product/bundle-option-dialog.phtml` (claimed as `bundle:option-dialog`) prints a
`<template data-bundle-option-dialog-template>` with a native `<dialog>`.

**Named styles.** `control.dialog*` (alias `dialog`…), `choice-cards.*`.

**Script and events.** `product-collection-bundle.js` clones it once into `document.body` (outside the form, so its
inputs never post) and opens it with `open({ mode: 'edit' | 'add', option, typeOptions, opener })`, which resolves
`{ title, type, required }` or null. Add mode reads "Add an option" / "Add option". Focus goes to Name and returns to
the opener; Escape, the backdrop and Cancel resolve null.

### Edit file dialog

**What and when.** Edits downloadable Files and Free previews: Title, the file as an Upload / Link setting (uploads go
to Magento's downloadable upload endpoints; a current file shows on a [file tile](#file-tile) with Replace), a Free
sample (Upload / Link, or none), Price (when files are sold separately) and Access (Downloads per purchase Unlimited /
Limited; Sharing Store setting / Allowed / Not allowed, with a note on what the store setting means).

**Print it.** `product/downloadable-file-dialog.phtml` (claimed as `ui:downloadable-file`) prints a
`<template data-downloadable-dialog>` with a native `<dialog>`. A segmented setting is a label row with the
`ha-segmented` group on its right and the pane it chooses underneath (`[data-dl-pane]`).

**Named styles.** `control.dialog*`, `control.dialog-form`, `file-tile.*`.

**Script and events.** `product-collection-downloadable.js` clones it once into `document.body` and opens it with
`window.hyvaAdminDownloadableFile.open()`. It writes the row only on Apply ("Add file" / "Add preview" when adding) and
resolves true, or false on Cancel, Escape or the backdrop. Focus goes to Title and returns to the opener.

## Category page

### Category tree

**What and when.** The category tree panel (`category/tree.phtml`, `category/tree-node.phtml`). Below 64rem it is a
popover drawer. Counts come from one grouped query (`Model\Category\TreeFacts`).

**Named styles.** `tree.*`: `tree`, `group`, `row`, `twisty`, `grip`, `name`, `name-disabled`, `count`, `status`,
`more`, `new-row`, `new-badge`. The current row has `data-current`; style it with `data-current:` variants.

**Script and events.** Rows are `a[role=treeitem]` inside `ul[role=tree][data-ui-tree]`. `ui-tree.js` gives any such
tree roving focus, arrow keys, Home/End and Shift+F10 for the row's `[data-ui-tree-more]` menu.

### Move a category

**What and when.** The one move flow (D-053): "Move <name>", "Now in <path>", then "Move into" with the whole tree as
the picker (catalogue headings, counts, guides), Expand or collapse all, a warning (`ha-alert-warning`) when the new
parent is in another catalogue, and a footer naming where it goes ("Into <b>Fireplaces</b>"), Cancel and Move. The
category, what is inside it and its current parent can't be picked.

**Print it.** `category/tree-move.phtml` with `category-tree-move.js`.

**Script and events.** Arrows, Home/End, Right/Left to open and close, Space to pick, Enter to pick and move; Escape
closes and returns focus. "Move to…" (row menu and the header's ⋯ menu) dispatches `hyva:category-move-open` on a row's
grip: it opens with nothing picked and moves the category last inside the new parent. A drop in the tree opens it with
the drop's parent picked and keeps the drop's place ("Into Living Room, after Tables") unless another parent is picked.

### Category placement

**What and when.** `Model\Category\Placement` maps category form fields to sections and cards. An unmapped field in a
stock fieldset gets a card named after the fieldset; a module's own fieldset gets its own section after the mapped
ones. Posted names and values are unchanged.

**Extend.** In `di.xml`, through its `sections`, `cards`, `fields` and `groups` arguments, merged over the defaults.

- `sections`: section ID => `label`, `sortOrder`. The default sections are `general`, `content`, `products`, `seo`
  and `design`.
- `cards`: card ID => `section`, `label`, `description`, `stack` (one field per row, as for a card of switches),
  `sortOrder`.
- `fields`: attribute code => `section`, `card`, `advanced` (shown under "Advanced"), `label`, `sublabel`, `notice`,
  `placeholder`, `chips`, `sortOrder`, `options` (option value => new label) and `emptyChoice`.
- `groups`: stock fieldset name => section ID. It says which section takes the fields of that fieldset that
  `fields` does not map. They go on a card named after the fieldset, at the end of that section. A module's own
  fieldset listed here joins that section the same way instead of becoming a section of its own. An entry replaces the
  default for that fieldset. The defaults are `general` => `general`, `content` => `content`, `display_settings` =>
  `products`, `search_engine_optimization` => `seo`, and `design` and `schedule_design_update` => `design`.

A card, field or fieldset placed in a section that does not exist is reported as a
[declaration mistake](start-maintainers.md#report-declaration-mistakes).

```xml
<type name="Hyva\AdminCompatibility\Model\Category\Placement">
    <arguments>
        <argument name="groups" xsi:type="array">
            <!-- The module's own vendor_feed fieldset becomes a card named after it, at the end of SEO. -->
            <item name="vendor_feed" xsi:type="string">seo</item>
        </argument>
    </arguments>
</type>
```

### Category page header

**What and when.** The category header scrolls away like the product page's, with the [record header](#record-header)
slim bar (`record-header.slimbar`, `slim`, `slim-back`, `slim-title`): back to the parent, the name, the unsaved note.
Discard shows while there are changes (it reloads the page) and the scope shows only its icon in the slim bar. "On this
page" sticks under whichever is at the top (`--ha-category-toolbar-height`).

A category not created yet is titled "Untitled category" (following the name as typed, in the breadcrumb and tree
too), with a "Not created yet" `StatusPill`, "Goes inside <parent>, last, number N", and Create as the save label,
unavailable until it has a name. The tree opens to the parent and shows the new category as its last row
(`tree.new-row`, dashed, with `tree.new-badge`; `Block\Adminhtml\Category\Tree::getPendingParent()`). The URL key says
"(optional)" (`showOptional`) and its placeholder shows the key Magento makes from the name. Only General shows, with an
info `ha-alert` saying more settings come once it exists; the other sections stay in the form, `hidden`, and post as
usual (a switched-on section with an empty required field stays visible).

**Script and events.** `category.js` moves the actions (`[data-category-actions]`) between
`[data-category-actions-slot="header"]` and `"slim"`, as `product-savebar.js` does. The editor root carries
`group/editor`, `data-product-slim` and `data-product-dirty`, so the same `group-data-[…]/editor` variants work on both
pages.

### Category products summary

**What and when.** The first four products as a small pile that fans out on hover, without "+N". With no products of
its own, an empty state says how many its subcategories show (`Model\Category\ProductsSummary`, `inside`).

## Order page

### Order tabs

**What and when.** The order page (`order/view.phtml`, `Model\Sales\OrderTabs`) builds its tabs from Magento's
`sales_order_tabs` block, so a tab another module adds there appears without further work.

- Information comes first and holds the order's cards. Invoices, Shipments, Credit memos, Comments and Transactions
  follow, each only when the admin may see it (its ACL resource) and the order has one; the count shows beside the
  label. An order with only Information shows no tab row.
- A document tab with one record links straight to its page; with several it opens a panel listing them, each row
  linking to its page. The link is given only when the admin may open that page (`Model\Sales\OrderDocumentLinks`);
  otherwise the tab keeps its panel. Comments is always a panel.
- Invoice, shipment and credit memo pages keep their own header and show the order's row below it
  (`OrderTabs::forDocument()`, `order/tabs.phtml`) with their own tab `aria-current="page"`: Information returns to the
  order, a tab with one record goes to its page, any other tab to the order with that tab open (`#shipments`). Only
  Magento's own tabs show there.
- The listing view (`?active_tab=order_invoices`) shows the same row as links.

**Named styles.** `record-header.tabs`, `record-header.tab`, `record-header.tab-count`.

**Script and events.** The row is a navigation landmark of links, not a `tablist`, because some tabs leave the page.
`order-tabs.js` shows one panel at a time and marks its link `aria-current="true"`; the open panel is in the URL hash
(`#invoices`), so it can be linked to and survives a reload. Without scripts the links jump to sections shown one after
another. The row scrolls sideways when it does not fit, with the current tab in view.

**Extend.** Add a block to `sales_order_tabs` as for the stock page:

```xml
<referenceBlock name="sales_order_tabs">
    <action method="addTab">
        <argument name="name" xsi:type="string">order_vendor_points</argument>
        <argument name="block" xsi:type="string">vendor_points_tab</argument>
    </action>
</referenceBlock>
```

The tab's id without `order_` becomes its hash (`#vendor-points`). It shows, in its `after` order, when `canShowTab()`
is true and `isHidden()` false. A tab block whose class includes `ajax` (or `skip_generate_content`) and has a
`getTabUrl()` loads that URL by POST, with the form key, the first time it opens; any other tab renders its block (or a
DataObject tab's `content`). Loaded markup loses its scripts, iframes, objects and embeds, so a tab that needs its own
scripts should be used through the panel's "Open on the original page" link. Blocks inside `sales_order_tabs` do not
make the page fall back (`StockSalesLayout::prepare()` with `tabSlots`).

### Order actions menu icons

**What and when.** The order's "⋯" menu shows an icon beside each action, chosen by the toolbar button's key (its id
without `_button`) in `Model\Sales\ActionIcons`: Edit, Send order email, Hold, Unhold, Reorder, Invoice, Ship, Credit
memo, Cancel and Void have one. A button without an entry shows its label alone.

**Extend.** In `di.xml`, the `icons` argument of `ActionIcons`: button key => icon name such as `menu/eye`. An empty
name removes a default.

## Product page placement

### Placement labels and narrow fields

**What and when.** `ViewModel\ProductSections` places the product form's fields in sections and cards.

**Options.** A field entry may be an array: `place` ("section/card") and `label`, the design's words for a stock field
("Product name", "Tax class"). The label goes through `__()`; Magento's own stays on the field as `labelOriginal`,
printed as `data-product-field-alias`, so the page's search finds either. Unmapped and third-party fields keep
Magento's labels. A card holding one field named like the card shows the name once, in its title. `wide` (true) gives a
short field the card's full width (the product name, so SKU and attribute set pair up).

**Script and events.** Every field of `product/field.phtml` is a size container (`@container/field`). Under 20rem the
scope tag shrinks to its icon (its label becomes the tooltip) and moves from inside the control to the end of the
label's line; a switch's two-line label keeps its second line full width. Without a visible label the icon stays inside
the control, or beside chips at the end of their row. A tag without an icon (an inherited "Default" or "Settings",
"Overridden") keeps its word.

### Placement menu links

**What and when.** A group that posts nothing (no fields, no inputs) can leave the page for a link in the header's More
menu to its own admin page for this product; a group that posts something stays a section. Magento_Review's Product
Reviews tab is mapped this way (Marketing › Reviews filtered to the product).

**Options.** A `ProductSections` group entry `['menuLink' => ['label', 'route', 'idParam', 'resource', 'icon']]`
instead of a "section/card": `route` with `idParam` => the product ID, shown only to users allowed `resource`.
