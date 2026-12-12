<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Template;

/**
 * The "Advanced" card that ends a section: settings few people change, folded behind a disclosure ("Advanced …
 * Show 9 fields"), as the category and product page designs do in Content, Stock and shipping, SEO and Design.
 *
 * A native `<details>` with SectionFrame::CARD: SUMMARY holds CHEVRON, the title and COUNT ("Show N fields", hidden
 * while open); BODY follows SectionFrame::CARD_BODY. Open it from the server when one of its fields holds a value other
 * than the default, and from a script when one is invalid or matches a search. See docs/ui-components.md.
 */
class AdvancedCard
{
    /** Add to SectionFrame::CARD on the `<details>`. */
    public const DETAILS = 'group/advanced';

    public const SUMMARY = 'flex min-h-12 cursor-pointer list-none items-center gap-2 px-5 py-3 text-body font-semibold'
        . ' text-ink hover:bg-control-hover focus-visible:outline-2 focus-visible:-outline-offset-2'
        . ' focus-visible:outline-focus [&::-webkit-details-marker]:hidden';

    /** Icons `compatibility/chevron-right`. */
    public const CHEVRON = 'size-3.5 shrink-0 text-muted group-open/advanced:rotate-90 motion-safe:transition-transform'
        . ' rtl:rotate-180';

    public const COUNT = 'ms-auto text-small font-normal text-secondary group-open/advanced:hidden';

    /** Add to SectionFrame::CARD_BODY: the summary already gives the body its top space. */
    public const BODY = 'pt-1!';

    /**
     * Print an Advanced card around fields already rendered (`body`). `attributes` go on the `<details>` and
     * `summaryAttributes` on its summary (plain names, as Partial::attributesHtml() takes them).
     *
     * @param array{
     *     body: string,
     *     count: int,
     *     id?: string,
     *     label?: Phrase|string,
     *     titleId?: string,
     *     open?: bool,
     *     attributes?: array<string, Phrase|string|int|bool|null>,
     *     summaryAttributes?: array<string, Phrase|string|int|bool|null>
     * } $card
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A renderer called from templates, like EditorRow::render().
    public static function render(Template $block, array $card): string
    {
        return Partial::render(
            $block,
            'Hyva_AdminCompatibility::ui/advanced-card.phtml',
            'hyvaAdminAdvancedCard',
            $card
        );
    }
}
