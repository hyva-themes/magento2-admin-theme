<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Catalog\Model\Attribute\Backend\AbstractLayoutUpdate;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentInterface;

class DesignFields
{
    private const PARENT = 'custom_use_parent_settings';
    private const PARENT_IMPORT = '${ $.parentName }.custom_use_parent_settings:checked || $.data.serviceDisabled';
    private const PARENT_FIELDS = [
        'custom_design' => 'select',
        'page_layout' => 'select',
        'custom_layout_update' => 'textarea',
        'custom_layout_update_file' => 'select',
        'custom_apply_to_products' => 'single-checkbox',
    ];

    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function canEdit(): bool
    {
        return $this->authorization->isAllowed('Magento_Catalog::edit_category_design');
    }

    public function isGroup(string $section): bool
    {
        return in_array($section, ['design', 'schedule_design_update'], true);
    }

    public function usesParent(string $scope): bool
    {
        return isset(self::PARENT_FIELDS[$scope]);
    }

    public function normalizeParentField(string $scope, array $config): ?array
    {
        $component = self::PARENT_FIELDS[$scope];
        if ($scope === 'custom_layout_update'
            || ($config['component'] ?? '') !== 'Magento_Catalog/js/components/use-parent-settings/' . $component
            || ($config['imports'] ?? []) !== ['serviceDisabled' => self::PARENT_IMPORT]
        ) {
            return null;
        }
        unset($config['imports']);
        $config['component'] = 'Magento_Ui/js/form/element/' . $component;
        if ($scope === 'custom_layout_update_file') {
            $config['default'] ??= AbstractLayoutUpdate::VALUE_NO_UPDATE;
        }
        return $config;
    }

    public function parentSettingsEnabled(UiComponentInterface $group, array $record): bool
    {
        $parent = $group->getChildComponents()[self::PARENT] ?? null;
        $config = (array) $parent?->getData('config');
        $value = $record[self::PARENT] ?? $config['value'] ?? $config['default'] ?? '0';
        return (string) $value !== '' && (string) $value === (string) ($config['valueMap']['true'] ?? '1');
    }

    public function prepareDate(array $field, array $options): ?array
    {
        $locale = $options['storeLocale'] ?? null;
        if (!is_string($locale) || !preg_match('/\A[a-z]{2,3}(?:_[A-Za-z0-9]{2,8})*\z/', $locale)
            || array_diff(array_keys($options), ['dateFormat', 'storeLocale'])
            || !is_string($field['value'])
        ) {
            return null;
        }
        $saved = '';
        if ($field['value'] !== '') {
            if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})(?:[ T]\d{2}:\d{2}:\d{2})?\z/', $field['value'], $date)
                || !checkdate((int) $date[2], (int) $date[3], (int) $date[1])
            ) {
                return null;
            }
            $field['value'] = substr($field['value'], 0, 10);
            $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::SHORT, \IntlDateFormatter::NONE, 'UTC');
            $formatter->setPattern(preg_replace('/y+/', 'yyyy', $formatter->getPattern()));
            $saved = $formatter->format(new \DateTimeImmutable($field['value'] . 'T00:00:00Z'));
            if ($saved === false) {
                return null;
            }
        }
        $field['localizedDate'] = ['locale' => str_replace('_', '-', $locale), 'saved' => $saved];
        return $field;
    }
}
