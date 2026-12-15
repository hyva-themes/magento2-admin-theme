<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\RuleForm\FormDraft;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Framework\App\Request\Http;

class SearchSynonymDraft extends FormDraft
{
    protected const ROUTE = 'search/synonyms/';
    protected const FLOW = 'hyva_admin_search_synonym_flow';
    protected const PROOF = 'hyva_admin_search_synonym_draft';
    protected const DISCARD = 'hyva_admin_search_synonym_discard';
    protected const RECORD_PARAM = 'group_id';
    protected const CONTINUE_VALUE = '1';

    public function prepare(Http $request, int $id, array $editor): array
    {
        $context = $this->enter($request, $id);
        $editor = $this->decorate($id, $editor, $context);
        $values = $context['values'];
        if (!$values) {
            return $editor;
        }
        // Values of a refused save: the form starts with unsaved changes.
        $editor['draft'] = true;

        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                if ($field['name'] === 'synonyms') {
                    $field['value'] = $values['synonyms'];
                } elseif ($field['name'] === 'scope_id') {
                    $this->restoreScope($field, $values['scope_id']);
                }
            }
            unset($field);
        }
        unset($group);

        return $editor;
    }

    private function restoreScope(array &$field, string $scope): void
    {
        foreach (PickerConfig::optionGroups($field['options']) as $options) {
            foreach ($options as $option) {
                if (!$option['disabled'] && (string) $option['value'] === $scope) {
                    $field['value'] = $scope;
                    return;
                }
            }
        }

        $field['value'] = '';
        array_unshift($field['options'], ['value' => '', 'label' => (string) __('Choose a scope')]);
        $field['notice'] = trim($field['notice'] . ' ' . __('Choose a new scope. The submitted scope is no longer available.'));
    }
}
