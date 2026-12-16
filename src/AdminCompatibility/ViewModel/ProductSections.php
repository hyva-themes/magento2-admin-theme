<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\DeclarationCheck;
use Magento\Framework\App\ObjectManager;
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
 *
 * A field entry may also be an array: `place` (the "section/card" above, optional) and `label`, the design's words for
 * a stock field ("Product name" for Magento's "Product Name"). The label is translated; the field keeps Magento's
 * label as `labelOriginal`, so a search finds it by either. Fields the map does not name keep Magento's labels.
 * `wide` (true) gives a short field the card's full width, as the design does for the product name.
 *
 *     <item name="my_attribute" xsi:type="array">
 *         <item name="place" xsi:type="string">details/attributes</item>
 *         <item name="label" xsi:type="string">Fabric care</item>
 *     </item>
 *
 * A group entry may instead be `['menuLink' => [...]]`: the group leaves the page for a link in the header's More menu
 * that opens its own admin page (`label`, `route`, `idParam` naming the route parameter that takes the product ID,
 * `resource` the ACL resource the link needs, optional `icon`). Only a group that posts nothing (a listing, no fields)
 * goes; one with fields or inputs stays a section, so nothing a save needs leaves the form.
 *
 *     <item name="my-listing" xsi:type="array">
 *         <item name="menuLink" xsi:type="array">
 *             <item name="label" xsi:type="string">Stock movements</item>
 *             <item name="route" xsi:type="string">vendor/movements/index</item>
 *             <item name="idParam" xsi:type="string">product_id</item>
 *             <item name="resource" xsi:type="string">Vendor_Module::movements</item>
 *         </item>
 *     </item>
 *
 * A card with `advanced` folds behind an "Advanced" disclosure ("Show 9 fields"): settings few people change. It
 * opens by itself while one of its fields holds a value other than the default or has an error.
 */
class ProductSections implements ArgumentInterface
{
    public const MAIN = 'main';
    public const ASIDE = 'aside';
    public const LINKS = 'links';

    /** The card a section without a declared card puts everything in. */
    private const DEFAULT_CARD = 'main';

    /** The sort order of a section a module adds without placing it: after Shopper options, before Design. */
    private const UNPLACED_ORDER = 1000;

    /**
     * Sections in page order. `typeSortOrder` moves a section for a product type (variants come right after General on
     * a configurable product, and later on a simple one that could become configurable). `join` names the main
     * section whose cards a side section joins when there is no room for the side column: after its first card, or
     * before all of them with `joinAt` `start`. `with` names a section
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
        'grouped' => ['label' => 'Products in the group', 'sortOrder' => 150,
            'description' => 'Products that are also sold'
            . ' on their own, shown together. Shoppers pick a quantity for each and add the ones they want.'],
        'downloads' => ['label' => 'Files', 'description' => 'What shoppers get after they pay.', 'sortOrder' => 1150,
            'typeSortOrder' => ['downloadable' => 160]],
        'previews' => ['label' => 'Free previews', 'description' => 'Anyone can open them, before buying.',
            'sortOrder' => 1151, 'typeSortOrder' => ['downloadable' => 161], 'with' => 'downloads'],
        'price' => ['label' => 'Price', 'sortOrder' => 200, 'cards' => [
            'selling' => ['label' => 'Selling price', 'sortOrder' => 10],
            'tier' => ['label' => 'Tier prices', 'sortOrder' => 20],
        ]],
        'stock' => ['label' => 'Stock and shipping', 'sortOrder' => 300, 'cards' => [
            'quantity' => ['label' => 'Quantity', 'sortOrder' => 5],
            'sources' => ['label' => 'Quantity per source', 'sortOrder' => 10],
            'shipping' => ['label' => 'Shipping', 'sortOrder' => 30],
            'inventory' => ['label' => 'Advanced', 'sortOrder' => 90, 'advanced' => true],
        ]],
        'images' => ['label' => 'Images and videos', 'sortOrder' => 400, 'cards' => [
            'gallery' => ['label' => 'Gallery', 'sortOrder' => 10],
        ]],
        'content' => ['label' => 'Content', 'sortOrder' => 500, 'cards' => [
            'descriptions' => ['label' => 'Descriptions', 'sortOrder' => 10],
            'advanced' => ['label' => 'Advanced', 'sortOrder' => 90, 'advanced' => true],
        ]],
        'details' => ['label' => 'Details', 'sortOrder' => 600, 'cards' => [
            'attributes' => ['label' => 'From the attribute set %1', 'sortOrder' => 10],
        ]],
        'related' => ['label' => 'Related products', 'sortOrder' => 700],
        'seo' => ['label' => 'SEO', 'sortOrder' => 800, 'cards' => [
            'search' => ['label' => 'Search engines', 'sortOrder' => 10],
            'advanced' => ['label' => 'Advanced', 'sortOrder' => 90, 'advanced' => true],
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
            'joinAt' => 'start',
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
        // Magento_Review's own tab, a listing of this product's reviews (design: "a link in ⋯ to the reviews list").
        'review' => ['menuLink' => ['label' => 'Product reviews', 'route' => 'review/product/index',
            'idParam' => 'productId', 'resource' => 'Magento_Review::reviews_all', 'icon' => 'records/message']],
    ];

    /**
     * Single fields that leave their fieldset for the design's place, and the design's sentence-case labels of stock
     * fields (as `__()` keys).
     */
    private const FIELDS = [
        'name' => ['place' => 'general/basics', 'label' => 'Product name', 'wide' => true],
        'sku' => 'general/basics',
        'sku_type' => ['place' => 'general/basics', 'label' => 'Dynamic SKU'],
        self::ATTRIBUTE_SET => 'general/basics',
        'category_ids' => 'general/basics',
        'news_from_date' => 'general/new',
        'news_to_date' => 'general/new',
        // Adobe Commerce's content staging replaces the dates with this switch.
        'is_new' => ['place' => 'general/new', 'label' => 'Show as new'],
        'price' => 'price/selling',
        'price_type' => ['place' => 'price/selling', 'label' => 'Dynamic price'],
        'tax_class_id' => ['place' => 'price/selling', 'label' => 'Tax class'],
        'special_price' => ['place' => 'price/selling', 'label' => 'Special price'],
        'special_from_date' => 'price/selling',
        'special_to_date' => 'price/selling',
        'cost' => 'price/selling',
        'msrp' => ['place' => 'price/selling', 'label' => 'Minimum advertised price'],
        'msrp_display_actual_price_type' => ['place' => 'price/selling', 'label' => 'Display actual price'],
        'price_view' => ['place' => 'price/selling', 'label' => 'Price view'],
        'weight' => 'stock/shipping',
        'weight_type' => ['place' => 'stock/shipping', 'label' => 'Dynamic weight'],
        'product_has_weight' => ['place' => 'stock/shipping', 'label' => 'Physical product'],
        'country_of_manufacture' => ['place' => 'stock/shipping', 'label' => 'Country of manufacture'],
        'status' => 'availability/status',
        'visibility' => 'availability/visibility',
        'product-details/quantity_and_stock_status.qty' => ['place' => 'stock/quantity', 'label' => 'Quantity'],
        'product-details/quantity_and_stock_status.is_in_stock' => [
            'place' => 'stock-status/status', 'label' => 'Stock status',
        ],
        'gift_message_available' => ['label' => 'Allow a gift message'],
        'short_description' => ['label' => 'Short description'],
        'is_tailwindcss_jit_enabled' => ['place' => 'content/advanced', 'label' => 'Generate Hyvä styles'],
        'url_key' => ['label' => 'URL key'],
        'meta_title' => ['label' => 'Meta title'],
        'meta_keyword' => ['place' => 'seo/advanced', 'label' => 'Meta keywords'],
        'meta_description' => ['label' => 'Meta description'],
        'page_layout' => ['label' => 'Page layout'],
        'options_container' => ['label' => 'Product page shows options'],
        'custom_layout_update_file' => ['label' => 'Custom layout update'],
        'custom_design' => ['label' => 'New theme'],
        'custom_layout' => ['label' => 'New layout'],
        'advanced_inventory_modal/stock_data.manage_stock' => ['label' => 'Manage stock'],
        'advanced_inventory_modal/stock_data.min_qty' => ['label' => 'Out-of-stock threshold'],
        'advanced_inventory_modal/stock_data.min_sale_qty' => ['label' => 'Minimum quantity in the cart'],
        'advanced_inventory_modal/stock_data.max_sale_qty' => ['label' => 'Maximum quantity in the cart'],
        'advanced_inventory_modal/stock_data.is_qty_decimal' => ['label' => 'Quantity uses decimals'],
        'advanced_inventory_modal/stock_data.is_decimal_divided' => ['label' => 'Allow multiple boxes for shipping'],
        'advanced_inventory_modal/stock_data.notify_stock_qty' => ['label' => 'Notify for quantity below'],
        'advanced_inventory_modal/stock_data.enable_qty_increments' => ['label' => 'Enable quantity increments'],
        'advanced_inventory_modal/stock_data.qty_increments' => ['label' => 'Quantity increments'],
    ];

    /** The data scope of the attribute set picker the editor adds to the product's details. */
    public const ATTRIBUTE_SET = 'hyva_admin_attribute_set';

    /** @var bool Whether the module declarations were checked (once per request). */
    private bool $checked = false;

    /**
     * Takes the sections, field placements and group placements modules add or change in di.xml.
     *
     * @param array<string,array> $sections extra or changed sections, merged over SECTIONS
     * @param array<string,string|array{place?:string,label?:string}> $fields field placements and labels,
     *     merged over FIELDS
     * @param array<string,string> $groups group placements, merged over GROUPS
     * @param DeclarationCheck|null $check reports a placement that names no section or card, or an unknown key
     */
    public function __construct(
        private readonly array $sections = [],
        private readonly array $fields = [],
        private readonly array $groups = [],
        private ?DeclarationCheck $check = null
    ) {
    }

    /**
     * Arrange translated groups into sections and cards.
     *
     * @param array<int,array> $groups the product form's groups (Form::prepare())
     * @param string $type the product type
     * @return array{main: array<int, array>, aside: array<int, array>, links: array<int, array>} sections in page
     *     order, and the groups shown as a More menu link (`menuLink`, with the group's `id`), each
     *     ['id', 'label', 'join', 'cards' => [['id', 'label', 'fields' => [], 'groups' => [], 'salable' => ?]]]; a
     *     card's `groups` are the groups whose template it shows, in form order
     */
    public function arrange(array $groups, string $type): array
    {
        $definitions = $this->definitions();
        $this->checkDeclarations($definitions);
        $fieldMap = array_merge(self::FIELDS, $this->fields);
        $groupMap = array_merge(self::GROUPS, $this->groups);
        $placed = $links = [];
        $unplacedOrder = self::UNPLACED_ORDER;
        foreach ($groups as $group) {
            $groupId = (string) ($group['id'] ?? '');
            $link = $this->menuLink($groupMap[$groupId] ?? null, $group);
            if ($link !== null) {
                $links[] = $link + ['id' => $groupId];
                continue;
            }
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
                $entry = $fieldMap[$groupId . '/' . $scope] ?? $fieldMap[$scope] ?? null;
                $place = is_array($entry) ? ($entry['place'] ?? null) : $entry;
                $target = $this->target($place, $definitions) ?? $home;
                $label = is_array($entry) ? trim((string) ($entry['label'] ?? '')) : '';
                if ($label !== '' && trim((string) ($field['label'] ?? '')) !== '') {
                    $field['labelOriginal'] = (string) $field['label'];
                    $field['label'] = (string) __($label);
                }
                if (is_array($entry) && !empty($entry['wide'])) {
                    $field['wide'] = true;
                }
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

        $result = [self::MAIN => [], self::ASIDE => [], self::LINKS => $links];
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
                    'advanced' => !empty($card['advanced']),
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
                'joinAt' => (string) ($definition['joinAt'] ?? ''),
                'placed' => !isset($definition['group']),
                'sortOrder' => (int) ($definition['typeSortOrder'][$type] ?? $definition['sortOrder'] ?? 0),
                'cards' => $cards,
            ];
        }
        foreach ([self::MAIN, self::ASIDE] as $column) {
            $sections = $result[$column];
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

    /**
     * Report a module's field or group entry that cannot work.
     *
     * That is a placement naming no section or card (the field would stay with its group without a word), an
     * unknown key, or a More menu link without its route or label.
     *
     * @param array<string,array> $definitions
     * @return void
     */
    private function checkDeclarations(array $definitions): void
    {
        if ($this->checked || (!$this->fields && !$this->groups)) {
            return;
        }
        $this->checked = true;
        $places = [];
        foreach ($definitions as $section => $definition) {
            foreach (array_keys($definition['cards']) as $card) {
                $places[] = $section . '/' . $card;
            }
            $places[] = (string) $section;
        }
        $where = static fn (string $argument, string $key): string
            => sprintf('%s\'s %s argument, entry "%s"', self::class, $argument, $key);
        foreach ($this->fields as $key => $entry) {
            if (is_array($entry)) {
                $this->checkKeys($entry, ['place', 'label', 'wide'], 'key', $where('fields', (string) $key));
            }
            $place = is_array($entry) ? ($entry['place'] ?? null) : $entry;
            $this->checkPlace($place, $places, $definitions, $where('fields', (string) $key));
        }
        foreach ($this->groups as $key => $entry) {
            if (!is_array($entry)) {
                $this->checkPlace($entry, $places, $definitions, $where('groups', (string) $key));
                continue;
            }
            $this->checkKeys($entry, ['menuLink'], 'key', $where('groups', (string) $key));
            $link = $entry['menuLink'] ?? null;
            if (is_array($link)) {
                $known = ['label', 'route', 'idParam', 'resource', 'icon'];
                $this->checkKeys($link, $known, 'menuLink key', $where('groups', (string) $key));
            }
            $route = is_array($link) ? trim((string) ($link['route'] ?? '')) : '';
            if ($route === '' || trim((string) ($link['label'] ?? '')) === '') {
                $this->check()->report($where('groups', (string) $key) . ': a menuLink needs a label and a route.');
            }
        }
    }

    /**
     * Report a "section/card" placement that names nothing that exists.
     *
     * @param mixed $place
     * @param string[] $places
     * @param array<string,array> $definitions
     * @param string $where
     * @return void
     */
    private function checkPlace(mixed $place, array $places, array $definitions, string $where): void
    {
        if ($place === null || $place === '' || $this->target($place, $definitions) !== null) {
            return;
        }
        $this->check()->report(sprintf(
            '%s places it in "%s", which is no section or "section/card".%s',
            $where,
            is_scalar($place) ? (string) $place : get_debug_type($place),
            $this->check()->suggestion(is_scalar($place) ? (string) $place : '', $places)
        ));
    }

    /**
     * Report the keys of an entry that are not known ones.
     *
     * @param array $entry
     * @param string[] $known
     * @param string $what
     * @param string $where
     * @return void
     */
    private function checkKeys(array $entry, array $known, string $what, string $where): void
    {
        if (array_diff(array_keys($entry), $known)) {
            $this->check()->names(array_keys($entry), $known, $what, $where);
        }
    }

    /**
     * The declaration check, created on first use.
     *
     * @return DeclarationCheck
     */
    private function check(): DeclarationCheck
    {
        return $this->check ??= ObjectManager::getInstance()->get(DeclarationCheck::class);
    }

    /**
     * The More menu link a group entry asks for, when the group posts nothing; null otherwise.
     *
     * @param mixed $entry the group's entry in the map
     * @param array $group the translated group
     * @return array{label: string, route: string, idParam: string, resource: string, icon: string}|null
     */
    private function menuLink(mixed $entry, array $group): ?array
    {
        $link = is_array($entry) ? ($entry['menuLink'] ?? null) : null;
        if (!is_array($link) || trim((string) ($link['route'] ?? '')) === ''
            || trim((string) ($link['label'] ?? '')) === ''
            || !empty($group['fields']) || (int) ($group['inputCount'] ?? 0) > 0 || !empty($group['data']['preserved'])
        ) {
            return null;
        }

        return [
            'label' => (string) $link['label'],
            'route' => (string) $link['route'],
            'idParam' => (string) ($link['idParam'] ?? 'id'),
            'resource' => (string) ($link['resource'] ?? ''),
            'icon' => (string) ($link['icon'] ?? 'records/square-arrow-out-up-right'),
        ];
    }

    /**
     * Whether the section named by the definition's `with` shows a group's template, which then fills it.
     *
     * @param array $definition
     * @param array<string,array> $placed Cards placed so far, by section.
     * @return bool
     */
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
     * @param mixed $placement
     * @param array<string,array> $definitions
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
