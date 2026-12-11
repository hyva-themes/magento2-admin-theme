<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Data\Form;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\ImportExport\Block\Adminhtml\Form\After;
use Magento\ImportExport\Block\Adminhtml\Import\Edit\Before;

/**
 * The script block after a scheduled import or export form (Magento\ImportExport\Block\Adminhtml\Form\After with the
 * scheduled template). Per server type it shows and turns on the fields with the class `<type>-server` and turns off
 * the other `server-dependent` fields, and on an import it selects the stored behaviour in the entity's behaviour list.
 */
class ScheduledOperationAfterCompanion implements LegacyCompanionInterface
{
    private const BLOCK = After::class;
    private const TEMPLATE = 'Magento_ScheduledImportExport::scheduled/form/after.phtml';
    private const BEFORE = Before::class;

    public function __construct(private readonly ImportBehaviourCompanion $behaviours)
    {
    }

    public function scripts(AbstractBlock $block): array
    {
        $this->check($block);
        return [];
    }

    public function apply(AbstractBlock $block, array $prepared, Form $form): array
    {
        $this->check($block);
        $reject = static fn () => new LegacyFormRejected('form.legacy.layout_companions', ['block' => (string) $block->getNameInLayout()]);
        $serverType = $form->getElement('server_type');
        $source = LegacyPreparedFields::find($prepared, 'server_type');
        if ($serverType === null || $source === null) {
            throw $reject();
        }
        $types = [];
        foreach ((array) $serverType->getValues() as $key => $option) {
            // Options are [value => label] or [['value' => …, 'label' => …]].
            $type = is_array($option) ? (string) ($option['value'] ?? '') : (string) $key;
            if ($type !== '') {
                $types[] = $type;
            }
        }
        $dependent = [];
        foreach ($form->getElements() as $fieldset) {
            foreach ($fieldset->getElements() ?? [] as $element) {
                $classes = preg_split('/\s+/', trim((string) $element->getClass())) ?: [];
                if (in_array('server-dependent', $classes, true)) {
                    if (LegacyPreparedFields::find($prepared, (string) $element->getHtmlId()) === null) {
                        throw $reject();
                    }
                    $dependent['#' . LegacyPreparedFields::id((string) $element->getHtmlId())] = $classes;
                }
            }
        }
        $cases = [];
        foreach ($types as $type) {
            $cases[$type] = array_map(
                static fn (array $classes): string => in_array($type . '-server', $classes, true) ? 'on' : 'off',
                $dependent
            );
        }
        $prepared = LegacyPreparedFields::depend($prepared, 'fields', [
            'source' => $source['scope'],
            'cases' => $cases,
            'otherwise' => array_fill_keys(array_keys($dependent), 'off'),
        ]);

        $operation = $block->getOperation();
        if (!is_object($operation) || $operation->getOperationType() !== 'import') {
            return $prepared;
        }
        $before = null;
        foreach ($block->getLayout()->getAllBlocks() as $candidate) {
            $class = $candidate instanceof InterceptorInterface ? get_parent_class($candidate) : $candidate::class;
            if ($class === self::BEFORE) {
                $before = $candidate;
            }
        }
        $entity = LegacyPreparedFields::find($prepared, 'entity');
        if ($before === null || $entity === null) {
            throw $reject();
        }
        [$entityBehaviors] = $this->behaviours->behaviors($before);
        $behavior = $entityBehaviors[(string) $entity['value']] ?? null;
        $value = (string) $operation->getBehavior();
        return $behavior === null || $value === '' ? $prepared : LegacyPreparedFields::update(
            $prepared,
            $behavior,
            static fn (array $field): array => ['value' => $value] + $field
        );
    }

    private function check(AbstractBlock $block): void
    {
        $class = $block instanceof InterceptorInterface ? get_parent_class($block) : $block::class;
        if ($class !== self::BLOCK || $block->getTemplate() !== self::TEMPLATE) {
            throw new LegacyFormRejected('form.legacy.layout_companions', ['block' => (string) $block->getNameInLayout(), 'class' => (string) $class]);
        }
    }
}
