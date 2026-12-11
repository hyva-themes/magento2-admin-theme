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
