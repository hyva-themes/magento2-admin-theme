<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Massaction\Extended;
use Magento\Backend\Block\Widget\Grid\Massaction\Item;
use Magento\Backend\Block\Widget\Grid\Massaction\Item\Additional\DefaultAdditional;
use Magento\Framework\Data\Form\Element\Select;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;

class LegacyMassActions
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly array $grids = []
    ) {
    }

    public function prepare(Grid $grid): ?array
    {
        $block = $grid->getMassactionBlock();
        if (!$block || ($block instanceof Extended && !$block->getItems())) {
            return [];
        }

        $declared = $this->grids[$grid->getNameInLayout()] ?? null;
        $class = $declared['block'] ?? Grid\Massaction::class;
        $idField = $block instanceof Extended ? $grid->getMassactionIdField() : $block->getMassactionIdField();
        if (!$declared || !in_array($block::class, [$class, $class . '\\Interceptor'], true)
            || $block->getTemplate() !== ($declared['template'] ?? 'Magento_Backend::widget/grid/massaction.phtml')
            || $block->getFormFieldName() !== $declared['field']
            || $idField !== ($declared['index'] ?? $declared['id'])
            || $grid->getLayout()->getChildNames($block->getNameInLayout())
        ) {
            return null;
        }

        $actions = [];
        $currentAction = $grid->getRequest()->getActionName();
        foreach ($block->getItems() as $key => $item) {
            $action = $declared['actions'][$key] ?? null;
            if (!$action) {
                return null;
            }
            $params = $action['params'] ?? [];
            if (isset($action['returnActions'])) {
                if (!in_array($currentAction, $action['returnActions'], true)) {
                    return null;
                }
                $params['ret'] = $currentAction;
            }
            $url = $block->getUrl($action['route'], $params);
            $label = $item->getLabel();
            $message = $item->getConfirm();
            if ($item->getData('url') !== $url
                || array_diff(array_keys($item->getData()), ['id', 'label', 'url', 'selected', 'confirm', 'visible'])
                || !$this->isText($label) || ($message !== null && !$this->isText($message))
            ) {
                return null;
            }
            $option = $this->additionalOption($item, $action['option'] ?? null);
            if ($option === null) {
                return null;
            }
            $alternate = $action['resourcesByAction'][$currentAction] ?? null;
            if ($this->authorization->isAllowed($action['resource'])
                || ($alternate !== null && $this->authorization->isAllowed($alternate))
            ) {
                $actions[$key] = ['url' => $url, 'label' => $label, 'message' => $message, 'option' => $option];
            }
        }

        return $actions ? [
            'id' => $declared['id'],
            'field' => $declared['field'],
            'actions' => $actions,
            'selectAll' => (bool) $block->getUseSelectAll(),
        ] : [];
    }

    private function additionalOption(object $item, ?string $name): ?array
    {
        $block = $item instanceof Item ? $item->getAdditionalActionBlock() : null;
        if ($name === null) {
            return $block ? null : [];
        }
        if (!$block instanceof DefaultAdditional
            || !in_array($block::class, [DefaultAdditional::class, DefaultAdditional::class . '\\Interceptor'], true)
        ) {
            return null;
        }
        $elements = iterator_to_array($block->getForm()->getElements());
        $field = reset($elements);
        if (count($elements) !== 1 || !$field instanceof Select || $field->getName() !== $name
            || !$this->isText($field->getLabel())
        ) {
            return null;
        }
        $options = [];
        foreach ($field->getValues() as $entry) {
            if (!is_array($entry) || array_diff_key($entry, ['label' => true, 'value' => true])
                || !is_scalar($entry['value'] ?? null) || !$this->isText($entry['label'] ?? null)
            ) {
                return null;
            }
            $options[] = ['value' => (string) $entry['value'], 'label' => (string) $entry['label']];
        }

        return $options ? ['name' => $name, 'label' => (string) $field->getLabel(), 'values' => $options] : null;
    }

    private function isText(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }
}
