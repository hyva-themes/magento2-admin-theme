<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Block\Widget\Button\SplitButton;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Layout\ProcessorFactory;

class ListingCompanions
{
    private const TOOLBAR = 'page.actions.toolbar';

    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly PreparedAdminAction $actions,
        private readonly AuthorizationInterface $authorization,
        private readonly PreparedHtml $html,
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    public function prepare(ThemeInterface $theme, string $component, array $siblings): ?array
    {
        if (count($siblings) === 1) {
            return ['replaced' => [$component], 'before' => [], 'after' => [], 'buttons' => []];
        }

        $xml = '<block name="' . self::TOOLBAR . '" class="Magento\Framework\View\Element\Template"/>'
            . '<container name="content">' . implode('', $siblings) . '</container>';
        $update = $this->updates->create(['theme' => $theme]);
        $update->addHandle('hyva_admin_grid_companions_' . hash('sha256', $xml));
        $update->addUpdate($xml);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);

        $result = ['replaced' => array_keys($siblings), 'before' => [], 'after' => [], 'buttons' => []];
        $region = 'before';
        $children = $layout->getChildNames('content');
        $mismatch = [...array_diff(array_keys($siblings), $children), ...array_diff($children, array_keys($siblings))];
        if ($mismatch) {
            $this->diagnostics->record('grid.companions.structure', ['component' => $component, 'block' => $mismatch[0]]);
            return null;
        }
        foreach ($children as $name) {
            if ($name === $component) {
                $region = 'after';
                continue;
            }

            $block = $layout->getBlock($name);
            if (!$block instanceof AbstractBlock) {
                $this->diagnostics->record('grid.companions.block', ['component' => $component, 'block' => $name]);
                return null;
            }

            $content = $this->html->normalise(trim($layout->renderElement($name)));
            if ($content === null) {
                $this->diagnostics->record('grid.companions.interactive_markup', [
                    'component' => $component, 'block' => $name, 'class' => $block::class,
                ]);
                return null;
            }
            if ($content['nodes']) {
                $result[$region][] = $content;
            }
        }

        foreach ($layout->getChildBlocks(self::TOOLBAR) as $block) {
            if (!$block instanceof ToolbarButton || !($item = $block->getButtonItem())
                || !($context = $block->getContext()) || !isset($siblings[$context->getNameInLayout()])
            ) {
                $this->diagnostics->record('grid.companions.toolbar_block', [
                    'component' => $component, 'block' => $block->getNameInLayout(), 'class' => $block::class,
                ]);
                return null;
            }
            if (!$context->canRender($item)) {
                continue;
            }
            $button = $this->button($item->getData());
            if ($button === null) {
                $this->diagnostics->record('grid.companions.toolbar_action', [
                    'component' => $component, 'block' => $context->getNameInLayout(), 'control' => $item->getId(),
                ]);
                return null;
            }
            if ($button) {
                $result['buttons'][] = $button;
            }
        }

        return $result;
    }

    private function button(array $data): ?array
    {
        $class = $data['class_name'] ?? Button::class;
        $label = $data['label'] ?? null;
        if (!in_array($class, [Button::class, SplitButton::class], true) || !$this->isLabel($label)
            || array_diff(array_keys($data), [
                'id', 'button_key', 'region', 'level', 'sort_order', 'class', 'class_name',
                'name', 'element_name', 'label', 'title', 'onclick', 'options',
            ])
        ) {
            return null;
        }

        $button = ['label' => $label, 'primary' => in_array('primary', preg_split('/\s+/', $data['class'] ?? ''), true)];
        if ($class === Button::class && !isset($data['options'])) {
            $link = $this->link($data);

            return $link ? $button + $link : $link;
        }
        if (isset($data['onclick']) || !is_array($data['options'] ?? null) || !$data['options']) {
            return null;
        }

        $options = [];
        foreach ($data['options'] as $option) {
            if (!is_array($option) || array_diff(array_keys($option), ['id', 'label', 'onclick', 'title'])) {
                return null;
            }
            $link = $this->link($option);
            if ($link === null) {
                return null;
            }
            if ($link) {
                $options[] = $link;
            }
        }

        return $options ? $button + ['options' => $options] : [];
    }

    private function link(array $data): ?array
    {
        $url = $this->actions->getNavigationUrl($data['onclick'] ?? null);
        $resource = $url !== null ? $this->actions->getResource($url, 'GET') : null;
        if ($resource === null || !$this->isLabel($data['label'] ?? null)) {
            return null;
        }

        return $this->authorization->isAllowed($resource) ? ['url' => $url, 'label' => $data['label']] : [];
    }

    private function isLabel(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }
}
