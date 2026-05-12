<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Form;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Customer\Controller\RegistryConstants;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\BlockInterface;
use Magento\Ui\Component\Layout\Tabs\TabInterface as UiTabInterface;
use Psr\Log\LoggerInterface;

/**
 * Renders `tab_overrides` and `content_blocks` for `FormRenderer`.
 *
 * `FormRenderer` carves the form into sections (fieldsets, htmlContent stubs,
 * content blocks). This renderer takes those sections plus a `tab_overrides`
 * map and folds in the rendered HTML for any tab the host project has
 * registered an override for. It also instantiates legacy PHP blocks
 * configured via `content_blocks` (e.g. conditions editors).
 *
 * The renderer is a Block so it has access to `getLayout()` (to instantiate
 * child blocks) and `getRequest()` (for placeholder substitution + registry
 * seeding), but it is **stateless from the caller's point of view**: every
 * input arrives as a method argument, never as block data. That keeps it
 * easy to compose and easy to test.
 *
 * The `current_customer_id` registry seeding inside `renderOverride()` is the
 * subtle bit: legacy customer-edit tab blocks (Cart, Orders, Newsletter\Grid,
 * Reviews) read that registry key in their `_prepareCollection()` rather than
 * from request params or block data. AJAX entry-points seed it via the
 * controller's `initCurrentCustomer()`; inline rendering bypasses the
 * controller, so we seed it ourselves and unwind on completion.
 *
 * Auto-tab-discovery (ADR-0002) extends this module by synthesising
 * `tab_overrides` entries on the fly from htmlContent children in the merged
 * UI config.
 */
class TabOverrideRenderer extends Template
{
    public function __construct(
        Context $context,
        private readonly LoggerInterface $logger,
        private readonly Registry $coreRegistry,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Take a section list (from `FormRenderer`) and a `tab_overrides` map and
     * return the section list with overrides applied. Sections matching an
     * override entry are mutated to `type: 'tab_override'` and carry the
     * rendered HTML. Sections without a matching override pass through.
     *
     * Override visibility wins: if the configured block reports `canShowTab()
     * === false` or `isHidden() === true`, the section keeps its original
     * shape so the tab nav doesn't collapse to a blank.
     *
     * Auto-derivation: sections that originated as htmlContent stubs (carry
     * `block_class`) and have no explicit `tab_overrides` entry get a
     * synthesised `{ type: 'block', block_class }` config and travel the
     * same `renderOverride()` codepath as hand-authored entries. Stubs whose
     * name appears in `$excludes` skip auto-derivation; empty `block_class`
     * values pass through untouched.
     *
     * @param  list<array> $sections
     * @param  array<string, array<string, mixed>> $tabOverrides
     * @param  list<string> $excludes Stub names opted out of auto-derivation.
     * @return list<array>
     */
    public function applyOverridesToSections(array $sections, array $tabOverrides, array $excludes = []): array
    {
        $excludeMap = [];
        foreach ($excludes as $excluded) {
            if (is_string($excluded) && $excluded !== '') {
                $excludeMap[$excluded] = true;
            }
        }

        foreach ($sections as $idx => $section) {
            $name = (string) ($section['name'] ?? '');
            if ($name === '') {
                continue;
            }

            if ((string) ($section['type'] ?? '') === 'tab_override') {
                continue;
            }

            $overrideConfig = $tabOverrides[$name] ?? null;
            if (!is_array($overrideConfig)) {
                if (isset($excludeMap[$name])) {
                    continue;
                }
                $blockClass = (string) ($section['block_class'] ?? '');
                if ($blockClass === '') {
                    continue;
                }
                $overrideConfig = ['type' => 'block', 'block_class' => $blockClass];
            }

            $override = $this->renderOverride($name, $overrideConfig);
            if (!$override['visible'] || trim($override['html']) === '') {
                continue;
            }

            $section['type'] = 'tab_override';
            $section['visible'] = $override['visible'];
            $section['html'] = $override['html'];
            $section['column'] = (string) ($overrideConfig['column'] ?? ($section['column'] ?? 'main'));
            $section['sortOrder'] = (int) ($overrideConfig['sort_order'] ?? ($section['sortOrder'] ?? 0));
            if (isset($overrideConfig['label']) && is_string($overrideConfig['label']) && trim($overrideConfig['label']) !== '') {
                $section['label'] = (string) $overrideConfig['label'];
            }

            $sections[$idx] = $section;
        }

        return $sections;
    }

    /**
     * Render the `content_blocks` layout argument into a section list.
     * Each entry instantiates a legacy block (or pulls a layout-registered
     * child) and emits a section that the tabs/columns layout can consume.
     *
     * @param  array<string, array<string, mixed>> $contentBlocksConfig
     * @return list<array{type: string, name: string, label: string, sortOrder: int, collapsible: bool, opened: bool, visible: bool, column: string, html: string}>
     */
    public function renderContentBlocks(array $contentBlocksConfig): array
    {
        $blocks = [];
        foreach ($contentBlocksConfig as $name => $config) {
            if (!is_array($config)) {
                continue;
            }
            $html = $this->renderContentBlock((string) $name, $config);

            $blocks[] = [
                'type'        => 'content_block',
                'name'        => (string) $name,
                'label'       => (string) ($config['label'] ?? ''),
                'sortOrder'   => (int) ($config['sort_order'] ?? 0),
                'collapsible' => (bool) ($config['collapsible'] ?? true),
                'opened'      => (bool) ($config['opened'] ?? true),
                'visible'     => $html !== '',
                'column'      => (string) ($config['column'] ?? 'main'),
                'html'        => $html,
            ];
        }

        usort($blocks, static fn (array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);
        return $blocks;
    }

    /**
     * Render a configured `tab_overrides` entry. Dispatches on `type`:
     *
     *   - `type: "listing"` → render via Hyvä `ListGrid` (UI component).
     *   - `type: "block"` (default) → instantiate the configured legacy block,
     *     apply optional template / data / children, render `toHtml()`.
     *
     * Block-shape entries support `{paramName}` placeholders inside `data`
     * and `arguments` values (e.g. `customer_id={id}`); the registry is
     * seeded with `current_customer_id` from the request so legacy tab
     * blocks that read it in `_prepareCollection()` see the right scope.
     *
     * @param  array<string, mixed> $config
     * @return array{visible: bool, html: string}
     */
    protected function renderOverride(string $tabName, array $config): array
    {
        $type = (string) ($config['type'] ?? 'block');
        if ($type === 'listing') {
            return $this->renderOverrideListing($config);
        }

        $blockClass = (string) ($config['block_class'] ?? '');
        if ($blockClass === '') {
            return ['visible' => false, 'html' => ''];
        }

        $registryRestorer = $this->seedCurrentCustomerRegistry();

        try {
            $block = $this->getLayout()->createBlock($blockClass);
            if ($block === false || $block === null) {
                return ['visible' => false, 'html' => ''];
            }

            if ($block instanceof UiTabInterface && !$block->canShowTab()) {
                return ['visible' => false, 'html' => ''];
            }
            $isHiddenMethod = 'isHidden';
            $isHidden = method_exists($block, $isHiddenMethod) ? (bool) $block->{$isHiddenMethod}() : false;
            if ($isHidden) {
                return ['visible' => false, 'html' => ''];
            }

            $template = (string) ($config['template'] ?? '');
            $setTemplateMethod = 'setTemplate';
            if ($template !== '' && is_callable([$block, $setTemplateMethod])) {
                $block->{$setTemplateMethod}($template);
            }
            $this->applyHandlerData($block, $config);

            $children = (array) ($config['children'] ?? []);
            foreach ($children as $alias => $childConfig) {
                if (!is_array($childConfig)) {
                    continue;
                }
                $childClass = (string) ($childConfig['block_class'] ?? '');
                if ($childClass === '') {
                    continue;
                }
                $childBlockInstance = $this->getLayout()->createBlock($childClass);
                if ($childBlockInstance === false || $childBlockInstance === null) {
                    continue;
                }
                if (!empty($childConfig['template']) && is_callable([$childBlockInstance, $setTemplateMethod])) {
                    $childBlockInstance->{$setTemplateMethod}((string) $childConfig['template']);
                }
                $this->applyHandlerData($childBlockInstance, $childConfig);
                $setChildMethod = 'setChild';
                if (is_callable([$block, $setChildMethod])) {
                    $block->{$setChildMethod}((string) $alias, $childBlockInstance);
                }
            }

            $html = (string) $block->toHtml();
            return ['visible' => $html !== '', 'html' => $html];
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva form tab override render failed: ' . $e->getMessage(),
                ['tab' => $tabName, 'class' => $blockClass, 'exception' => $e]
            );
        } finally {
            $registryRestorer();
        }

        return ['visible' => false, 'html' => ''];
    }

    /**
     * Render a `tab_overrides` entry of `type: "listing"` via `ListGrid`,
     * scoped to the current entity through `request_params`.
     *
     * @param  array<string, mixed> $config
     * @return array{visible: bool, html: string}
     */
    private function renderOverrideListing(array $config): array
    {
        $namespace = (string) ($config['namespace'] ?? '');
        if ($namespace === '') {
            return ['visible' => false, 'html' => ''];
        }

        $registryRestorer = $this->seedCurrentCustomerRegistry();
        try {
            $block = $this->getLayout()->createBlock(
                \Hyva\AdminThemeNext\Block\Adminhtml\Grid\ListGrid::class
            );
            if ($block === false || $block === null) {
                return ['visible' => false, 'html' => ''];
            }

            $setDataMethod = 'setData';
            if (is_callable([$block, $setDataMethod])) {
                $block->{$setDataMethod}('namespace', $namespace);
                if (isset($config['request_params']) && is_array($config['request_params'])) {
                    $block->{$setDataMethod}('request_params', $config['request_params']);
                }
            }

            $setTemplateMethod = 'setTemplate';
            if (is_callable([$block, $setTemplateMethod])) {
                $block->{$setTemplateMethod}('Magento_Ui::listing/grid.phtml');
            }

            $html = (string) $block->toHtml();
            return ['visible' => trim($html) !== '', 'html' => $html];
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva tab_override listing render failed: ' . $e->getMessage(),
                ['namespace' => $namespace, 'exception' => $e]
            );
        } finally {
            $registryRestorer();
        }

        return ['visible' => false, 'html' => ''];
    }

    /**
     * Render a single content block via programmatic creation (preferred over
     * layout child lookup, because the Hyvä handle-prefix duplication can
     * cause block-name collisions when both `default` and `hyva_default`
     * register the same alias).
     *
     * @param array<string, mixed> $config
     */
    private function renderContentBlock(string $name, array $config): string
    {
        $blockClass = (string) ($config['block_class'] ?? '');
        $template = (string) ($config['template'] ?? '');
        $childName = (string) ($config['child_name'] ?? $name);
        $children = (array) ($config['children'] ?? []);

        try {
            if ($blockClass !== '') {
                $block = $this->getLayout()->createBlock($blockClass);
                $setTemplateMethod = 'setTemplate';
                if ($template !== '' && is_callable([$block, $setTemplateMethod])) {
                    $block->{$setTemplateMethod}($template);
                }
                $this->applyHandlerData($block, $config);
                foreach ($children as $alias => $childConfig) {
                    if (!is_array($childConfig)) {
                        continue;
                    }
                    $childClass = (string) ($childConfig['block_class'] ?? '');
                    if ($childClass === '') {
                        continue;
                    }
                    $childBlockInstance = $this->getLayout()->createBlock($childClass);
                    if (!empty($childConfig['template']) && is_callable([$childBlockInstance, $setTemplateMethod])) {
                        $childBlockInstance->{$setTemplateMethod}((string) $childConfig['template']);
                    }
                    $setChildMethod = 'setChild';
                    if (is_callable([$block, $setChildMethod])) {
                        $block->{$setChildMethod}((string) $alias, $childBlockInstance);
                    }
                }
                return (string) $block->toHtml();
            }

            $childBlock = $this->getChildBlock($childName);
            if ($childBlock) {
                return (string) $childBlock->toHtml();
            }
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva form content block render failed: ' . $e->getMessage(),
                ['block' => $name, 'class' => $blockClass, 'exception' => $e]
            );
        }

        return '';
    }

    /**
     * Apply a `tab_overrides` entry's `data` / `arguments` config to a block
     * via `setData()`, resolving `{paramName}` placeholders against the
     * current request first so config can carry shapes like
     * `customer_id={id}`. Used at both the top level and for `children`
     * entries.
     *
     * @param array<string, mixed> $config
     */
    private function applyHandlerData(BlockInterface $block, array $config): void
    {
        $merged = [];
        if (is_array($config['data'] ?? null)) {
            $merged = array_replace($merged, $config['data']);
        }
        if (is_array($config['arguments'] ?? null)) {
            $merged = array_replace($merged, $config['arguments']);
        }
        if ($merged === []) {
            return;
        }
        foreach ($merged as $argKey => $argValue) {
            if (!is_string($argKey) || $argKey === '') {
                continue;
            }
            if (is_string($argValue) && strpos($argValue, '{') !== false) {
                $argValue = $this->substituteHandlerPlaceholders($argValue);
            }
            if (is_callable([$block, 'setData'])) {
                $block->setData($argKey, $argValue);
            }
        }
    }

    /**
     * Resolve `{paramName}` placeholders in handler-config values against the
     * current HTTP request (mirrors `ListGrid::substituteRequestPlaceholders()`).
     */
    private function substituteHandlerPlaceholders(string $template): string
    {
        if ($template === '' || strpos($template, '{') === false) {
            return $template;
        }
        $request = $this->getRequest();
        $result = preg_replace_callback(
            '/\{([A-Za-z0-9_]+)\}/',
            static function (array $m) use ($request): string {
                $value = $request->getParam($m[1]);
                return $value === null ? '' : (string) $value;
            },
            $template
        );
        return is_string($result) ? $result : $template;
    }

    /**
     * Seed `current_customer_id` in the core registry from the current
     * request's `id` param when not already registered. Returns a closure
     * that restores the prior registry state — call it on completion via a
     * `finally` block so the value never leaks across renders.
     *
     * @return callable(): void
     */
    private function seedCurrentCustomerRegistry(): callable
    {
        $customerIdParam = $this->getRequest()->getParam('id');
        if ($customerIdParam === null || $customerIdParam === '') {
            return static function (): void {
            };
        }
        if (!class_exists(RegistryConstants::class)) {
            return static function (): void {
            };
        }
        $key = RegistryConstants::CURRENT_CUSTOMER_ID;
        if ($this->coreRegistry->registry($key) !== null) {
            return static function (): void {
            };
        }
        $this->coreRegistry->register($key, (int) $customerIdParam);
        $registry = $this->coreRegistry;
        return static function () use ($registry, $key): void {
            $registry->unregister($key);
        };
    }
}
