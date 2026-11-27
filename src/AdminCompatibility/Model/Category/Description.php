<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Catalog\Model\Category;
use Magento\Cms\Model\Wysiwyg\Config as WysiwygConfig;

class Description
{
    private const WYSIWYG = 'Magento_Ui/js/form/element/wysiwyg';
    private const PAGE_BUILDER = 'Magento_PageBuilder/js/form/element/wysiwyg';

    public function __construct(private readonly WysiwygConfig $wysiwyg)
    {
    }

    public function prepare(array $config, array $record, Category $category): ?array
    {
        $component = $config['component'] ?? '';
        $service = $config['service']['template'] ?? null;
        $rules = array_filter((array) ($config['validation'] ?? []));
        $noUtf8mb4 = isset($rules['validate-no-utf8mb4-characters']);
        if ($noUtf8mb4) {
            unset($rules['validate-no-utf8mb4-characters']);
            $rules['validate-wysiwyg-content-characters'] = true;
        }
        $value = $record['description'] ?? $config['default'] ?? '';
        if (!in_array($component, [self::WYSIWYG, self::PAGE_BUILDER], true)
            || ($config['formElement'] ?? null) !== 'wysiwyg'
            || ($config['dataScope'] ?? null) !== 'description'
            || !in_array($config['source'] ?? '', ['', 'category'], true)
            || ($config['template'] ?? 'ui/form/field') !== 'ui/form/field'
            || !is_string($value)
            || !in_array($service, [null, 'ui/form/element/helper/service'], true)
            || array_diff(array_keys($rules), ['required-entry', 'validate-wysiwyg-content-characters'])
            || array_filter(array_intersect_key($config, array_flip(['imports', 'exports', 'links', 'listens', 'switcherConfig'])))
        ) {
            return null;
        }

        $settings = (array) ($config['wysiwygConfigData'] ?? []);
        $pageBuilder = $component === self::PAGE_BUILDER;
        $locked = $category->isLockedAttribute('description');
        $inherit = $category->getStoreId() && $service !== null && empty($config['serviceDisabled']) && !$locked;
        $field = [
            'id' => 'category_description',
            'name' => 'description',
            'scope' => 'description',
            'scopeLabel' => (string) ($config['scopeLabel'] ?? ''),
            'label' => (string) ($config['label'] ?? __('Description')),
            'notice' => (string) ($config['notice'] ?? ''),
            'type' => 'wysiwyg',
            'value' => $value,
            'disabled' => $locked || (!$inherit && !empty($config['disabled'])),
            'required' => (bool) ($rules['required-entry'] ?? $config['required'] ?? false),
            'validation' => $rules,
            'omitUntouched' => false,
            'pageBuilder' => $pageBuilder,
            'visualMode' => !$pageBuilder && $this->wysiwyg->isEnabled()
                ? ($this->wysiwyg->isHidden() ? 'optional' : 'default')
                : '',
            'allowWidgets' => (bool) ($settings['add_widgets'] ?? false),
            'allowImages' => (bool) ($settings['add_images'] ?? true),
            'allowDirectives' => (bool) ($settings['add_directives'] ?? true),
            'allowUtf8mb4' => !$noUtf8mb4 && ($config['validationParams']['allowUtf8mb4'] ?? false) === true,
        ];
        if ($inherit) {
            $field['inherit'] = [
                'name' => 'use_default[description]',
                'checked' => !empty($config['disabled']),
                'label' => (string) __('Use Default Value'),
                'value' => '1',
            ];
        }

        return $field;
    }
}
