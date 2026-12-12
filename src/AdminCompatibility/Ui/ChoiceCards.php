<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Hyva\AdminShell\Ui\ControlClasses as Classes;
use Magento\Framework\View\Element\Template;

/**
 * Choice cards: one of a few (2–5) options that each need a short explanation, as cards with a title, one line of
 * text, an optional icon and a radio mark (design system Choice cards, record inputs I-11).
 *
 * The cards are native radios, so arrow keys, Space, form reset and posting need no script. A group either posts
 * itself (give it the field's `name`) or drives a select that is already on the page (give it that select's id in
 * `select`): picker.js then keeps the select and the cards in step and the cards post nothing.
 */
class ChoiceCards
{
    public const GROUP = 'm-0 grid min-w-0 gap-1.5 border-0 p-0';
    public const LEGEND = Classes::LABEL . ' mb-1.5 p-0';
    // Columns of at least 200px; CARDS_2 holds two columns until they would get narrower than that, then one.
    public const CARDS = 'grid min-w-0 grid-cols-[repeat(auto-fit,minmax(min(100%,12.5rem),1fr))] gap-2';
    public const CARDS_2 = 'grid min-w-0 gap-2'
        . ' grid-cols-[repeat(auto-fit,minmax(max(min(100%,12.5rem),calc(50%-.25rem)),1fr))]';
    // White with a hairline; chosen: tinted with an accent edge, icon and title in the accent.
    public const CARD = 'group/ccard relative flex min-w-0 cursor-pointer items-start gap-2.5 rounded-control'
        . ' bg-surface p-3 text-start text-ink shadow-[inset_0_0_0_1px_var(--color-line)]'
        . ' hover:shadow-[inset_0_0_0_1px_var(--color-line-hover)] has-checked:bg-accent-subtle'
        . ' has-checked:shadow-[inset_0_0_0_1px_var(--color-accent)]'
        . ' has-checked:hover:shadow-[inset_0_0_0_1px_var(--color-accent)]'
        . ' has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus'
        . ' has-disabled:cursor-not-allowed has-disabled:opacity-60'
        . ' has-disabled:hover:shadow-[inset_0_0_0_1px_var(--color-line)]'
        . ' motion-safe:transition-[background-color,box-shadow] motion-safe:duration-(--duration-fast)'
        . ' motion-safe:ease-(--ease-out)';
    public const INPUT = 'sr-only';
    // 16px, the design system's Choice cards icon (icon-md).
    public const ICON = 'mt-0.5 size-4 flex-none text-muted group-has-checked/ccard:text-accent-strong';
    public const TEXT = 'grid min-w-0 flex-1 gap-0.5';
    public const TITLE = 'text-body font-medium wrap-anywhere group-has-checked/ccard:text-accent-strong';
    public const DESC = 'text-small text-muted';
    // The mark: a ring that fills with the accent and shows a check, 14px from the card's top and end edges.
    public const MARK = 'mt-0.5 me-0.5 grid size-4 flex-none place-items-center rounded-full bg-surface text-accent-ink'
        . ' shadow-[inset_0_0_0_1px_var(--color-line-strong)] group-has-checked/ccard:bg-action'
        . ' group-has-checked/ccard:shadow-none';
    public const MARK_ICON = 'invisible size-3 group-has-checked/ccard:visible';

    /**
     * Print a group of choice cards.
     *
     * @param array{
     *     id: string,
     *     label?: string|\Stringable,
     *     labelHidden?: bool,
     *     help?: string|\Stringable,
     *     name?: string,
     *     select?: string,
     *     value?: string|int|null,
     *     columns?: int,
     *     disabled?: bool,
     *     options: array<int|string, mixed>
     * } $group
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A renderer helper for templates, like StatusPill::render().
    public static function render(Template $block, array $group): string
    {
        $group['options'] = self::options($group['options'] ?? [], $group['value'] ?? null);
        $block->assign('hyvaAdminChoiceCards', $group);
        try {
            return $block->fetchView($block->getTemplateFile('Hyva_AdminCompatibility::ui/choice-cards.phtml'));
        } finally {
            $block->assign('hyvaAdminChoiceCards', null);
        }
    }

    /**
     * Normalise Magento-style options into cards and mark the chosen one.
     *
     * Takes `[['value' => …, 'label' => …], …]` or `[value => label]`. When no option matches the value the first
     * available one is chosen, as a select would.
     *
     * @return list<array{value: string, label: string, description: string, icon: string, disabled: bool,
     *     checked: bool}>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Pure helper shared by render() and its unit test.
    public static function options(array $options, string|int|null $value): array
    {
        $cards = [];
        foreach ($options as $key => $option) {
            if (!is_array($option)) {
                $option = ['value' => $key, 'label' => $option];
            }
            if (is_array($option['value'] ?? null)) {
                continue;
            }
            $cards[] = [
                'value' => (string) ($option['value'] ?? ''),
                'label' => (string) ($option['label'] ?? ''),
                'description' => (string) ($option['description'] ?? ''),
                'icon' => (string) ($option['icon'] ?? ''),
                'disabled' => !empty($option['disabled']),
                'checked' => false,
            ];
        }
        $value = $value === null ? null : (string) $value;
        $chosen = null;
        foreach ($cards as $index => $card) {
            if ($value !== null && $card['value'] === $value) {
                $chosen = $index;
                break;
            }
        }
        if ($chosen === null) {
            foreach ($cards as $index => $card) {
                if (!$card['disabled']) {
                    $chosen = $index;
                    break;
                }
            }
        }
        if ($chosen !== null) {
            $cards[$chosen]['checked'] = true;
        }

        return $cards;
    }
}
