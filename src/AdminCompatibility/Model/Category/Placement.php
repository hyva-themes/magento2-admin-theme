<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Hyva\AdminCompatibility\Model\DeclarationCheck;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Where the category form's fields go on the page: a declarative map from Magento's stock fields (by attribute
 * code) to a section and a card, with the design's wording. It only moves and relabels fields; names, values and
 * scope behaviour stay as Model\Category\FormFields built them.
 *
 * Anything the map does not know still shows: a field from a stock fieldset joins a card named after that fieldset at
 * the end of the fieldset's section, and a fieldset the map does not know (a module's own) becomes its own section
 * after the mapped ones. Modules can add or override entries through di.xml (the sections, cards and fields
 * arguments, merged over the defaults).
 *
 * arrange() returns sections in page order:
 *   [id, label, group (the fieldset it came from, for unmapped sections), cards: [id, label, description, fields],
 *    advanced: fields shown under "Advanced"]
 */
class Placement implements ArgumentInterface
{
    /**
     * Category page placement map, with module additions from di.xml merged over the defaults.
     *
     * @param array<string,array{label?:string,sortOrder?:int}> $sections
     * @param array<string,array{section?:string,label?:string,description?:string,stack?:bool,sortOrder?:int}> $cards
     *        (stack: one field per row, as for a card of switches)
     * @param array<string,array<string,mixed>> $fields attribute code => [section, card, advanced, label, sublabel,
     *        notice, placeholder, chips, sortOrder, options (option value => new label), emptyChoice (as choice
     *        chips: '' keeps the empty option as a chip, an option value shows that chip chosen while empty)]
     * @param array<string,string> $groups stock fieldset => section that takes its unmapped fields
     * @param DeclarationCheck|null $check reports a card or field placed in a section that does not exist
     */
    public function __construct(
        private readonly array $sections = [],
        private readonly array $cards = [],
        private readonly array $fields = [],
        private readonly array $groups = [],
        private ?DeclarationCheck $check = null
    ) {
    }

    /**
     * Sections of the category page in page order, with each form field placed on its card.
     *
     * @param list<array{id:string,label:string,fields:list<array<string,mixed>>}> $groups FormFields groups
     * @param array{parent?:string|null,leaf?:bool,name?:string,isNew?:bool,image?:array<string,mixed>|null} $context
     *        (leaf: the category has no subcategories; name: its saved name, for hints that quote it; isNew: not
     *        created yet)
     * @return list<array<string, mixed>>
     */
    public function arrange(array $groups, array $context = []): array
    {
        $sections = $this->sectionMap();
        $cards = $this->cardMap();
        $fields = $this->fieldMap($context);
        $this->checkSections($sections);
        $groupSections = $this->groups + [
            'general' => 'general',
            'content' => 'content',
            'display_settings' => 'products',
            'search_engine_optimization' => 'seo',
            'design' => 'design',
            'schedule_design_update' => 'design',
        ];

        $page = [];
        foreach ($sections as $id => $section) {
            $page[$id] = ['id' => $id, 'label' => $section['label'], 'group' => null, 'cards' => [], 'advanced' => []];
            foreach ($cards as $cardId => $card) {
                if ($card['section'] === $id) {
                    $page[$id]['cards'][$cardId] = [
                        'id' => $cardId,
                        'label' => $card['label'],
                        'description' => $card['description'] ?? '',
                        'stack' => !empty($card['stack']),
                        'fields' => [],
                    ];
                }
            }
        }
        $extra = [];
        $order = 0;
        foreach ($groups as $group) {
            foreach ($group['fields'] as $field) {
                $code = (string) ($field['scope'] ?? $field['name']);
                $place = $fields[$code] ?? null;
                $sectionId = $place['section'] ?? null;
                // An entry may only relabel a field and name no section (PHP 8.5 deprecates a null offset).
                if (!$place || $sectionId === null || !isset($page[$sectionId])) {
                    $sectionId = $groupSections[$group['id']] ?? null;
                    if ($sectionId === null || !isset($page[$sectionId])) {
                        // A module's own fieldset: its own section, after the mapped ones.
                        $extra[$group['id']] ??= [
                            'id' => $group['id'], 'label' => $group['label'], 'group' => $group['id'], 'advanced' => [],
                            'cards' => ['main' => ['id' => 'main', 'label' => '', 'description' => '', 'fields' => []]],
                        ];
                        $extra[$group['id']]['cards']['main']['fields'][] = $field;
                        continue;
                    }
                    // A field the map does not know in a stock fieldset: a card named after the fieldset.
                    $cardId = 'more-' . $group['id'];
                    $page[$sectionId]['cards'][$cardId] ??= [
                        'id' => $cardId, 'label' => $group['label'], 'description' => '', 'fields' => [],
                    ];
                    $page[$sectionId]['cards'][$cardId]['fields'][] = $field;
                    continue;
                }
                $field = $this->relabel($field, $place);
                $field['placementOrder'] = (int) ($place['sortOrder'] ?? 0) * 1000 + $order++;
                if (!empty($place['advanced'])) {
                    $page[$sectionId]['advanced'][] = $field;
                    continue;
                }
                $cardId = (string) ($place['card'] ?? 'main');
                $page[$sectionId]['cards'][$cardId] ??= [
                    'id' => $cardId, 'label' => '', 'description' => '', 'fields' => [],
                ];
                $page[$sectionId]['cards'][$cardId]['fields'][] = $field;
            }
        }

        foreach ($page as &$section) {
            foreach ($section['cards'] as &$card) {
                usort($card['fields'], static fn (array $a, array $b): int
                    => ($a['placementOrder'] ?? PHP_INT_MAX) <=> ($b['placementOrder'] ?? PHP_INT_MAX));
            }
            unset($card);
            usort($section['advanced'], static fn (array $a, array $b): int
                => ($a['placementOrder'] ?? 0) <=> ($b['placementOrder'] ?? 0));
            $section['cards'] = array_values($section['cards']);
        }
        unset($section);
        foreach ($extra as &$section) {
            $section['cards'] = array_values($section['cards']);
        }
        unset($section);

        return array_values(array_merge($page, $extra));
    }

    /**
     * @return array<string, array{label: string}>
     */
    /**
     * Report a card or field a module placed in a section the page does not have: it would move without a word.
     *
     * @param array<string,array<string,mixed>> $sections
     * @return void
     */
    private function checkSections(array $sections): void
    {
        foreach (['cards' => $this->cards, 'fields' => $this->fields, 'groups' => $this->groups] as $argument => $map) {
            foreach ($map as $id => $entry) {
                $section = is_array($entry) ? ($entry['section'] ?? null) : $entry;
                if ($section === null || isset($sections[(string) $section])) {
                    continue;
                }
                $this->check ??= ObjectManager::getInstance()->get(DeclarationCheck::class);
                $this->check->report(sprintf(
                    '%s "%s" in %s\'s %s argument is placed in section "%s", which does not exist.%s Sections: %s.',
                    $argument === 'groups' ? 'Fieldset' : ($argument === 'cards' ? 'Card' : 'Field'),
                    $id,
                    self::class,
                    $argument,
                    $section,
                    $this->check->suggestion((string) $section, array_keys($sections)),
                    implode(', ', array_keys($sections))
                ));
            }
        }
    }

    /**
     * Page sections by ID with their labels, defaults merged with di.xml, in sort order.
     *
     * @return array<string, array{label: string, sortOrder: int}>
     */
    private function sectionMap(): array
    {
        $defaults = [
            'general' => ['label' => (string) __('General'), 'sortOrder' => 10],
            'content' => ['label' => (string) __('Content'), 'sortOrder' => 20],
            'products' => ['label' => (string) __('Products'), 'sortOrder' => 30],
            'seo' => ['label' => (string) __('SEO'), 'sortOrder' => 40],
            'design' => ['label' => (string) __('Design'), 'sortOrder' => 50],
        ];
        $sections = array_replace_recursive($defaults, $this->sections);
        uasort($sections, static fn (array $a, array $b): int => ($a['sortOrder'] ?? 0) <=> ($b['sortOrder'] ?? 0));

        return $sections;
    }

    /**
     * Cards by ID with their section and label, defaults merged with di.xml, in sort order.
     *
     * @return array<string, array{section: string, label: string, description?: string}>
     */
    private function cardMap(): array
    {
        $defaults = [
            'name_url' => ['section' => 'general', 'label' => (string) __('Name and URL'), 'sortOrder' => 10],
            'visibility' => [
                'section' => 'general', 'label' => (string) __('Visibility'), 'stack' => true, 'sortOrder' => 20,
            ],
            'image' => ['section' => 'content', 'label' => (string) __('Image'), 'sortOrder' => 10],
            'description' => ['section' => 'content', 'label' => (string) __('Description'), 'sortOrder' => 20],
            'page' => ['section' => 'content', 'label' => (string) __('What the page shows'), 'sortOrder' => 30],
            'in_category' => ['section' => 'products', 'label' => (string) __('In this category'), 'sortOrder' => 10],
            'which' => ['section' => 'products', 'label' => (string) __('Which products show'), 'sortOrder' => 20],
            'list' => ['section' => 'products', 'label' => (string) __('Product list'), 'sortOrder' => 30],
            'search' => ['section' => 'seo', 'label' => (string) __('Search result'), 'sortOrder' => 10],
            'theme' => ['section' => 'design', 'label' => (string) __('Theme and layout'), 'sortOrder' => 10],
            'design_schedule' => ['section' => 'design', 'label' => (string) __('Design schedule'), 'sortOrder' => 20],
        ];
        $cards = array_replace_recursive($defaults, $this->cards);
        uasort($cards, static fn (array $a, array $b): int => ($a['sortOrder'] ?? 0) <=> ($b['sortOrder'] ?? 0));

        return $cards;
    }

    /**
     * Where each attribute goes and how it is labelled, by attribute code, defaults merged with di.xml.
     *
     * @param array{parent?:string|null,leaf?:bool,name?:string,isNew?:bool} $context
     * @return array<string, array<string, mixed>>
     */
    private function fieldMap(array $context): array
    {
        $parent = (string) ($context['parent'] ?? '');
        $defaults = [
            'name' => ['section' => 'general', 'card' => 'name_url', 'label' => __('Name'), 'sortOrder' => 1],
            'url_key' => [
                'section' => 'general', 'card' => 'name_url', 'label' => __('URL key'), 'sortOrder' => 2,
            ] + (!empty($context['isNew'])
                ? ['notice' => __('Leave it empty to make it from the name'), 'showOptional' => true]
                : []),
            'url_key_create_redirect' => ['section' => 'general', 'card' => 'name_url', 'sortOrder' => 3],
            'is_active' => [
                'section' => 'general', 'card' => 'visibility', 'label' => __('Enabled'),
                'sublabel' => !empty($context['isNew']) ? __('Customers can browse it once it’s created.')
                    : __('Customers can browse this category.'),
                'sortOrder' => 1,
            ],
            'include_in_menu' => [
                'section' => 'general', 'card' => 'visibility', 'label' => __('Show in the menu'),
                'sublabel' => __('In the storefront’s main navigation.'), 'sortOrder' => 2,
            ],
            // The editor row says how to edit it; TinyMCE's keyboard note has no place under it.
            'description' => ['section' => 'content', 'card' => 'description', 'labelHidden' => true, 'notice' => ''],
            // Choice chips (Record inputs I-07). Magento treats no display mode as products only, so an empty value
            // shows as that chip; the block field shows only while a block is part of the page (category.js).
            'display_mode' => [
                'section' => 'content', 'card' => 'page', 'label' => __('The page shows'), 'chips' => true,
                'sortOrder' => 1,
                'options' => [
                    'PRODUCTS' => __('Products'), 'PAGE' => __('A CMS block'), 'PRODUCTS_AND_PAGE' => __('Both'),
                ],
                'emptyChoice' => 'PRODUCTS', 'hideOptional' => true,
            ],
            'landing_page' => ['section' => 'content', 'card' => 'page', 'label' => __('CMS block'), 'sortOrder' => 2],
            'is_tailwindcss_jit_enabled' => [
                'section' => 'content', 'advanced' => true, 'label' => __('Generate Hyvä styles'),
                'sublabel' => __('Builds the CSS this category’s content needs.'),
            ],
            'is_anchor' => [
                'section' => 'products', 'card' => 'which', 'label' => __('Include products from subcategories'),
                'sublabel' => !empty($context['leaf'])
                    // phpcs:ignore Generic.Files.LineLength.TooLong
                    ? __('Has no effect until it has subcategories. Known in Magento as Anchor; needed for filters on parent categories.')
                    : __('Known in Magento as Anchor; needed for filters on parent categories.'),
            ],
            'available_sort_by' => [
                'section' => 'products', 'card' => 'list', 'label' => __('Sort options shoppers can pick'),
                'sortOrder' => 1,
            ],
            'default_sort_by' => [
                'section' => 'products', 'card' => 'list', 'label' => __('Sorted by default'), 'sortOrder' => 2,
            ],
            'filter_price_range' => [
                'section' => 'products', 'card' => 'list', 'label' => __('Price step in filters'), 'sortOrder' => 3,
            ],
            'meta_title' => [
                'section' => 'seo', 'card' => 'search', 'label' => __('Meta title'), 'sortOrder' => 1,
                'recommendedHint' => ($context['name'] ?? '') !== ''
                    ? __('Empty uses the name: “%1”', $context['name'])
                    : __('Search engines show about 60 characters'),
            ],
            'meta_description' => [
                'section' => 'seo', 'card' => 'search', 'label' => __('Meta description'), 'sortOrder' => 2,
                'recommendedLength' => 155, 'recommendedHint' => __('About 155 characters show in search results'),
                'searchPreviewLabelHidden' => true,
            ],
            'meta_keywords' => [
                'section' => 'seo', 'advanced' => true, 'label' => __('Meta keywords'),
                'notice' => __('Most search engines ignore these.'),
            ],
            'custom_use_parent_settings' => [
                'section' => 'design', 'card' => 'theme', 'label' => __('Use the parent category’s design'),
                'sublabel' => $parent !== '' ? __('%1’s theme and layout apply here.', $parent)
                    : __('The parent category’s theme and layout apply here.'),
                'sortOrder' => 1,
            ],
            // Theme as choice chips; "no theme of its own" is a chip too, worded like the layout's.
            'custom_design' => [
                'section' => 'design', 'card' => 'theme', 'label' => __('Theme'), 'sortOrder' => 2,
                'options' => ['' => __('No change')], 'emptyChoice' => '', 'hideOptional' => true,
            ],
            'page_layout' => [
                'section' => 'design', 'card' => 'theme', 'label' => __('Layout'), 'sortOrder' => 3,
                'options' => ['' => __('No change')], 'hideOptional' => true,
            ],
            'custom_apply_to_products' => [
                'section' => 'design', 'card' => 'theme', 'label' => __('Apply this design to its products'),
                'sublabel' => __('Products in this category use the same theme and layout.'), 'sortOrder' => 4,
            ],
            'custom_layout_update_file' => [
                'section' => 'design', 'advanced' => true, 'label' => __('Layout update'),
                'notice' => __('Files a developer added to the theme.'),
            ],
            'custom_design_from' => [
                'section' => 'design', 'card' => 'design_schedule', 'sortOrder' => 1, 'wide' => true,
                'dateRangeLabel' => __('Active from and to'),
                'dateRangeHint' => __('The theme and layout above apply between these dates'),
            ],
            'custom_design_to' => ['section' => 'design', 'card' => 'design_schedule', 'sortOrder' => 2],
        ];

        return array_replace_recursive($defaults, $this->fields);
    }

    /**
     * The field with the labels, hints and display flags its placement entry overrides.
     *
     * @param array<string,mixed> $field
     * @param array<string,mixed> $place
     * @return array<string, mixed>
     */
    private function relabel(array $field, array $place): array
    {
        foreach ([
            'label', 'sublabel', 'notice', 'placeholder', 'recommendedHint', 'dateRangeLabel', 'dateRangeHint'
        ] as $key) {
            if (isset($place[$key])) {
                $field[$key] = (string) $place[$key];
            }
        }
        if (isset($place['recommendedLength'])) {
            $field['recommendedLength'] = (int) $place['recommendedLength'];
        }
        foreach (['chips', 'labelHidden', 'hideOptional', 'showOptional', 'wide', 'searchPreviewLabelHidden'] as $key) {
            if (!empty($place[$key])) {
                $field[$key] = true;
            }
        }
        // New words for some options (values unchanged) and how an empty value shows as choice chips.
        if (!empty($place['options']) && isset($field['options']) && is_array($field['options'])) {
            $field['options'] = array_map(static function ($option) use ($place) {
                if (is_array($option) && is_scalar($option['value'] ?? null)
                    && isset($place['options'][(string) $option['value']])
                ) {
                    $option['label'] = (string) $place['options'][(string) $option['value']];
                }
                return $option;
            }, $field['options']);
        }
        if (isset($place['emptyChoice'])) {
            $field['emptyChoice'] = (string) $place['emptyChoice'];
        }

        return $field;
    }
}
