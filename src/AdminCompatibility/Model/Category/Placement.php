<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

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
     * @param array<string, array{label?: string, sortOrder?: int}> $sections
     * @param array<string, array{section?: string, label?: string, description?: string, stack?: bool, sortOrder?: int}> $cards
     *        (stack: one field per row, as for a card of switches)
     * @param array<string, array<string, mixed>> $fields attribute code => [section, card, advanced, label, sublabel,
     *        notice, placeholder, chips, sortOrder]
     * @param array<string, string> $groups stock fieldset => section that takes its unmapped fields
     */
    public function __construct(
        private readonly array $sections = [],
        private readonly array $cards = [],
        private readonly array $fields = [],
        private readonly array $groups = []
    ) {
    }

    /**
     * @param list<array{id: string, label: string, fields: list<array<string, mixed>>}> $groups FormFields groups
     * @param array{parent?: string|null, image?: array<string, mixed>|null} $context
     * @return list<array<string, mixed>>
     */
    public function arrange(array $groups, array $context = []): array
    {
        $sections = $this->sectionMap();
        $cards = $this->cardMap();
        $fields = $this->fieldMap($context);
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
                if (!$place || !isset($page[$sectionId])) {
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
            'design_schedule' => [
                'section' => 'design',
                'label' => (string) __('Scheduled design'),
                'description' => (string) __('The theme and layout above apply only between these dates.'),
                'sortOrder' => 20,
            ],
        ];
        $cards = array_replace_recursive($defaults, $this->cards);
        uasort($cards, static fn (array $a, array $b): int => ($a['sortOrder'] ?? 0) <=> ($b['sortOrder'] ?? 0));

        return $cards;
    }

    /**
     * @param array{parent?: string|null} $context
     * @return array<string, array<string, mixed>>
     */
    private function fieldMap(array $context): array
    {
        $parent = (string) ($context['parent'] ?? '');
        $defaults = [
            'name' => ['section' => 'general', 'card' => 'name_url', 'label' => __('Name'), 'sortOrder' => 1],
            'url_key' => ['section' => 'general', 'card' => 'name_url', 'label' => __('URL key'), 'sortOrder' => 2],
            'url_key_create_redirect' => ['section' => 'general', 'card' => 'name_url', 'sortOrder' => 3],
            'is_active' => [
                'section' => 'general', 'card' => 'visibility', 'label' => __('Enabled'),
                'sublabel' => __('Customers can browse this category.'), 'sortOrder' => 1,
            ],
            'include_in_menu' => [
                'section' => 'general', 'card' => 'visibility', 'label' => __('Show in the menu'),
                'sublabel' => __('In the storefront’s main navigation.'), 'sortOrder' => 2,
            ],
            'description' => ['section' => 'content', 'card' => 'description', 'labelHidden' => true],
            'display_mode' => [
                'section' => 'content', 'card' => 'page', 'label' => __('The page shows'), 'chips' => true, 'sortOrder' => 1,
            ],
            'landing_page' => ['section' => 'content', 'card' => 'page', 'label' => __('CMS block'), 'sortOrder' => 2],
            'is_tailwindcss_jit_enabled' => [
                'section' => 'content', 'advanced' => true, 'label' => __('Generate Hyvä styles'),
                'sublabel' => __('Builds the CSS this category’s content needs.'),
            ],
            'is_anchor' => [
                'section' => 'products', 'card' => 'which', 'label' => __('Include products from subcategories'),
                'sublabel' => __('Known in Magento as Anchor; needed for filters on parent categories.'),
            ],
            'available_sort_by' => [
                'section' => 'products', 'card' => 'list', 'label' => __('Sort options shoppers can pick'), 'sortOrder' => 1,
            ],
            'default_sort_by' => [
                'section' => 'products', 'card' => 'list', 'label' => __('Sorted by default'), 'sortOrder' => 2,
            ],
            'filter_price_range' => [
                'section' => 'products', 'card' => 'list', 'label' => __('Price step in filters'), 'sortOrder' => 3,
            ],
            'meta_title' => ['section' => 'seo', 'card' => 'search', 'label' => __('Meta title'), 'sortOrder' => 1],
            'meta_description' => [
                'section' => 'seo', 'card' => 'search', 'label' => __('Meta description'), 'sortOrder' => 2,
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
            'custom_design' => ['section' => 'design', 'card' => 'theme', 'label' => __('Theme'), 'sortOrder' => 2],
            'page_layout' => ['section' => 'design', 'card' => 'theme', 'label' => __('Layout'), 'sortOrder' => 3],
            'custom_apply_to_products' => [
                'section' => 'design', 'card' => 'theme', 'label' => __('Apply this design to its products'),
                'sublabel' => __('Products in this category use the same theme and layout.'), 'sortOrder' => 4,
            ],
            'custom_layout_update_file' => [
                'section' => 'design', 'advanced' => true, 'label' => __('Layout update'),
                'notice' => __('Files a developer added to the theme.'),
            ],
            'custom_design_from' => ['section' => 'design', 'card' => 'design_schedule', 'sortOrder' => 1],
            'custom_design_to' => ['section' => 'design', 'card' => 'design_schedule', 'sortOrder' => 2],
        ];

        return array_replace_recursive($defaults, $this->fields);
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $place
     * @return array<string, mixed>
     */
    private function relabel(array $field, array $place): array
    {
        foreach (['label', 'sublabel', 'notice', 'placeholder'] as $key) {
            if (isset($place[$key])) {
                $field[$key] = (string) $place[$key];
            }
        }
        foreach (['chips', 'labelHidden'] as $key) {
            if (!empty($place[$key])) {
                $field[$key] = true;
            }
        }

        return $field;
    }
}
