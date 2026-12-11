<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Data\Form;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\ImportExport\Block\Adminhtml\Import\Edit\Before;

/**
 * The script block before a scheduled import form (Magento\ImportExport\Block\Adminhtml\Import\Edit\Before with the
 * scheduled template): for the chosen entity it shows and turns on that entity's "Import Behavior" list and turns
 * the other behaviour lists off, and the block after the form (ScheduledOperationAfterCompanion) selects the stored
 * behaviour. The export page's entity list loads a filter grid instead (`getFilter()`), which keeps the original page.
 */
class ImportBehaviourCompanion implements LegacyCompanionInterface
{
    private const BLOCK = Before::class;
    private const TEMPLATE = 'Magento_ScheduledImportExport::scheduled/form/before.phtml';
    private const ENTITY = 'entity';

    public function scripts(AbstractBlock $block): array
    {
        $this->check($block);
        return [self::ENTITY => ['onchange' => 'varienImportExportScheduled.handleEntityTypeSelector();']];
    }

    public function apply(AbstractBlock $block, array $prepared, Form $form): array
    {
        $this->check($block);
        $entity = LegacyPreparedFields::find($prepared, self::ENTITY);
        $element = $form->getElement(self::ENTITY);
        if ($entity === null || $element === null || (string) $element->getData('onchange') === '') {
            // The page is not the import form this script drives.
            throw new LegacyFormRejected('form.legacy.layout_companions', ['block' => (string) $block->getNameInLayout()]);
        }
        [$entityBehaviors, $behaviors] = $this->behaviors($block);
        $targets = [];
        foreach ($behaviors as $code) {
            if (LegacyPreparedFields::find($prepared, $code) === null) {
                throw new LegacyFormRejected('form.legacy.layout_companions', ['block' => (string) $block->getNameInLayout()]);
            }
            $targets[$code] = '#' . LegacyPreparedFields::id($code);
        }
        $cases = [];
        foreach ($entityBehaviors as $entityCode => $behavior) {
            $cases[$entityCode] = array_map(
                static fn (string $code): string => $code === $behavior ? 'on' : 'off',
                array_combine($targets, array_keys($targets))
            );
        }
        return LegacyPreparedFields::depend($prepared, 'fields', [
            'source' => $entity['scope'],
            'cases' => $cases,
            'otherwise' => array_fill_keys($targets, 'off'),
        ]);
    }

    /**
     * @return array{0: array<string, string>, 1: string[]} entity code => behaviour field ID, and every behaviour field ID
     */
    public function behaviors(AbstractBlock $block): array
    {
        $entityBehaviors = json_decode((string) $block->getEntityBehaviors(), true);
        $behaviors = json_decode((string) $block->getUniqueBehaviors(), true);
        if (!is_array($entityBehaviors) || !is_array($behaviors)
            || array_filter([...$entityBehaviors, ...$behaviors], static fn ($code): bool => !is_string($code)
                || !preg_match('/\A[a-zA-Z0-9_]+\z/', $code))
        ) {
            throw new LegacyFormRejected('form.legacy.layout_companions', ['block' => (string) $block->getNameInLayout()]);
        }
        return [array_map('strval', $entityBehaviors), array_values($behaviors)];
    }

    private function check(AbstractBlock $block): void
    {
        $class = $block instanceof \Magento\Framework\Interception\InterceptorInterface ? get_parent_class($block) : $block::class;
        if ($class !== self::BLOCK || $block->getTemplate() !== self::TEMPLATE) {
            throw new LegacyFormRejected('form.legacy.layout_companions', ['block' => (string) $block->getNameInLayout(), 'class' => (string) $class]);
        }
    }
}
