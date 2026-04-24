<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Plugin\Framework\View\Layout\Generator;

use Hyva\AdminThemeNext\Block\Adminhtml\Form\FormRenderer;
use Hyva\AdminThemeNext\Service\CurrentTheme;
use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Layout\Generator\Block as BlockGenerator;
use Magento\Framework\View\Layout\Generator\Context as GeneratorContext;
use Magento\Framework\View\Layout\Reader\Context as ReaderContext;

/**
 * Swap scheduled `<uiComponent name="*_form"/>` elements to FormRenderer blocks
 * before the Block generator runs, so any admin page rendering a form UI
 * component automatically goes through the Hyva pipeline when this theme is
 * active. Existing layout arguments and attributes (e.g. from a
 * `<referenceBlock name="customer_form">` override) are preserved.
 *
 * The mapping array is open for future `_listing` → ListGrid wiring.
 */
class AutoUiComponentPlugin
{
    /** @var array<string, array{class: string, template: string}> */
    private array $mappings;

    /**
     * @param array<string, array{class: string, template: string}> $mappings
     */
    public function __construct(
        private readonly CurrentTheme $currentTheme,
        array $mappings = []
    ) {
        $this->mappings = $mappings !== [] ? $mappings : [
            '_form' => [
                'class'    => FormRenderer::class,
                'template' => 'Magento_Ui::form/edit.phtml',
            ],
        ];
    }

    public function beforeProcess(
        BlockGenerator $subject,
        ReaderContext $readerContext,
        GeneratorContext $generatorContext
    ): array {
        if (!$this->currentTheme->isHyvaAdminTheme()) {
            return [$readerContext, $generatorContext];
        }

        $scheduled = $readerContext->getScheduledStructure();
        foreach ($scheduled->getElements() as $name => $element) {
            [$type, $data] = $element;
            if ($type !== Element::TYPE_UI_COMPONENT) {
                continue;
            }
            $mapping = $this->matchMapping($name);
            if ($mapping === null) {
                continue;
            }
            $scheduled->setElement($name, [
                Element::TYPE_BLOCK,
                $this->mergeBlockData($name, $data, $mapping),
            ]);
        }

        return [$readerContext, $generatorContext];
    }

    /**
     * @return array{class: string, template: string}|null
     */
    private function matchMapping(string $name): ?array
    {
        foreach ($this->mappings as $suffix => $mapping) {
            if (str_ends_with($name, $suffix)) {
                return $mapping;
            }
        }
        return null;
    }

    /**
     * @param array{attributes?: array<string, mixed>, arguments?: array<string, mixed>, actions?: array<int, mixed>} $existing
     * @param array{class: string, template: string} $mapping
     * @return array{attributes: array<string, mixed>, arguments: array<string, mixed>, actions: array<int, mixed>}
     */
    private function mergeBlockData(string $name, array $existing, array $mapping): array
    {
        $attributes = $existing['attributes'] ?? [];
        if (empty($attributes['class'])) {
            $attributes['class'] = $mapping['class'];
        }
        if (empty($attributes['template'])) {
            $attributes['template'] = $mapping['template'];
        }
        $attributes += [
            'group'                => '',
            'ttl'                  => '',
            'display'              => '',
            'aclResource'          => '',
            'visibilityConditions' => [],
        ];

        $arguments = $existing['arguments'] ?? [];
        if (!array_key_exists('namespace', $arguments)) {
            $arguments['namespace'] = $name;
        }

        return [
            'attributes' => $attributes,
            'arguments'  => $arguments,
            'actions'    => $existing['actions'] ?? [],
        ];
    }
}
