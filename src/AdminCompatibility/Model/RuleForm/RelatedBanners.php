<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\RuleForm;

use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Phrase;

/**
 * The "Related Dynamic Blocks" section Adobe Commerce (Magento_Banner) adds to the price rule forms.
 *
 * Magento renders a legacy grid with a checkbox column and a serializer that posts the chosen ids as `related_banners`
 * ("1&5&9"). Magento_Banner's PrepareRuleSave observer also accepts an array, and saving a rule replaces its links with
 * what was posted. The native field is a multiselect whose empty sentinel always posts `related_banners`, so clearing
 * the choice unlinks every block, as the original form does.
 *
 * Magento_Banner is optional. The classes named here and in di.xml are created only when they exist.
 */
class RelatedBanners
{
    public const FIELD = 'related_banners';

    /**
     * @param array<string, array{grid: string, serializer: string, related: string}> $sections keyed by the class of
     *        the htmlContent block each rule form declares: its grid and serializer child classes, and the Banner model
     *        method that returns a rule's related block ids
     */
    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly FieldTranslator $translator,
        private readonly array $sections = [],
        private readonly string $bannerModel = \Magento\Banner\Model\Banner::class,
        private readonly string $bannerCollection = \Magento\Banner\Model\ResourceModel\Banner\Collection::class
    ) {
    }

    /**
     * Finds the section among a form declaration's top-level children.
     *
     * @return array{name: string, label: string, order: int, related: string}|false|null null when the form has no
     *         related blocks section; false when a Banner section is there but differs from what this class reads
     */
    public function find(array $children): array|false|null
    {
        $found = null;
        foreach ($children as $name => $child) {
            $layout = $child['arguments']['block']['layout'] ?? null;
            if (!is_string($layout) || !str_contains($layout, 'Magento\Banner\\')) {
                continue;
            }
            $xml = simplexml_load_string($layout, \SimpleXMLElement::class, LIBXML_NONET);
            $section = $xml ? $this->sections[(string) ($xml->block['class'] ?? '')] ?? null : null;
            $wrapper = $child['arguments']['data']['wrapper'] ?? [];
            $label = $wrapper['label'] ?? '';
            if ($section === null || $found !== null || !empty($child['children']) || count($xml->children()) !== 1
                || ($wrapper['componentType'] ?? null) !== 'fieldset' || ($wrapper['canShow'] ?? null) !== true
                || (!is_string($label) && !$label instanceof Phrase)
                || !class_exists($this->bannerModel) || !class_exists($this->bannerCollection)
                || $this->blockChildren($xml) !== [$section['grid'], $section['serializer']]
            ) {
                return false;
            }
            $found = [
                'name' => (string) $name,
                'label' => (string) $label,
                'order' => (int) ($child['attributes']['sortOrder'] ?? $wrapper['sortOrder'] ?? 0),
                'related' => (string) $section['related'],
            ];
        }

        return $found;
    }

    /**
     * The section as a form group: the rule's related blocks, or those of a rejected save (`$posted`).
     *
     * @return array{label: string, order: int, fields: array, hidden: ?array, inputCount: int}|null
     */
    public function group(array $section, int $ruleId, string $prefix, mixed $posted = null): ?array
    {
        $options = [];
        foreach ($this->objects->create($this->bannerCollection)->setOrder('name', 'ASC') as $banner) {
            $id = (int) $banner->getId();
            $options[] = [
                'value' => (string) $id,
                'label' => $banner->getIsEnabled()
                    ? (string) __('%1 (ID %2)', $banner->getName(), $id)
                    : (string) __('%1 (ID %2, disabled)', $banner->getName(), $id),
            ];
        }
        if ($options === []) {
            // No dynamic block exists, so the rule can have none: post the empty choice Magento's grid would.
            return [
                'label' => $section['label'],
                'order' => $section['order'],
                'fields' => [],
                'hidden' => [
                    'type' => 'hidden', 'name' => self::FIELD, 'id' => $prefix . self::FIELD, 'value' => '',
                    'notice' => '', 'validation' => [], 'disabled' => false, 'required' => false, 'omitUntouched' => false,
                ],
                'inputCount' => 1,
            ];
        }
        $selected = array_values(array_intersect($this->selected($section, $ruleId, $posted), array_column($options, 'value')));
        $field = $this->translator->translate([
            'formElement' => 'multiselect',
            'component' => 'Magento_Ui/js/form/element/multiselect',
            'label' => $section['label'],
            'options' => $options,
        ], self::FIELD, $selected, $prefix);
        if ($field === null) {
            return null;
        }
        $field['omitEmptySentinel'] = false;
        $field['chips'] = true;

        return [
            'label' => $section['label'],
            'order' => $section['order'],
            'fields' => [$field],
            'hidden' => null,
            'inputCount' => count($options) + 1,
        ];
    }

    /**
     * @return string[]
     */
    private function selected(array $section, int $ruleId, mixed $posted): array
    {
        if (is_string($posted)) {
            $posted = explode('&', $posted);
        }
        if (is_array($posted)) {
            $ids = $posted;
        } else {
            $ids = $ruleId ? (array) $this->objects->create($this->bannerModel)->{$section['related']}($ruleId) : [];
        }
        $ids = array_filter(array_map('intval', array_filter($ids, 'is_scalar')), static fn (int $id): bool => $id > 0);
        return array_values(array_unique(array_map('strval', $ids)));
    }

    /**
     * @return string[]
     */
    private function blockChildren(\SimpleXMLElement $xml): array
    {
        return array_map(static fn (\SimpleXMLElement $block): string => (string) $block['class'], $xml->xpath('/layout/block/block') ?: []);
    }
}
