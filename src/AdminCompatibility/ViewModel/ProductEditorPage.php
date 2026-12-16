<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Block\Adminhtml\Product\Editor;
use Hyva\AdminCompatibility\Model\Staging\RecordSchedule;
use Magento\Backend\Block\Store\Switcher;
use Magento\Catalog\Controller\Adminhtml\Product\Attribute as AttributeAction;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * What the product page shows (product/editor.phtml): the header's facts and status line, the sections and cards
 * ProductSections arranged with the design's words and order, the dormant sections More offers, the stock card's
 * link and the folded card summaries. The template only prints it.
 */
class ProductEditorPage implements ArgumentInterface
{
    /**
     * Product page view model, using the header formatter and the staging schedule.
     *
     * @param ProductHeader $header
     * @param RecordSchedule $schedules
     */
    public function __construct(
        private readonly ProductHeader $header,
        private readonly RecordSchedule $schedules
    ) {
    }

    /**
     * Prepare the page for one product form.
     *
     * @param Editor $block the product editor block
     * @param array $form the product form (Editor::getFormData())
     * @param ProductSections $placement the placement map
     * @return array<string, mixed> the template's variables, by name
     */
    public function prepare(Editor $block, array $form, ProductSections $placement): array
    {
        $switcher = $block->getChildBlock('store_switcher');
        $stores = $form['id'] && $switcher instanceof Switcher ? $block->getStoreOptions($switcher, $form) : [];
        $attributeSets = $form['attributeSets'] ?? [];
        $native = $form['native'];
        $storeId = (int) ($form['store'] ?? 0);
        $attributeAssignment = $native && $block->getAuthorization()->isAllowed(AttributeAction::ADMIN_RESOURCE)
            ? ($form['attributeAssignment'] ?? null) : null;
        $productName = ($form['name'] ?? '') ?: __('Product #%1', $form['id']);
        $productsUrl = $block->getUrl('catalog/product/index');
        $formGroups = $form['groups'] ?? [];
        // On a store view Magento leaves the first fieldset without a label; it is still the product's details.
        foreach ($formGroups as $index => $group) {
            if (trim((string) ($group['label'] ?? '')) === '') {
                $formGroups[$index]['label'] = $index === 0 ? __('Product details') : __('More details');
            }
        }
        $fieldsByName = [];
        foreach ($formGroups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                if (is_string($field['name'] ?? null)) {
                    $fieldsByName[$field['name']] ??= $field;
                }
            }
        }
        $value = static fn (string $name): string => is_scalar($fieldsByName[$name]['value'] ?? null)
            ? trim((string) $fieldsByName[$name]['value']) : '';
        $setLabel = '';
        foreach ($attributeSets as $set) {
            if ((int) $set['value'] === (int) $form['set']) {
                $setLabel = (string) $set['label'];
            }
        }
        // The attribute set is chosen among the basics, after the SKU: a select without a name
        // (product[attribute_set_id] is posted by its hidden input) that previews the new set's fields in place, or
        // opens a new product in it.
        if ($native && $attributeSets) {
            foreach ($formGroups as $index => $group) {
                $position = array_search('sku', array_column($group['fields'] ?? [], 'scope'), true);
                if ($position !== false) {
                    array_splice($formGroups[$index]['fields'], $position + 1, 0, [[
                        'scope' => ProductSections::ATTRIBUTE_SET, 'name' => null, 'attributeSet' => true,
                    ]]);
                    break;
                }
            }
        }
        $typeLabels = ['simple' => __('Simple'), 'configurable' => __('Configurable'), 'virtual' => __('Virtual'),
            'bundle' => __('Bundle'), 'grouped' => __('Grouped'), 'downloadable' => __('Downloadable'),
            'giftcard' => __('Gift card')];
        $type = (string) ($form['type'] ?? '');

        // Header facts: SKU, price and stock, and a status line for an active special price.
        $facts = [];
        $priceText = $this->header->formatPrice($value('product[price]'), $storeId);
        if ($priceText !== '' && !in_array($type, ['configurable', 'grouped', 'bundle'], true)) {
            $facts[] = $priceText;
        }
        $qty = $value('product[quantity_and_stock_status][qty]');
        $inStock = $value('product[quantity_and_stock_status][is_in_stock]');
        $groupData = static function (string $id) use ($formGroups): array {
            foreach ($formGroups as $group) {
                if (($group['id'] ?? '') === $id && isset($group['template'])) {
                    return (array) ($group['data'] ?? []);
                }
            }
            return [];
        };
        // A configurable product has no price or stock of its own: "6 variants · $549 – $629 · 34 in stock", from its
        // enabled variants. A grouped product: "3 products · From $55", the cheapest product shoppers can buy.
        $variantRows = $type === 'configurable'
            ? array_filter((array) ($groupData('configurable')['rows'] ?? []), 'is_array') : [];
        if ($variantRows) {
            $facts[] = (string) __(count($variantRows) === 1 ? '1 variant' : '%1 variants', count($variantRows));
            $prices = $stock = [];
            foreach ($variantRows as $row) {
                if ((string) ($row['status'] ?? '1') !== '1') {
                    continue;
                }
                if (is_numeric($row['price'] ?? null)) {
                    $prices[] = (float) $row['price'];
                }
                if (is_numeric($row['qty'] ?? null)) {
                    $stock[] = (float) $row['qty'];
                }
            }
            if ($prices) {
                $low = $this->header->formatPrice((string) min($prices), $storeId);
                $high = $this->header->formatPrice((string) max($prices), $storeId);
                $facts[] = $low === $high ? $low : $low . ' – ' . $high;
            }
            if ($stock) {
                $facts[] = (string) __('%1 in stock', 0 + array_sum($stock));
            }
        }
        $groups = [];
        if ($type === 'grouped') {
            foreach ((array) ($groupData('grouped')['collections'] ?? []) as $collection) {
                $groups[] = array_filter((array) ($collection['rows'] ?? []), 'is_array');
            }
        }
        $groupedRows = array_merge(...$groups);
        if ($groupedRows) {
            $facts[] = (string) __(count($groupedRows) === 1 ? '1 product' : '%1 products', count($groupedRows));
            $cheapest = null;
            foreach ($groupedRows as $row) {
                $rowPrice = $row['priceValue'] ?? null;
                if (($row['enabled'] ?? true) !== false && ($row['inStock'] ?? true) !== false
                    && is_numeric($rowPrice)
                ) {
                    $cheapest = $cheapest === null ? (float) $rowPrice : min($cheapest, (float) $rowPrice);
                }
            }
            if ($cheapest !== null) {
                $facts[] = (string) __('From %1', $this->header->formatPrice((string) $cheapest, $storeId));
            }
        }
        // A configurable or grouped product has no quantity of its own; its variants' stock is said above, a group's
        // not.
        if (in_array($type, ['configurable', 'grouped'], true)) {
            $qty = '';
            $inStock = $variantRows || $groupedRows ? '' : $inStock;
        }
        if ($inStock === '0') {
            $facts[] = (string) __('Out of stock');
        } elseif ($qty !== '' && is_numeric($qty)) {
            $facts[] = (string) __('%1 in stock', 0 + (float) $qty);
        } elseif ($inStock === '1') {
            $facts[] = (string) __('In stock');
        }
        // The header's status line (Page header `ph-status`): one dated state, with "+n more" when there are several.
        $statuses = [];
        $special = $value('product[special_price]');
        $specialTo = $value('product[special_to_date]');
        $specialFrom = $value('product[special_from_date]');
        $today = date('Y-m-d');
        if ($special !== '' && is_numeric($special) && ($specialTo === '' || substr($specialTo, 0, 10) >= $today)) {
            $details = [$this->header->formatPrice($special, $storeId)];
            if ($specialFrom !== '' && substr($specialFrom, 0, 10) > $today) {
                $details[] = __('from %1', $this->header->formatShortDate($specialFrom));
            }
            if ($specialTo !== '') {
                $details[] = __('until %1', $this->header->formatShortDate($specialTo));
            }
            $statuses[] = ['icon' => 'records/badge-percent', 'label' => __('Special price'),
                'text' => implode(' ', $details),
                'target' => 'product[special_price]'];
        }
        $designFrom = $value('product[custom_design_from]');
        $designTo = $value('product[custom_design_to]');
        if (($designFrom !== '' || $designTo !== '') && ($designTo === '' || substr($designTo, 0, 10) >= $today)) {
            $details = [];
            if ($designFrom !== '') {
                $details[] = __('from %1', $this->header->formatShortDate($designFrom));
            }
            if ($designTo !== '') {
                $details[] = __('until %1', $this->header->formatShortDate($designTo));
            }
            $statuses[] = ['icon' => 'media/calendar', 'label' => __('Design update'), 'text' => implode(' ', $details),
                'target' => 'product[custom_design_from]'];
        }
        // Adobe Commerce content staging: the product's upcoming updates, in the status line and the Schedule section.
        $schedule = $native && !empty($form['id']) ? $this->schedules->forLayout($block->getLayout()) : null;
        foreach ($schedule['updates'] ?? [] as $update) {
            $statuses[] = ['icon' => 'media/calendar', 'label' => __('Scheduled update'),
                'text' => $update['name'] . ' · ' . $this->schedules->shortDates($update),
                'href' => '#product-section-schedule'];
        }
        $status = $statuses[0] ?? null;
        if ($status) {
            $status['more'] = array_map(
                static fn (array $more): string => $more['label'] . ' · ' . $more['text'],
                array_slice($statuses, 1)
            );
        }

        // On or off (record inputs I-06) is a choice row across the card: the label on the left, the switch at the
        // card's edge. That is a checkbox, or a select of just Yes and No (picker.js shows it as a switch).
        $isSwitch = static function (array $field): bool {
            if (($field['type'] ?? '') === 'checkbox') {
                return true;
            }
            if (($field['type'] ?? '') !== 'select' || !is_array($field['options'] ?? null)
                || count($field['options']) !== 2
            ) {
                return false;
            }
            $values = array_map(
                static fn ($option): string => is_array($option) ? (string) ($option['value'] ?? '') : '',
                $field['options']
            );
            sort($values);
            return $values === ['0', '1'];
        };
        // The design's words for what Magento shows as a stock option or a hint.
        $stockLabels = ['In Stock' => __('In stock'), 'Out of Stock' => __('Out of stock')];
        // Field presentation in the design's cards: short labels where the card's title already says what it is.
        foreach ($formGroups as $index => $group) {
            foreach ($group['fields'] ?? [] as $fieldIndex => $field) {
                $scope = (string) ($field['scope'] ?? '');
                if ($isSwitch($field) && empty($field['inherit'])) {
                    $field['wide'] = true;
                }
                if ($scope === 'status') {
                    $field['label'] = __('Enabled');
                    $field['sublabel'] = __('Shoppers can find and buy it');
                } elseif ($scope === 'visibility') {
                    $field['labelHidden'] = true;
                    $field['wide'] = true;
                } elseif ($scope === 'product_has_weight' && in_array($type, ['simple', 'virtual'], true)
                    && ($field['type'] ?? '') === 'select'
                ) {
                    // Magento's weight select is what makes a product simple or virtual: asked as a shipping question
                    // (design D-023). The select stays and posts what it did; the cards drive it.
                    $field['label'] = __('Is something shipped?');
                    $field['labelHidden'] = true;
                    $field['wide'] = true;
                    $field['choiceCards'] = [
                        '1' => ['label' => __('Shipped'),
                            'description' => __('It has a weight; shoppers pick a delivery method'),
                            'icon' => 'catalog/package'],
                        '0' => ['label' => __('Nothing to ship'),
                            'description' => __('A service or something online: no weight, no shipping costs'),
                            'icon' => 'catalog/calendar-check'],
                    ];
                    $field['notice'] = $type === 'virtual'
                        ? __('Saved as a virtual product, as in Magento. Shipped makes it a simple product with a weight.')
                        : __('Nothing to ship makes it a virtual product, as in Magento.');
                } elseif ($scope === 'tax_class_id') {
                    // One of many (I-08): a store adds tax classes, so it is a dropdown however few there are today.
                    $field['dropdown'] = true;
                } elseif ($scope === 'quantity_and_stock_status.is_in_stock' && is_array($field['options'] ?? null)) {
                    foreach ($field['options'] as $optionIndex => $option) {
                        if (is_array($option) && isset($stockLabels[(string) ($option['label'] ?? '')])) {
                            $field['options'][$optionIndex]['label'] = (string) $stockLabels[(string) $option['label']];
                        }
                    }
                } elseif ($scope === 'special_price') {
                    // Worked out as the price changes (design: "9% off"), product-form.js.
                    $field['computed'] = 'discount';
                } elseif ($scope === 'cost') {
                    // Design: "Only your team sees it · margin 52%", the margin worked out from the price.
                    if (trim((string) ($field['notice'] ?? '')) === '') {
                        $field['notice'] = __('Only your team sees it');
                    }
                    $field['computed'] = 'margin';
                } elseif ($scope === 'meta_description' && empty($field['recommendedHint'])) {
                    $field['recommendedHint'] = __('About 160 characters show');
                } elseif ($scope === 'short_description' && trim((string) ($field['notice'] ?? '')) === '') {
                    $field['notice'] = __('A summary of the product. Where it shows depends on the theme.');
                } elseif ($group['id'] === 'websites' && ($field['type'] ?? '') === 'checkbox'
                    && preg_match('/\Awebsite_ids\.(\d+)\z/', $scope, $match)) {
                    $views = $this->header->getStoreViewNames((int) $match[1]);
                    $field['sublabel'] = $views ? __(
                        count($views) === 1 ? 'Sold in 1 store view: %2' : 'Sold in %1 store views: %2',
                        count($views),
                        implode(', ', $views)
                    ) : __('Product in website');
                }
                $formGroups[$index]['fields'][$fieldIndex] = $field;
            }
        }

        $arranged = $native ? $placement->arrange($formGroups, $type)
            : [ProductSections::MAIN => [], ProductSections::ASIDE => [], ProductSections::LINKS => []];
        $mainSections = $arranged[ProductSections::MAIN];
        // Groups the placement map shows as a link in More (Product reviews): to their own page for this product, for
        // those allowed to open it.
        $menuLinks = [];
        foreach ((array) ($arranged[ProductSections::LINKS] ?? []) as $link) {
            if (empty($form['id'])
                || ($link['resource'] !== '' && !$block->getAuthorization()->isAllowed($link['resource']))
            ) {
                continue;
            }
            $menuLinks[] = [
                'label' => __($link['label']),
                'url' => $block->getUrl($link['route'], [$link['idParam'] => (int) $form['id']]),
                'icon' => $link['icon'],
            ];
        }
        $asideSections = $arranged[ProductSections::ASIDE];
        // The Details card says which attribute set its fields come from.
        foreach ($mainSections as $sectionIndex => $section) {
            foreach ($section['cards'] as $cardIndex => $card) {
                if ($section['id'] === 'details' && $card['id'] === 'attributes') {
                    $mainSections[$sectionIndex]['cards'][$cardIndex]['label'] = $setLabel !== ''
                        ? __('From the attribute set %1', $setLabel) : __('Attributes');
                    $mainSections[$sectionIndex]['cards'][$cardIndex]['addAttribute'] = (bool) $attributeAssignment;
                } else {
                    $mainSections[$sectionIndex]['cards'][$cardIndex]['label'] = $card['label'] !== ''
                        ? __($card['label']) : '';
                }
                // The description comes first: it is what shoppers read; the short description is the summary under it.
                // Shipping asks whether anything is shipped before it asks for the weight.
                $leading = ['content/descriptions' => 'description', 'stock/shipping' => 'product_has_weight'];
                $first = $leading[$section['id'] . '/' . $card['id']] ?? null;
                if ($first !== null) {
                    $order = static fn (array $field): int => ($field['scope'] ?? '') === $first ? 0 : 1;
                    $fields = $card['fields'];
                    uksort($fields, static fn ($a, $b): int => [$order($fields[$a]), $a] <=> [$order($fields[$b]), $b]);
                    $mainSections[$sectionIndex]['cards'][$cardIndex]['fields'] = array_values($fields);
                }
                // A card that holds one field named like the card (Quantity) says it once, in its title.
                $shown = array_filter(
                    $card['fields'],
                    static fn (array $field): bool => ($field['type'] ?? '') !== 'hidden'
                );
                $only = count($shown) === 1 ? array_key_first($shown) : null;
                if ($only !== null && empty($card['groups']) && (string) $card['label'] !== ''
                    && mb_strtolower(trim((string) ($shown[$only]['label'] ?? '')))
                        === mb_strtolower(trim((string) $mainSections[$sectionIndex]['cards'][$cardIndex]['label']))
                ) {
                    $mainSections[$sectionIndex]['cards'][$cardIndex]['fields'][$only]['labelHidden'] = true;
                }
            }
            $mainSections[$sectionIndex]['label'] = $section['placed'] ? __($section['label']) : $section['label'];
        }
        // Magento sends the variants and the files of every type that may still gain them (a simple product becoming
        // configurable or downloadable). The design shows only the sections that apply to the type, so while such a
        // section holds nothing it stays in the form (still posted) but out of sight and out of the index; More offers
        // it ("Add variants"), which brings it in. Free previews follow Files' own switch
        // (product-collection-downloadable.js).
        $dormantOffers = [
            'variants' => ['type' => 'configurable', 'label' => __('Add variants'), 'icon' => 'catalog/boxes'],
            'downloads' => [
                'type' => 'downloadable', 'label' => __('Add downloadable files'), 'icon' => 'files/file-plus'
            ],
        ];
        $sectionData = static function (array $section): array {
            $data = [];
            foreach ($section['cards'] as $card) {
                foreach ($card['groups'] as $group) {
                    $data += (array) ($group['data'] ?? []);
                }
            }
            return $data;
        };
        $dormant = [];
        foreach ($mainSections as $sectionIndex => $section) {
            $offer = $dormantOffers[$section['id']] ?? null;
            if ($offer === null || $type === $offer['type']) {
                continue;
            }
            $data = $sectionData($section);
            $inUse = $section['id'] === 'variants'
                ? array_filter(
                    array_intersect_key($data, array_flip(['rows', 'draftRows', 'addedRows', 'wizardDraft']))
                )
                : (string) ($data['downloadable']['control']['value'] ?? '0') === '1';
            if (!$inUse) {
                $mainSections[$sectionIndex]['dormant'] = true;
                $dormant[$section['id']] = $offer + ['section' => $section['id']];
            }
        }
        // Free previews print as product-collection-downloadable.js shows them: out of sight while Files' switch is
        // off (or the product has weight, which turns it off), so the section list does not close up at load.
        foreach ($mainSections as $section) {
            $files = $section['id'] === 'downloads' ? ($sectionData($section)['downloadable'] ?? null) : null;
            if (is_array($files) && isset($files['control'])
                && ((string) ($files['control']['value'] ?? '0') !== '1' || !empty($files['hasWeight']))
            ) {
                foreach ($mainSections as $previewIndex => $preview) {
                    if ($preview['id'] === 'previews') {
                        $mainSections[$previewIndex]['switchedOff'] = true;
                    }
                }
            }
        }
        // The stock card (design: Stock status) reads out the quantity in big numbers with what is salable and from how
        // many sources; the quantity itself is edited in Stock and shipping, so the card links there instead of posting
        // it twice.
        $mainIds = array_column($mainSections, 'id');
        $cardIds = [];
        foreach ($mainSections as $section) {
            foreach ($section['cards'] as $card) {
                $cardIds[$section['id'] . '/' . $card['id']] = true;
            }
        }
        $stockEdit = match (true) {
            $type === 'configurable' && in_array('variants', $mainIds, true)
                => ['#product-section-variants', __('Edit in Variants'), 'catalog/boxes'],
            $type === 'bundle' && in_array('bundle', $mainIds, true)
                => ['#product-section-bundle', __('Edit in Bundle items'), 'catalog/package-open'],
            $type === 'grouped' && in_array('grouped', $mainIds, true)
                => ['#product-section-grouped', __('Edit in Products in the group'), 'catalog/package-open'],
            isset($cardIds['stock/sources'])
                => ['#product-card-stock-sources', __('Edit per source'), 'catalog/warehouse'],
            isset($cardIds['stock/quantity'])
                => ['#product-card-stock-quantity', __('Edit the quantity'), 'catalog/warehouse'],
            default => null,
        };
        $stockNote = match ($type) {
            'bundle' => __('A bundle has no stock of its own: shoppers can buy it while each required option has an item in stock.'),
            'grouped' => __('A group has no stock of its own: shoppers can buy the products in it that are in stock.'),
            default => '',
        };
        foreach ($asideSections as $sectionIndex => $section) {
            foreach ($section['cards'] as $cardIndex => $card) {
                $asideSections[$sectionIndex]['cards'][$cardIndex]['label'] = $card['label'] !== ''
                    ? __($card['label']) : '';
                if ($section['id'] !== 'stock-status' || $card['id'] !== 'status') {
                    continue;
                }
                $qtyField = $fieldsByName['product[quantity_and_stock_status][qty]'] ?? null;
                $asideSections[$sectionIndex]['cards'][$cardIndex]['stock'] = [
                    'rows' => (array) ($card['salable'] ?? []),
                    'quantity' => in_array($type, ['configurable', 'bundle', 'grouped'], true) ? '' : $qty,
                    'quantityFor' => (string) ($qtyField['id'] ?? ''),
                ];
                $asideSections[$sectionIndex]['cards'][$cardIndex]['link'] = $stockEdit;
                // The card's title already names the stock status, so the chips need no label of their own.
                foreach ($card['fields'] as $fieldIndex => $field) {
                    if (($field['scope'] ?? '') === 'quantity_and_stock_status.is_in_stock') {
                        $asideSections[$sectionIndex]['cards'][$cardIndex]['fields'][$fieldIndex]['labelHidden'] = true;
                        if ($stockNote !== '' && trim((string) ($field['notice'] ?? '')) === '') {
                            $asideSections[$sectionIndex]['cards'][$cardIndex]['fields'][$fieldIndex]['notice']
                                = (string) $stockNote;
                        }
                    }
                }
            }
            $asideSections[$sectionIndex]['label'] = $section['placed'] ? __($section['label']) : $section['label'];
        }
        $indexEntries = ($schedule !== null ? 2 : 0) + count($mainSections) + array_sum(array_map(
            static fn (array $section): int => count(array_filter(
                $section['cards'],
                static fn (array $card): bool => (string) $card['label'] !== ''
            )),
            $mainSections
        ));
        $firstSection = $mainSections[0]['label'] ?? __('Product details');

        // Settings that are usually empty fold behind one line saying what they hold (design: Scheduled design update,
        // "None planned. Plan one", or the planned dates with Change). The fields stay in the form; posting is
        // unchanged.
        $cardSummaries = [];
        $scheduleFrom = $this->header->formatShortDate($value('product[custom_design_from]'));
        $scheduleTo = $this->header->formatShortDate($value('product[custom_design_to]'));
        $schedulePlanned = $scheduleFrom !== '' || $scheduleTo !== '' || $value('product[custom_design]') !== ''
            || $value('product[custom_layout]') !== '';
        $cardSummaries['design/schedule'] = $schedulePlanned ? [
            'text' => match (true) {
                $scheduleFrom !== '' && $scheduleTo !== '' => __('Planned from %1 to %2.', $scheduleFrom, $scheduleTo),
                $scheduleFrom !== '' => __('Planned from %1.', $scheduleFrom),
                $scheduleTo !== '' => __('Planned until %1.', $scheduleTo),
                default => __('Planned, without dates.'),
            },
            'action' => __('Change'),
            'actionLabel' => __('Change the scheduled design update'),
        ] : [
            'text' => __('None planned.'),
            'action' => __('Plan one'),
            'actionLabel' => __('Plan a design update'),
        ];

        return [
            'stores' => $stores,
            'attributeSets' => $attributeSets,
            'native' => $native,
            'storeId' => $storeId,
            'attributeAssignment' => $attributeAssignment,
            'productName' => $productName,
            'productsUrl' => $productsUrl,
            'setLabel' => $setLabel,
            'typeLabel' => $typeLabels[$type] ?? '',
            'sku' => $value('product[sku]'),
            'facts' => $facts,
            'status' => $status,
            'schedule' => $schedule,
            'mainSections' => $mainSections,
            'asideSections' => $asideSections,
            'menuLinks' => $menuLinks,
            'dormant' => array_values($dormant),
            'indexEntries' => $indexEntries,
            'firstSection' => $firstSection,
            'cardSummaries' => $cardSummaries,
        ];
    }

    /**
     * Whether a field of an Advanced card holds something other than its default, so the card opens by itself.
     *
     * That is a setting that no longer follows the configuration or the default scope, or text someone wrote.
     *
     * @param array $field
     * @return bool
     */
    public function changedFromDefault(array $field): bool
    {
        if (($field['type'] ?? '') === 'hidden' || !empty($field['hidden'])) {
            return false;
        }
        if (isset($field['configFlag'])) {
            return empty($field['configFlag']['checked']);
        }
        if (!empty($field['inherit'])) {
            return empty($field['inherit']['checked']);
        }
        return in_array($field['type'] ?? '', ['input', 'text', 'textarea'], true)
            && is_scalar($field['value'] ?? null) && trim((string) $field['value']) !== '';
    }
}
