<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\ProductAttribute;

use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;

class FormDraft
{
    public const MARKER = 'hyva_admin_attribute_draft';
    public const RESET = 'hyva_admin_attribute_reset';
    private const SESSION_KEY = 'hyva_admin_rejected_attribute';
    private const INPUTS = ['text', 'textarea', 'texteditor', 'pagebuilder', 'date', 'datetime', 'boolean', 'price', 'media_image'];

    public function __construct(
        private readonly Session $session,
        private readonly OptionDraft $options
    ) {
    }

    public function capture(Http $request): void
    {
        $id = $this->id($request);
        if ($id === null || $request->isAjax() || $request->getParam('popup') || $request->getParam('set')
            || $request->getParam('group') || $request->getParam(self::MARKER) !== '1'
        ) {
            return;
        }
        $data = $request->getPostValue();
        $stock = $this->session->getAttributeData();
        $postedId = $data['attribute_id'] ?? '';
        if (!is_string($postedId) || ($postedId === '' ? $id !== 0 : !ctype_digit($postedId) || (int) $postedId !== $id)) {
            return;
        }
        if (!$stock) {
            if ($this->get($request) !== null) {
                $this->session->unsetData(self::SESSION_KEY);
            }
            return;
        }
        if (!is_array($stock) || !is_string($data['form_key'] ?? null)
            || (!in_array($data['frontend_input'] ?? null, self::INPUTS, true) && $this->options->mode($data) === null)
            || array_intersect_key($data, array_flip(['option', 'optiontext', 'optionvisual', 'swatchtext', 'swatchvisual',
                'default', 'defaulttext', 'defaultvisual', 'attribute_options_select', 'attribute_options_multiselect']))
        ) {
            return;
        }

        $this->session->setData(self::SESSION_KEY, ['id' => $id, 'data' => $data, 'stock' => $stock]);
        $this->session->setAttributeData(false);
    }

    public function beforeEdit(Http $request): void
    {
        $draft = $this->get($request);
        if ($draft === null) {
            return;
        }
        if ($request->getParam(self::RESET) === '1') {
            $this->session->unsetData(self::SESSION_KEY);
            return;
        }
        if (!$this->session->getAttributeData()) {
            $this->session->setAttributeData($draft['stock']);
        }
    }

    public function get(Http $request): ?array
    {
        $draft = $this->session->getData(self::SESSION_KEY);
        return is_array($draft) && $this->id($request) === $draft['id'] && !$request->getParam('popup') ? $draft : null;
    }

    public function restore(array $form, array $draft): ?array
    {
        $data = $draft['data'];
        if (($data['frontend_input'] ?? null) === 'select'
            && in_array($data['swatch_input_type'] ?? null, ['text', 'visual'], true)
        ) {
            $data['frontend_input'] = 'swatch_' . $data['swatch_input_type'];
            if ($data['frontend_input'] === 'swatch_text') {
                unset($data['use_product_image_for_swatch']);
            }
        }
        $mode = $this->options->mode($data);
        $serialized = $data['serialized_options'] ?? null;
        if ($serialized !== null && ($mode === null || !is_string($serialized)
            || $serialized !== ($draft['stock']['serialized_options'] ?? null))) {
            return null;
        }
        $optionsRestored = false;
        foreach ($form['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                if ($field['type'] === 'attribute_options') {
                    if ($field['mode'] === $mode) {
                        $options = $this->options->restore($field, $data, $draft['stock']);
                        if ($options === null) {
                            return null;
                        }
                        $field = $options;
                        $optionsRestored = true;
                    }
                    continue;
                }
                if ($field['disabled']) {
                    continue;
                }
                $name = $field['name'];
                if (preg_match('/\Afrontend_label\[(\d+)\]\z/', $name, $label)) {
                    $value = is_array($data['frontend_label'] ?? null) ? ($data['frontend_label'][$label[1]] ?? null) : null;
                } else {
                    $value = $data[str_ends_with($name, '[]') ? substr($name, 0, -2) : $name] ?? null;
                }
                if ($value === null) {
                    continue;
                }
                if ($field['type'] === 'multiselect' && $value === '') {
                    $value = [];
                }
                if (!$this->supportsValue($field, $value)) {
                    return null;
                }
                $field['value'] = $value;
            }
            unset($field);
        }
        unset($group);

        return $mode === null || $optionsRestored ? $form : null;
    }

    private function supportsValue(array $field, mixed $value): bool
    {
        if (!in_array($field['type'], ['select', 'multiselect'], true)) {
            return is_string($value);
        }
        $values = $field['type'] === 'multiselect' ? $value : [$value];
        if (!is_array($values) || array_filter($values, static fn ($item): bool => !is_string($item))) {
            return false;
        }
        $options = array_merge(...array_values(PickerConfig::optionGroups($field['options'] ?? [])));
        return !array_diff($values, array_map('strval', array_column($options, 'value')));
    }

    private function id(Http $request): ?int
    {
        $id = $request->getParam('attribute_id');
        if ($id === null) {
            return 0;
        }
        return (is_int($id) || is_string($id)) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $id) ? (int) $id : null;
    }
}
