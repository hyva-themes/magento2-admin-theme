<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Block\Widget\Form\Element\Dependence;
use Magento\Framework\Interception\InterceptorInterface;

/**
 * Reads Magento's form element dependence block (Widget\Form\Element\Dependence) of a discovered PHP form into the
 * native form's field switchers (ui-switchers.js).
 *
 * Magento's FormElementDependenceController shows a field only while each field it depends on has one of the given
 * values (or none of them, for a negative dependence), and disables its visible inputs while it is hidden, so they are
 * not posted. A dependence on a field that is not a translated select, on more than one field, or with configuration
 * options keeps the original page (`form.legacy.dependence`).
 */
class LegacyFormDependence
{
    /**
     * Whether the native form can reproduce the block; the fields it names are checked by switchers().
     */
    public function accepts(object $block): bool
    {
        return $block instanceof Dependence && $this->className($block) === Dependence::class
            && $this->property($block, '_configOptions') === [];
    }

    /**
     * The switcher bindings of every dependence block, keyed by the field code (input name) of the field changed.
     *
     * @param Dependence[] $blocks
     * @param array<int, array> $fields the translated fields of the form
     * @throws LegacyFormRejected
     */
    public function switchers(array $blocks, array $fields): array
    {
        $byId = [];
        foreach ($fields as $field) {
            if (isset($field['id'], $field['scope'])) {
                $byId[$field['id']] = $field;
            }
        }
        $find = static function (string $htmlId) use ($byId): ?array {
            return $byId['legacy-form-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $htmlId)] ?? null;
        };
        $bindings = [];
        foreach ($blocks as $block) {
            $map = (array) $this->property($block, '_fields');
            foreach ((array) $this->property($block, '_depends') as $to => $sources) {
                $target = isset($map[$to]) ? $find((string) $map[$to]) : null;
                if ($target === null || count((array) $sources) !== 1) {
                    throw new LegacyFormRejected('form.legacy.dependence', ['field' => (string) $to]);
                }
                $from = (string) array_key_first($sources);
                $condition = $sources[$from];
                $source = isset($map[$from]) ? $find((string) $map[$from]) : null;
                if ($source === null || $source['type'] !== 'select' || !is_object($condition)
                    || !method_exists($condition, 'getValues') || !method_exists($condition, 'isNegative')
                ) {
                    throw new LegacyFormRejected('form.legacy.dependence', ['field' => (string) $to, 'from' => $from]);
                }
                $values = array_map('strval', (array) $condition->getValues());
                $negative = (bool) $condition->isNegative();
                $code = $source['scope'];
                $bindings[$code] ??= ['rules' => [], 'legacyDependence' => true];
                foreach ($this->optionValues($source['options']) as $value) {
                    $show = in_array($value, $values, true) !== $negative;
                    $bindings[$code]['rules'][$value] ??= ['value' => $value, 'actions' => []];
                    array_push(
                        $bindings[$code]['rules'][$value]['actions'],
                        [$target['scope'], $show ? 'show' : 'hide'],
                        [$target['scope'], $show ? 'enable' : 'disable']
                    );
                }
            }
        }
        foreach ($bindings as $code => $binding) {
            $bindings[$code]['rules'] = array_values($binding['rules']);
        }
        return $bindings;
    }

    private function optionValues(array $options): array
    {
        $values = [];
        foreach ($options as $option) {
            foreach (is_array($option['value'] ?? null) ? $option['value'] : [$option] as $choice) {
                $values[] = (string) ($choice['value'] ?? '');
            }
        }
        return array_values(array_unique($values));
    }

    private function property(object $block, string $name): mixed
    {
        return (new \ReflectionClass(Dependence::class))->getProperty($name)->getValue($block);
    }

    private function className(object $object): string
    {
        return $object instanceof InterceptorInterface ? (string) get_parent_class($object) : $object::class;
    }
}
