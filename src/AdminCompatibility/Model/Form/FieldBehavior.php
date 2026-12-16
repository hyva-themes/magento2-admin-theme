<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\UiComponentInterface;

/**
 * The one rule set the UI-component form translators share to decide native or fallback.
 *
 * A setting under one of keys() wires the component to front-end behaviour (imports, switchers, a service helper…) that
 * the native page does not run, so a translator falls back unless it handles that key itself and says so through
 * $except. A compatibility module adds a key of its own in di.xml; the page then falls back wherever the key is set:
 *
 *     <type name="Hyva\AdminCompatibility\Model\Form\FieldBehavior">
 *         <arguments><argument name="keys" xsi:type="array">
 *             <item name="myBinding" xsi:type="boolean">true</item>
 *         </argument></arguments>
 *     </type>
 */
class FieldBehavior
{
    /** Magento_Ui settings that run front-end behaviour; unknown behaviour falls back. */
    public const KEYS = ['imports', 'exports', 'links', 'listens', 'switcherConfig', 'filterBy', 'service', 'deps'];

    /** @var string[] */
    private readonly array $keys;

    /**
     * Take the stock keys and the ones modules add.
     *
     * @param array $keys further keys by name, true to add one; false removes one added by an earlier module
     */
    public function __construct(array $keys = [])
    {
        $extra = array_keys(array_filter($keys));
        $this->keys = array_values(array_unique([...self::KEYS, ...array_map('strval', $extra)]));
    }

    /**
     * The keys that send a field to fallback.
     *
     * @return string[]
     */
    public function keys(): array
    {
        return $this->keys;
    }

    /**
     * Whether the configuration sets any behaviour key.
     *
     * The caller leaves out the keys it handles itself ($except) and adds the ones only it cares about ($also).
     *
     * @param array $config
     * @param string[] $except
     * @param string[] $also
     */
    public function has(array $config, array $except = [], array $also = []): bool
    {
        foreach ([...array_diff($this->keys, $except), ...$also] as $key) {
            if (!empty($config[$key])) {
                return true;
            }
        }

        return false;
    }

    /**
     * A component's children by name, in their configured sort order.
     *
     * @param UiComponentInterface $component
     * @return array<string, UiComponentInterface>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function ordered(UiComponentInterface $component): array
    {
        $children = $component->getChildComponents();
        uasort($children, static fn (UiComponentInterface $a, UiComponentInterface $b): int =>
            (int) $a->getData('config/sortOrder') <=> (int) $b->getData('config/sortOrder'));

        return $children;
    }

    /**
     * The values of a select's options as strings, one level of option groups flattened.
     *
     * Null when an option has no label or value, or groups are nested deeper.
     *
     * @param array $options
     * @param bool $mayGroup
     * @return string[]|null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function optionValues(array $options, bool $mayGroup = true): ?array
    {
        $values = [];
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['label'], $option['value'])) {
                return null;
            }
            if (is_scalar($option['value'])) {
                $values[] = (string) $option['value'];
                continue;
            }
            $nested = $mayGroup && is_array($option['value']) ? self::optionValues($option['value'], false) : null;
            if ($nested === null) {
                return null;
            }
            $values = [...$values, ...$nested];
        }

        return $values;
    }
}
