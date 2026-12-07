<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block\Appearance;

use Hyva\AdminShell\Block\Appearance;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Template;

/**
 * One Appearance setting declared in layout XML and stored with the others in the admin's Appearance document.
 *
 * Arguments: `setting` (the stored name: letters and digits, starting with a letter; prefix it with your module,
 * such as `vendorOrderTotals`), `control` (`switch`, the default, or `choice`; not `type`, which Magento
 * sets to the block class), `label`, `description`, `default`, `options`
 * (choice only: value => label, or value => [label, description]), `attribute` (optional: reflected on <html> as
 * data-<attribute>, present while a switch is on, or a choice's value unless it is the default) and `depends`
 * (optional: the name of a switch that has to be on for this one to be changeable).
 *
 * A declaration that can't work is dropped, with a warning in the log, rather than breaking the dialog: a bad or
 * reserved name, a built-in name used for another kind of control, a choice without options, or the same setting
 * declared a second time. The built-in switches keep their defaults in appearance.js.
 */
class Setting extends Template
{
    private const TYPES = ['switch', 'choice'];

    /**
     * Names appearance.js stores beside the settings, gives to the dialog's own controls, or uses for a built-in
     * setting that has its own section; appearance.js keeps the same list.
     */
    public const RESERVED_NAMES = [
        'palette', 'palettes', 'stock', 'accent', 'accentHex', 'canvas', 'surface', 'stockLow', 'stockBetween',
        'stockHigh', 'low', 'high', 'scheme', 'navigation', 'surroundings', 'density', 'motion', 'composerPosition',
    ];

    /** Built-in switches declared with Setting blocks; their default and attribute live in appearance.js. */
    public const BUILT_IN_SWITCHES = [
        'composer', 'composerTucked', 'contrast', 'switchIcons', 'underlineLinks', 'compatibilityStyles',
    ];

    protected $_template = 'Hyva_AdminShell::admin/appearance/setting.phtml';

    public function getSettingName(): string
    {
        $name = (string) $this->getData('setting');

        return preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/D', $name) ? $name : '';
    }

    public function getType(): string
    {
        $type = (string) ($this->getData('control') ?? 'switch');

        return in_array($type, self::TYPES, true) ? $type : 'switch';
    }

    public function getLabel(): string
    {
        return (string) $this->getData('label');
    }

    public function getDescription(): string
    {
        return (string) $this->getData('description');
    }

    /**
     * @return array<string, array{label: string, description: string}>
     */
    public function getOptions(): array
    {
        $options = [];
        foreach ((array) $this->getData('options') as $value => $option) {
            $option = is_array($option) ? $option : ['label' => $option];
            $options[(string) $value] = [
                'label' => (string) ($option['label'] ?? $value),
                'description' => (string) ($option['description'] ?? ''),
            ];
        }

        return $options;
    }

    public function getAttribute(): string
    {
        $attribute = strtolower((string) $this->getData('attribute'));

        return preg_match('/^[a-z][a-z0-9-]*$/D', $attribute) ? $attribute : '';
    }

    public function getDepends(): string
    {
        $depends = (string) $this->getData('depends');

        return preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/D', $depends) ? $depends : '';
    }

    public function getDefault(): bool|string|null
    {
        if (!$this->hasData('default')) {
            return null;
        }
        $default = $this->getData('default');
        if ($this->getType() === 'switch') {
            return is_string($default) ? in_array(strtolower($default), ['1', 'true', 'yes', 'on'], true) : (bool) $default;
        }
        $values = array_keys($this->getOptions());

        return in_array((string) $default, $values, true) ? (string) $default : (string) ($values[0] ?? '');
    }

    public function getControlId(): string
    {
        return 'hyva-admin-appearance-setting-' . strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $this->getSettingName()));
    }

    public function isBuiltIn(): bool
    {
        return in_array($this->getSettingName(), self::BUILT_IN_SWITCHES, true);
    }

    /**
     * Why this declaration can't be used, or an empty string when it can.
     */
    public function getProblem(): string
    {
        $raw = (string) $this->getData('setting');
        $type = $this->getData('control');
        return match (true) {
            $this->getSettingName() === '' => 'the setting name must be letters and digits, starting with a letter',
            in_array($raw, self::RESERVED_NAMES, true) => 'the setting name is reserved; prefix it with your module',
            $type !== null && !in_array((string) $type, self::TYPES, true) => 'control must be switch or choice',
            $this->isBuiltIn() && $this->getType() !== 'switch' => 'the setting name is a built-in switch',
            $this->getType() === 'choice' && count($this->getOptions()) < 2 => 'a choice needs at least two options',
            default => '',
        };
    }

    /**
     * What appearance.js needs to keep, apply and reset the setting before the page renders. Built-in switches are
     * defined in appearance.js itself.
     *
     * @return array<string, mixed>|null
     */
    public function getDefinition(): ?array
    {
        if ($this->getProblem() !== '' || $this->isBuiltIn()) {
            return null;
        }
        $definition = ['name' => $this->getSettingName(), 'type' => $this->getType()];
        if ($this->getType() === 'choice') {
            $definition['values'] = array_map('strval', array_keys($this->getOptions()));
        }
        if ($this->getDefault() !== null) {
            $definition['default'] = $this->getDefault();
        }
        if ($this->getAttribute() !== '') {
            $definition['attribute'] = $this->getAttribute();
        }

        return $definition;
    }

    /**
     * Whether this declaration renders: a usable one that the dialog kept (the first of the same name).
     */
    public function isAccepted(): bool
    {
        $parent = $this->_layout !== null ? $this->getParentBlock() : null;
        while ($parent instanceof AbstractBlock && !$parent instanceof Appearance) {
            $parent = $parent->getParentBlock();
        }

        return $parent instanceof Appearance ? $parent->isAcceptedSetting($this) : $this->getProblem() === '';
    }

    protected function _toHtml(): string
    {
        return $this->isAccepted() ? parent::_toHtml() : '';
    }
}
