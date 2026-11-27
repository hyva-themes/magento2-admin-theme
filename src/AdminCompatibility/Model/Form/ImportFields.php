<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\ImportExport\Model\Import;

class ImportFields
{
    public function __construct(private readonly LegacyFields $fields)
    {
    }

    public function translate(Form $form, array $behaviors): ?array
    {
        $groups = [];
        foreach ($form->getElements() as $fieldset) {
            if (!$fieldset instanceof Fieldset || $fieldset->getBeforeElementHtml() || $fieldset->getAfterElementHtml()) {
                return null;
            }
            $fields = [];
            $behavior = str_ends_with($fieldset->getId(), '_behavior_fieldset') ? substr($fieldset->getId(), 0, -strlen('_fieldset')) : null;
            foreach ($fieldset->getElements() as $element) {
                $field = $this->translateField($element, $behavior);
                if ($field === null || isset($fields[$field['name']])) {
                    return null;
                }
                $fields[$field['name']] = $field;
            }
            $groups[$fieldset->getId()] = ['label' => (string) $fieldset->getLegend(), 'fields' => $fields];
        }

        $settings = $groups['base_fieldset'] ?? null;
        $upload = $groups['upload_file_fieldset'] ?? null;
        if (!isset(
            $settings['fields']['entity'],
            $upload['fields'][Import::FIELD_NAME_SOURCE_FILE],
            $upload['fields'][Import::FIELD_IMPORT_IDS],
            $upload['fields']['_import_history_id']
        )) {
            return null;
        }
        unset($groups['base_fieldset'], $groups['upload_file_fieldset']);

        $entities = [];
        $behaviorGroups = [];
        foreach ($settings['fields']['entity']['options'] as $option) {
            $entity = $option['value'];
            if ($entity === '') {
                continue;
            }
            if (!is_string($entity) || !preg_match('/\A\w+\z/', $entity) || !isset($behaviors[$entity]['code'])) {
                return null;
            }
            $behavior = $behaviors[$entity]['code'];
            $group = $groups[$behavior . '_fieldset'] ?? null;
            if (!isset($group['fields']['behavior'])) {
                return null;
            }
            $notes = $behaviors[$entity]['notes'] ?? [];
            if (!is_array($notes) || array_filter($notes, static fn ($note): bool => !is_scalar($note) && !$note instanceof \Stringable)) {
                return null;
            }
            $entities[$entity] = ['behavior' => $behavior, 'notes' => array_map($this->text(...), $notes)];
            $behaviorGroups[$behavior] = $group;
        }

        return $entities && count($groups) === count($behaviorGroups)
            ? ['settings' => $settings, 'upload' => $upload, 'behaviors' => $behaviorGroups, 'entities' => $entities]
            : null;
    }

    private function translateField(AbstractElement $element, ?string $behavior): ?array
    {
        $element = clone $element;
        $name = $element->getName();
        $handler = match ($name) {
            'entity' => 'varienImport.handleEntityTypeSelector();',
            'behavior' => 'varienImport.handleImportBehaviorSelector();',
            Import::FIELD_NAME_SOURCE_FILE => 'varienImport.refreshLoadedFileLastModified(this);',
            default => null,
        };
        if ($handler !== null) {
            if ($element->getOnchange() !== $handler) {
                return null;
            }
            $element->unsetData('onchange');
        }
        if ($element->getAfterElementHtml()) {
            $expected = match ($name) {
                'entity', Import::FIELD_NAME_VALIDATION_STRATEGY => 'id="sample-file-link"',
                'behavior' => 'data-transfer/import/data-import',
                default => null,
            };
            if ($expected === null || !str_contains($element->getAfterElementHtml(), $expected)) {
                return null;
            }
            $element->unsetData('after_element_html');
        }

        $directoryNote = null;
        if ($name === Import::FIELD_NAME_IMG_FILE_DIR) {
            $directoryNote = $this->text($element->getNote());
            $element->unsetData('note');
        }

        $file = $name === Import::FIELD_NAME_SOURCE_FILE;
        if ($file) {
            if ($element->getType() !== 'file' || $element->getClass() !== 'input-file') {
                return null;
            }
            $element->setType('text')->setClass('');
        } elseif ($behavior !== null) {
            $classes = preg_split('/\s+/', trim((string) $element->getClass()), -1, PREG_SPLIT_NO_EMPTY);
            if (in_array($behavior, $classes, true)) {
                $element->setDisabled(false)->setClass(implode(' ', array_diff($classes, [$behavior])));
            }
        }

        $field = $this->fields->field($element);
        if ($field !== null && $file) {
            $field['type'] = 'file';
        }
        if ($field !== null && $directoryNote !== null) {
            $field['notice'] = $directoryNote;
        }
        return $field;
    }

    private function text(mixed $value): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
        return trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], ' ', (string) $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
