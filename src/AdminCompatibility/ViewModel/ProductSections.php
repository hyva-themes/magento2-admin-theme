<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Where the product page shows each translated group and field: a placement map from Magento's fieldsets and fields
 * to the page's sections and their cards (General › Basics, Price › Selling price, the Availability column…).
 *
 * Only placement: the groups and fields themselves (names, values, templates) are passed through untouched. Anything
 * the map does not name keeps its place: a field of a placed group goes to that group's card, and a group the map
 * does not know (a module's fieldset, a custom attribute group) becomes a section of its own, with its own title,
 * before Design. A module places its own field or group through di.xml:
 *
 *     <type name="Hyva\AdminCompatibility\ViewModel\ProductSections">
 *         <arguments>
 *             <argument name="fields" xsi:type="array">
 *                 <item name="my_attribute" xsi:type="string">details/attributes</item>
 *             </argument>
 *             <argument name="groups" xsi:type="array">
 *                 <item name="my-fieldset" xsi:type="string">shopper/options</item>
 *             </argument>
 *         </arguments>
 *     </type>
 *
 * Field keys are the field's data scope (`news_from_date`, `quantity_and_stock_status.qty`), optionally prefixed with
 * its group (`product-details/weight`) to place one copy only. An empty value keeps the field with its group. New
 * sections and cards are declared the same way through `sections` (see SECTIONS for the shape).
 */
class ProductSections implements ArgumentInterface
{
    public const MAIN = 'main';
    public const ASIDE = 'aside';

    /** The card a section without a declared card puts everything in. */
    private const DEFAULT_CARD = 'main';

    /** The sort order of a section a module adds without placing it: after Shopper options, before Design. */
    private const UNPLACED_ORDER = 1000;

    /**
     * Sections in page order. `typeSortOrder` moves a section for a product type (variants come right after General on
     * a configurable product, and later on a simple one that could become configurable). `join` names the main
     * section whose cards a side section joins when there is no room for the side column. `with` names a section
     * whose template fills this one: the section is printed without cards whenever that section shows a group's
     * template (downloadable files fill Free previews), and left out otherwise.
     */
    private const SECTIONS = [
        'general' => ['label' => 'General', 'sortOrder' => 100, 'cards' => [
            'basics' => ['label' => 'Basics', 'sortOrder' => 10],
            'new' => ['label' => 'New product', 'sortOrder' => 20],
        ]],
        'variants' => ['label' => 'Variants', 'sortOrder' => 1100, 'typeSortOrder' => ['configurable' => 150]],
        'bundle' => ['label' => 'Bundle items', 'sortOrder' => 150],
        'grouped' => ['label' => 'Products in the group', 'sortOrder' => 150],
        'downloads' => ['label' => 'Files', 'description' => 'What shoppers get after they pay.', 'sortOrder' => 1150,
            'typeSortOrder' => ['downloadable' => 160]],
        'previews' => ['label' => 'Free previews', 'description' => 'Anyone can open them, before buying.',
            'sortOrder' => 1151, 'typeSortOrder' => ['downloadable' => 161], 'with' => 'downloads'],
        'price' => ['label' => 'Price', 'sortOrder' => 200, 'cards' => [
            'selling' => ['label' => 'Selling price', 'sortOrder' => 10],
            'tier' => ['label' => 'Tier prices', 'sortOrder' => 20],
        ]],
        'stock' => ['label' => 'Stock and shipping', 'sortOrder' => 300, 'cards' => [
            'sources' => ['label' => 'Quantity per source', 'sortOrder' => 10],
            'inventory' => ['label' => 'Advanced inventory', 'sortOrder' => 20],
            'shipping' => ['label' => 'Shipping', 'sortOrder' => 30],
        ]],
        'images' => ['label' => 'Images and videos', 'sortOrder' => 400, 'cards' => [
            'gallery' => ['label' => 'Gallery', 'sortOrder' => 10],
        ]],
        'content' => ['label' => 'Content', 'sortOrder' => 500, 'cards' => [
            'descriptions' => ['label' => 'Descriptions', 'sortOrder' => 10],
        ]],
        'details' => ['label' => 'Details', 'sortOrder' => 600, 'cards' => [
            'attributes' => ['label' => 'From the attribute set %1', 'sortOrder' => 10],
        ]],
        'related' => ['label' => 'Related products', 'sortOrder' => 700],
        'seo' => ['label' => 'SEO', 'sortOrder' => 800, 'cards' => [
            'search' => ['label' => 'Search engines', 'sortOrder' => 10],
        ]],
        'shopper' => ['label' => 'Shopper options', 'sortOrder' => 900, 'cards' => [
            'options' => ['label' => 'Customisable options', 'sortOrder' => 10],
            'gift' => ['label' => 'Gift options', 'sortOrder' => 20],
        ]],
        'design' => ['label' => 'Design', 'sortOrder' => 2000, 'cards' => [
            'design' => ['label' => 'Design', 'sortOrder' => 10],
            'schedule' => ['label' => 'Scheduled design update', 'sortOrder' => 20],
        ]],
        'availability' => ['label' => 'Availability', 'sortOrder' => 100, 'column' => self::ASIDE, 'join' => 'general',
            'cards' => [
                'status' => ['label' => 'Status', 'sortOrder' => 10],
                'websites' => ['label' => 'Websites', 'sortOrder' => 20],
                'visibility' => ['label' => 'Visibility', 'sortOrder' => 30],
            ]],
        'stock-status' => ['label' => 'Stock', 'sortOrder' => 200, 'column' => self::ASIDE, 'join' => 'stock',
            'cards' => [
                'status' => ['label' => 'Stock status', 'sortOrder' => 10],
            ]],
    ];

    /** Magento's fieldsets (translated groups): the card that takes the group's template and its unplaced fields. */
    private const GROUPS = [
        'product-details' => 'details/attributes',
        'advanced_pricing_modal' => 'price/tier',
        'advanced_inventory_modal' => 'stock/inventory',
        'sources' => 'stock/sources',
        'websites' => 'availability/websites',
        'content' => 'content/descriptions',
        'gallery' => 'images/gallery',
        'search-engine-optimization' => 'seo/search',
        'related' => 'related',
        'custom_options' => 'shopper/options',
        'gift-options' => 'shopper/gift',
        'design' => 'design/design',
        'schedule-design-update' => 'design/schedule',
        'configurable' => 'variants',
        'bundle-items' => 'bundle',
        'grouped' => 'grouped',
        'downloadable' => 'downloads',
    ];

    /** Single fields that leave their fieldset for the design's place. */
    private const FIELDS = [
        'name' => 'general/basics',
        'sku' => 'general/basics',
        'sku_type' => 'general/basics',
        self::ATTRIBUTE_SET => 'general/basics',
        'category_ids' => 'general/basics',
        'news_from_date' => 'general/new',
        'news_to_date' => 'general/new',
        'price' => 'price/selling',
        'price_type' => 'price/selling',
        'tax_class_id' => 'price/selling',
        'special_price' => 'price/selling',
        'special_from_date' => 'price/selling',
        'special_to_date' => 'price/selling',
        'cost' => 'price/selling',
        'msrp' => 'price/selling',
        'msrp_display_actual_price_type' => 'price/selling',
        'price_view' => 'price/selling',
        'weight' => 'stock/shipping',
        'weight_type' => 'stock/shipping',
        'product_has_weight' => 'stock/shipping',
        'country_of_manufacture' => 'stock/shipping',
        'status' => 'availability/status',
        'visibility' => 'availability/visibility',
        'product-details/quantity_and_stock_status.qty' => 'stock-status/status',
        'product-details/quantity_and_stock_status.is_in_stock' => 'stock-status/status',
    ];

    /** The data scope of the attribute set picker the editor adds to the product's details. */
    public const ATTRIBUTE_SET = 'hyva_admin_attribute_set';

    /**
     * @param array<string, array> $sections extra or changed sections, merged over SECTIONS
     * @param array<string, string> $fields field placements, merged over FIELDS
     * @param array<string, string> $groups group placements, merged over GROUPS
     */
    public function __construct(
        private readonly array $sections = [],
        private readonly array $fields = [],
        private readonly array $groups = []
    ) {
    }

    /**
     * Arrange translated groups into sections and cards.
     *
     * @param array<int, array> $groups the product form's groups (Form::prepare())
     * @param string $type the product type
     * @return array{main: array<int, array>, aside: array<int, array>} sections in page order, each
     *     ['id', 'label', 'join', 'cards' => [['id', 'label', 'fields' => [], 'groups' => [], 'salable' => ?]]]; a
     *     card's `groups` are the groups whose template it shows, in form order
     */
    public function arrange(array $groups, string $type): array
    {
        $definitions = $this->definitions();
        $fieldMap = array_merge(self::FIELDS, $this->fields);
        $groupMap = array_merge(self::GROUPS, $this->groups);
        $placed = [];
        $unplacedOrder = self::UNPLACED_ORDER;
        foreach ($groups as $group) {
            $groupId = (string) ($group['id'] ?? '');
            $home = $this->target($groupMap[$groupId] ?? null, $definitions);
            if ($home === null) {
                // A section of its own, with the group's title, in form order among the other unplaced ones.
                $home = ['group:' . $groupId, self::DEFAULT_CARD];
                $definitions[$home[0]] = [
                    'label' => (string) ($group['label'] ?? ''),
                    'sortOrder' => $unplacedOrder++,
                    'cards' => [self::DEFAULT_CARD => ['label' => '', 'sortOrder' => 0]],
                    'column' => self::MAIN,
                    'group' => $groupId,
                ];
            }
            foreach ($group['fields'] ?? [] as $field) {
                $scope = (string) ($field['scope'] ?? '');
                $target = $this->target($fieldMap[$groupId . '/' . $scope] ?? $fieldMap[$scope] ?? null, $definitions)
                    ?? $home;
                $placed[$target[0]][$target[1]]['fields'][] = $field;
            }
            if (isset($group['template'])) {
                $placed[$home[0]][$home[1]]['groups'][] = $group;
            }
            if (isset($group['salableQuantities'])) {
                // The salable quantities read out in the stock card, as the design's stock summary.
                $stock = $this->target('stock-status/status', $definitions) ?? $home;
                $placed[$stock[0]][$stock[1]]['salable'] = $group['salableQuantities'];
            }
        }

        $result = [self::MAIN => [], self::ASIDE => []];
        foreach ($definitions as $sectionId => $definition) {
            if (empty($placed[$sectionId]) && $this->filledBy($definition, $placed)) {
                $placed[$sectionId] = [];
                $definition['cards'] = [];
            } elseif (empty($placed[$sectionId])) {
                continue;
            }
            $cards = [];
            foreach ($definition['cards'] as $cardId => $card) {
                $content = $placed[$sectionId][$cardId] ?? [];
                if (empty($content['fields']) && empty($content['groups']) && empty($content['salable'])) {
                    continue;
                }
                $cards[] = [
                    'id' => (string) $cardId,
                    'label' => (string) ($card['label'] ?? ''),
                    'description' => (string) ($card['description'] ?? ''),
                    'sortOrder' => (int) ($card['sortOrder'] ?? 0),
                    'fields' => $content['fields'] ?? [],
                    'groups' => $content['groups'] ?? [],
                    'salable' => $content['salable'] ?? null,
                ];
            }
            if (!$cards && $definition['cards'] !== []) {
                continue;
            }
            $column = ($definition['column'] ?? self::MAIN) === self::ASIDE ? self::ASIDE : self::MAIN;
            $result[$column][] = [
                'id' => isset($definition['group']) ? (string) $definition['group'] : (string) $sectionId,
                'label' => (string) ($definition['label'] ?? ''),
                'description' => (string) ($definition['description'] ?? ''),
                'join' => (string) ($definition['join'] ?? ''),
                'placed' => !isset($definition['group']),
                'sortOrder' => (int) ($definition['typeSortOrder'][$type] ?? $definition['sortOrder'] ?? 0),
                'cards' => $cards,
            ];
        }
        foreach ($result as $column => $sections) {
            usort($sections, static fn (array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);
            $result[$column] = $sections;
        }

        return $result;
    }

    /**
     * Sections and their cards, sorted, with the module additions merged in.
     *
     * @return array<string, array>
     */
    private function definitions(): array
    {
        $definitions = array_replace_recursive(self::SECTIONS, $this->sections);
        foreach ($definitions as $id => $definition) {
            $cards = (array) ($definition['cards'] ?? []) ?: [self::DEFAULT_CARD => ['label' => '', 'sortOrder' => 0]];
            uasort($cards, static fn ($a, $b): int => (int) ($a['sortOrder'] ?? 0) <=> (int) ($b['sortOrder'] ?? 0));
            $definitions[$id]['cards'] = $cards;
        }
        uasort($definitions, static fn ($a, $b): int => (int) ($a['sortOrder'] ?? 0) <=> (int) ($b['sortOrder'] ?? 0));

        return $definitions;
    }

    /** Whether the section named by the definition's `with` shows a group's template, which then fills it. */
    private function filledBy(array $definition, array $placed): bool
    {
        $with = (string) ($definition['with'] ?? '');
        foreach ($with === '' ? [] : $placed[$with] ?? [] as $card) {
            if (!empty($card['groups'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * A "section/card" placement as [section, card], or null when it names nothing that exists.
     *
     * @return array{0: string, 1: string}|null
     */
    private function target(mixed $placement, array $definitions): ?array
    {
        if (!is_string($placement) || $placement === '') {
            return null;
        }
        [$section, $card] = array_pad(explode('/', $placement, 2), 2, null);
        if (!isset($definitions[$section])) {
            return null;
        }
        $card ??= (string) array_key_first($definitions[$section]['cards']);

        return isset($definitions[$section]['cards'][$card]) ? [$section, $card] : null;
    }
}
