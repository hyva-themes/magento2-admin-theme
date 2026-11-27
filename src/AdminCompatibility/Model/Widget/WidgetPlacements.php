<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Widget;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Magento\Framework\App\State;
use Magento\Framework\View\Element\Html\Select;
use Magento\Framework\View\LayoutInterface;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Chooser\Container;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Chooser\DesignAbstraction;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Chooser\Layout as LayoutChooser;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Tab\Main\Layout;
use Magento\Widget\Model\Widget\Instance;

class WidgetPlacements
{
    public function __construct(private readonly LegacyFields $fields, private readonly State $state)
    {
    }

    public function prepare(Layout $block, Instance $widget, ?array $draft = null): ?array
    {
        $layout = $block->getLayout();
        $kinds = [
            'all_pages' => ['label' => __('All Pages'), 'handle' => Instance::DEFAULT_LAYOUT_HANDLE],
            'pages' => ['label' => __('Specified Page'), 'options' => $this->chooserOptions($layout, $widget, LayoutChooser::class)],
            'page_layouts' => [
                'label' => __('Page Layouts'), 'options' => $this->chooserOptions($layout, $widget, DesignAbstraction::class),
            ],
        ];
        foreach ($block->getDisplayOnContainers() as $kind) {
            $source = $kind['code'] ?? '';
            if (!in_array($source, ['products', 'categories'], true)) {
                return null;
            }
            $label = match ($kind['name']) {
                'anchor_categories' => __('Anchor Categories'),
                'notanchor_categories' => __('Non-Anchor Categories'),
                'all_products' => __('All Product Types'),
                default => __('%1 Products', ucfirst($kind['product_type_id'])),
            };
            $kinds[$kind['name']] = [
                'label' => $label, 'handle' => $kind['layout_handle'], 'source' => $source,
                'product_type_id' => (string) $kind['product_type_id'], 'is_anchor_only' => (string) $kind['is_anchor_only'],
            ];
        }
        if (array_filter($kinds, static fn (array $kind): bool => array_key_exists('options', $kind) && $kind['options'] === null)) {
            return null;
        }

        $rows = [];
        $containers = [];
        $groups = (array) $widget->getPageGroups();
        if ($draft !== null && ($groups = $this->restoreGroups($draft, $groups, $kinds)) === null) {
            return null;
        }
        foreach ($groups as $group) {
            $code = $group['page_group'];
            $handle = (string) $group['layout_handle'];
            $container = (string) $group['block_reference'];
            $template = (string) $group['page_template'];
            $kind = $kinds[$code] ?? null;
            $mode = $group['page_for'];
            $entities = (string) $group['entities'];
            if (!$kind || !$this->supportsTarget($kind, $mode, $entities)
                || (isset($kind['handle']) ? $kind['handle'] !== $handle : !$this->hasOption($kind['options'], $handle))
            ) {
                return null;
            }
            if (!isset($containers[$handle])) {
                $containers[$handle] = $this->containerOptions($layout, $widget, $handle);
            }
            $options = $containers[$handle];
            $templates = $this->fields->options($widget->getWidgetSupportedTemplatesByContainer($container));
            if ($options === null || $templates === null || !$this->hasOption($options, $container)
                || ($template !== '' && !$this->hasOption($templates, $template)) || ($template === '' && $templates)
            ) {
                return null;
            }
            $rows[] = [
                'id' => (string) $group['page_id'], 'kind' => $code, 'handle' => $handle, 'block' => $container,
                'template' => $template, 'containers' => $options, 'templates' => $templates, 'for' => $mode,
                'entities' => $entities,
            ];
        }

        return [
            'kinds' => $kinds, 'rows' => $rows,
            'containerUrl' => $block->getBlockChooserUrl(), 'templateUrl' => $block->getTemplateChooserUrl(),
            'targetUrls' => ['products' => $block->getProductsChooserUrl(), 'categories' => $block->getCategoriesChooserUrl()],
            'targetParameter' => EntityChoices::REQUEST_PARAM,
        ];
    }

    private function restoreGroups(array $draft, array $saved, array $kinds): ?array
    {
        $ids = array_fill_keys(array_column($saved, 'page_id'), true);
        $groups = [];
        foreach ($draft as $row) {
            $code = is_array($row) ? ($row['page_group'] ?? null) : null;
            $placement = is_string($code) && isset($kinds[$code]) ? ($row[$code] ?? null) : null;
            if (!is_array($placement) || array_filter($placement, static fn ($value): bool => !is_string($value))) {
                return null;
            }
            $id = $placement['page_id'] ?? '';
            if ($id !== '' && !isset($ids[$id])) {
                return null;
            }
            unset($ids[$id]);
            $groups[] = [
                'page_id' => $id,
                'page_group' => $code,
                'layout_handle' => $placement['layout_handle'] ?? '',
                'block_reference' => $placement['block'] ?? '',
                'page_template' => $placement['template'] ?? '',
                'page_for' => $placement['for'] ?? '',
                'entities' => $placement['entities'] ?? '',
            ];
        }

        return $groups;
    }

    private function supportsTarget(array $kind, string $mode, string $entities): bool
    {
        if ($mode === 'all') {
            return $entities === '';
        }
        return $mode === Instance::SPECIFIC_ENTITIES && isset($kind['source'])
            && (bool) preg_match('/\A[1-9][0-9]{0,9}(?:,[1-9][0-9]{0,9})*\z/', $entities);
    }

    private function chooserOptions(LayoutInterface $layout, Instance $widget, string $class): ?array
    {
        $chooser = $layout->createBlock($class);
        if (!in_array($chooser::class, [$class, $class . '\\Interceptor'], true)) {
            return null;
        }
        $chooser->setName('layout_handle')->setArea($widget->getArea())->setTheme($widget->getThemeId())->toHtml();

        return $this->selectOptions($chooser);
    }

    private function containerOptions(LayoutInterface $layout, Instance $widget, string $handle): ?array
    {
        $chooser = $layout->createBlock(Container::class);
        if (!in_array($chooser::class, [Container::class, Container::class . '\\Interceptor'], true)) {
            return null;
        }
        $chooser->setArea($widget->getArea())->setTheme($widget->getThemeId())->setLayoutHandle($handle)
            ->setAllowedContainers($widget->getWidgetSupportedContainers());
        $this->state->emulateAreaCode('frontend', $chooser->toHtml(...));

        return $this->selectOptions($chooser);
    }

    private function selectOptions(Select $chooser): ?array
    {
        $options = $chooser->getOptions();
        foreach ($options as &$option) {
            if (!empty($option['params'])) {
                return null;
            }
            unset($option['params']);
        }
        unset($option);

        return $this->fields->options($options);
    }

    private function hasOption(array $options, string $value): bool
    {
        foreach ($options as $option) {
            $optionValue = $option['value'];
            if ($value !== '' && (is_array($optionValue) ? $this->hasOption($optionValue, $value) : (string) $optionValue === $value)) {
                return true;
            }
        }

        return false;
    }
}
