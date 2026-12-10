<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Block\Widget;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Massaction\Additional;
use Magento\Backend\Block\Widget\Grid\Massaction\Extended;
use Magento\Backend\Block\Widget\Grid\Massaction\Item;
use Magento\Backend\Block\Widget\Grid\Massaction\Item\Additional\DefaultAdditional;
use Magento\Framework\Data\Form\AbstractForm;
use Magento\Framework\Data\Form\Element\Select;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;

/**
 * Translates a legacy grid's mass actions.
 *
 * A grid declared in `grids` keeps its declared routes and resources. Any other grid that uses Magento's stock mass
 * action block is read from the block itself: each action must post to a signed admin URL whose controller declares
 * its resource, and an action's extra choice must be a single select in Magento's stock additional form.
 */
class LegacyMassActions
{
    private const ITEM_DATA = ['id', 'label', 'url', 'selected', 'confirm', 'visible'];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly PreparedAdminAction $actions,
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
        if ($declared === null) {
            return $this->derive($grid, $block);
        }
        $class = $declared['block'] ?? Grid\Massaction::class;
        $idField = $block instanceof Extended ? $grid->getMassactionIdField() : $block->getMassactionIdField();
        if (!in_array($block::class, [$class, $class . '\\Interceptor'], true)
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
                || array_diff(array_keys($item->getData()), self::ITEM_DATA)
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

    private function derive(Grid $grid, Widget $block): ?array
    {
        $extended = $block instanceof Extended;
        $class = $extended ? Extended::class : Grid\Massaction::class;
        $template = $extended
            ? 'Magento_Backend::widget/grid/massaction_extended.phtml' : 'Magento_Backend::widget/grid/massaction.phtml';
        $field = $block->getFormFieldName();
        $index = $extended ? $grid->getMassactionIdField() : $block->getMassactionIdField();
        if (!in_array($block::class, [$class, $class . '\\Interceptor'], true) || $block->getTemplate() !== $template
            || !is_string($field) || !preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $field)
            || !is_string($index) || !preg_match('/\A(?:[a-zA-Z_]\w*\.)?([a-zA-Z_]\w*)\z/', $index, $match)
        ) {
            return null;
        }

        $layout = $grid->getLayout();
        $forms = [];
        foreach ($layout->getChildNames($block->getNameInLayout()) as $child) {
            $forms[(string) $layout->getElementAlias($child)] = $child;
        }
        $actions = [];
        foreach ($block->getItems() as $key => $item) {
            $data = $item->getData();
            // Magento builds the URL before rendering and ignores the declared parameters.
            $allowed = [...self::ITEM_DATA, 'params', ...($extended ? [] : ['block_name'])];
            $url = $item->getData('url');
            $label = $item->getLabel();
            $message = $item->getConfirm();
            $resource = is_string($url) ? $this->actions->getResource($url, 'POST') : null;
            if ($resource === null || array_diff(array_keys($data), $allowed)
                || !$this->isText($label) || ($message !== null && !$this->isText($message))
            ) {
                return null;
            }
            $form = (string) $item->getData('block_name');
            if ($form !== '') {
                $option = isset($forms[$form]) ? $this->formOption($layout->getBlock($forms[$form])) : null;
                unset($forms[$form]);
            } else {
                $option = $this->additionalOption($item, $this->additionalName($item));
            }
            if ($option === null) {
                return null;
            }
            if ($this->authorization->isAllowed($resource)) {
                $actions[$key] = ['url' => $url, 'label' => $label, 'message' => $message, 'option' => $option];
            }
        }
        // A child that no action uses would still render in Magento's mass action bar.
        if ($forms) {
            return null;
        }

        return $actions ? [
            'id' => $match[1],
            'field' => $field,
            'actions' => $actions,
            'selectAll' => (bool) $block->getUseSelectAll(),
        ] : [];
    }

    private function additionalName(object $item): ?string
    {
        $block = $item instanceof Item ? $item->getAdditionalActionBlock() : null;
        if (!$block instanceof DefaultAdditional) {
            return null;
        }
        $elements = iterator_to_array($block->getForm()->getElements());
        $field = reset($elements);

        return $field instanceof Select && is_string($field->getName()) ? $field->getName() : null;
    }

    private function formOption(mixed $block): ?array
    {
        if (!$block instanceof Additional
            || !in_array($block::class, [Additional::class, Additional::class . '\\Interceptor'], true)
        ) {
            return null;
        }
        // Magento prepares the form when it renders the block; reading it earlier is not supported.
        $block->toHtml();
        $form = $block->getForm();
        $elements = $form instanceof AbstractForm ? iterator_to_array($form->getElements()) : [];
        $field = reset($elements);

        return count($elements) === 1 && $field instanceof Select && is_string($field->getName())
            ? $this->selectOption($field, $field->getName()) : null;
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
        if (count($elements) !== 1 || !$field instanceof Select) {
            return null;
        }

        return $this->selectOption($field, $name);
    }

    private function selectOption(Select $field, string $name): ?array
    {
        if ($field->getName() !== $name || !$this->isText($field->getLabel())) {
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
