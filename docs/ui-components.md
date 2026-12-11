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
