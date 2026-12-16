<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\Category\SelectorTree;
use Hyva\AdminCompatibility\Model\DeclarationCheck;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The shared category selector: data for its template (rendered once per page by the layout handle
 * hyva_admin_category_selector) and the attribute that turns a field's own control into a selector field.
 *
 *   <select name="product[category_ids][]" multiple
 *       <?= $categorySelector->fieldAttribute(['store' => 1, 'selected' => $ids]) ?>>…</select>
 *   <input type="text" name="rule[conditions][1--1][value]"
 *       <?= $categorySelector->fieldAttribute(['multiple' => true]) ?>>
 *
 * The control keeps its name and value shape (selected options, or comma-separated IDs in a text input); the script
 * hides it and shows the selection as chips with a "Choose categories" button.
 */
class CategorySelector implements ArgumentInterface
{
    /**
     * @var bool Whether a page has claimed the selector template already.
     */
    private bool $rendered = false;

    /**
     * Category selector view model.
     *
     * @param UrlInterface $urls
     * @param SelectorTree $tree
     * @param Escaper $escaper
     * @param DeclarationCheck|null $check reports an option or value the selector does not know
     */
    public function __construct(
        private readonly UrlInterface $urls,
        private readonly SelectorTree $tree,
        private readonly Escaper $escaper,
        private ?DeclarationCheck $check = null
    ) {
    }

    /**
     * True the first time a page asks, so the template is rendered once.
     *
     * @return bool
     */
    public function claim(): bool
    {
        if ($this->rendered) {
            return false;
        }

        return $this->rendered = true;
    }

    /**
     * The selector's data endpoint (GET; children, search, lookup and branch modes).
     *
     * @return string
     */
    public function url(): string
    {
        return $this->urls->getUrl('hyva_admin_config/category/selector');
    }

    /**
     * Saved categories with their paths, so a field shows its chips without a request.
     *
     * @param list<int|string> $ids
     * @param int $store
     * @return list<array{id: string, name: string, path: list<string>, parents: list<string>, active: bool,
     *     children: int}>
     */
    public function nodes(array $ids, int $store = 0): array
    {
        $ids = array_map(
            'intval',
            array_filter($ids, static fn ($id): bool => is_scalar($id) && ctype_digit((string) $id))
        );

        return $ids ? $this->tree->lookup($ids, $store) : [];
    }

    /**
     * The selector's words (the dialog's data-labels; a field's own labels option overrides them).
     *
     * @return array<string, mixed>
     */
    public function labels(): array
    {
        return [
            'title' => __('Choose categories'),
            'titleSingle' => __('Choose a category'),
            'confirm' => __('Use selected categories'),
            'confirmSingle' => __('Use selected category'),
            'choose' => __('Choose categories'),
            'chooseSingle' => __('Choose category'),
            'change' => __('Change'),
            'none' => __('No categories selected'),
            'noneSingle' => __('No category selected'),
            'selected' => __('%1 selected'),
            'selectedNone' => __('Nothing selected'),
            'inside' => __('%1 selected inside'),
            'more' => __('+%1 more'),
            'less' => __('Show less'),
            'remove' => __('Remove %1'),
            'inactive' => __('Inactive'),
            'loading' => __('Loading categories…'),
            'loadingBranch' => __('Loading…'),
            'searching' => __('Searching…'),
            'results' => __('%1 matching categories'),
            'resultsSome' => __('Showing %1 of %2 matching categories. Type more to narrow the search.'),
            'empty' => __('No matching categories'),
            'emptyHint' => __('Try another name or a category ID.'),
            'tree' => __('No categories'),
            'reviewEmpty' => __('No categories selected yet'),
            'reviewEmptyHint' => __('Select categories in the tree or the search results, then review them here.'),
            'failed' => __('Categories could not be loaded'),
            'failedHint' => __('Check your connection and try again.'),
            'retry' => __('Try again'),
            'tooMany' => __('This branch has more than %1 categories. Select them in smaller branches.'),
            'branchFailed' => __('The categories inside %1 could not be loaded.'),
            'separator' => ' / ',
            'keySeparator' => ' › ',
        ];
    }

    /**
     * The data-category-selector-field attribute for a field's control.
     *
     * Options: multiple (default true), store (store view whose names are shown, default 0), selected (IDs whose chips
     * are rendered without a request), title, description, chooseLabel and chipLimit (chips shown before "+n more",
     * default 8); appearance "tokens" for the record field (a select-looking box with each category as a token keyed by
     * its path) with summary ['one' => '%1 category…', 'many' => '%1 categories…'], the line under it; presentation
     * "inline" opens the list under the field instead of a dialog (the product page design), with footerAction ['label'
     * => …, 'target' => element id], a button under the list that closes it and clicks that element.
     *
     * Shape of $options: array{multiple?: bool, store?: int, selected?: list<int|string>, title?: string,
     *     description?: string, chooseLabel?: string, chipLimit?: int, appearance?: string,
     *     summary?: array{one: string, many: string}, presentation?: string,
     *     footerAction?: array{label: string, target: string}}
     *
     * @param array $options
     * @return string
     */
    public function fieldAttribute(array $options = []): string
    {
        $this->checkOptions($options);
        $store = (int) ($options['store'] ?? 0);
        $config = array_filter([
            'multiple' => (bool) ($options['multiple'] ?? true),
            'store' => $store,
            'nodes' => isset($options['selected']) ? $this->nodes((array) $options['selected'], $store) : null,
            'title' => isset($options['title']) ? (string) $options['title'] : null,
            'description' => isset($options['description']) ? (string) $options['description'] : null,
            'chooseLabel' => isset($options['chooseLabel']) ? (string) $options['chooseLabel'] : null,
            'chipLimit' => isset($options['chipLimit']) ? (int) $options['chipLimit'] : null,
            'appearance' => isset($options['appearance']) ? (string) $options['appearance'] : null,
            'summary' => isset($options['summary']) ? array_map('strval', (array) $options['summary']) : null,
            'presentation' => isset($options['presentation']) ? (string) $options['presentation'] : null,
            'footerAction' => isset($options['footerAction']['label'], $options['footerAction']['target'])
                ? [
                    'label' => (string) $options['footerAction']['label'],
                    'target' => (string) $options['footerAction']['target']
                ]
                : null,
        ], static fn ($value): bool => $value !== null);

        return 'data-category-selector-field="' . $this->escaper->escapeHtmlAttr(
            json_encode($config, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)
        ) . '"';
    }

    /**
     * Report an option fieldAttribute() does not know, or an appearance or presentation the selector does not have.
     *
     * @param array $options
     * @return void
     */
    private function checkOptions(array $options): void
    {
        $known = [
            'multiple', 'store', 'selected', 'title', 'description', 'chooseLabel', 'chipLimit', 'appearance',
            'summary', 'presentation', 'footerAction',
        ];
        $values = ['appearance' => ['tokens'], 'presentation' => ['inline']];
        $unknown = array_diff(array_keys($options), $known);
        $wrong = array_filter($values, static fn (array $allowed, string $key): bool
            => isset($options[$key]) && !in_array($options[$key], $allowed, true), ARRAY_FILTER_USE_BOTH);
        if (!$unknown && !$wrong) {
            return;
        }
        $this->check ??= ObjectManager::getInstance()->get(DeclarationCheck::class);
        $where = 'the options of ' . self::class . '::fieldAttribute()';
        $this->check->names($unknown, $known, 'category selector option', $where);
        foreach (array_keys($wrong) as $key) {
            $this->check->report(sprintf(
                '%s "%s" in %s is not one the selector has: %s.',
                $key,
                is_scalar($options[$key]) ? (string) $options[$key] : get_debug_type($options[$key]),
                $where,
                implode(', ', $values[$key])
            ));
        }
    }
}
