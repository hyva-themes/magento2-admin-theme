<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Ui\LayoutPresentation;
use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Widget\Button\Item;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Container as WidgetContainer;
use Magento\Backend\Block\Widget\Form as WidgetForm;
use Magento\Backend\Block\Widget\Form\Container;
use Magento\Backend\Block\Widget\Form\Element\Dependence;
use Magento\Backend\Block\Widget\Tab\TabInterface;
use Magento\Backend\Block\Widget\Tabs;
use Magento\Backend\Model\Session as BackendSession;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\DataObject;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Rule\Model\AbstractModel as RuleModel;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use SimpleXMLElement;

/**
 * Discovers a stock Magento PHP form page and prepares it for the native form template.
 *
 * The stock shape is a Widget\Form\Container in `content` whose `form` child is a Widget\Form building a
 * Magento\Framework\Data\Form in _prepareForm(), optionally with a Widget\Tabs in `left` whose tabs are each such a
 * form block. The native form posts the original field names and values to the original action. Anything else keeps
 * the original page with a `form.legacy.*` reason.
 */
class DiscoveredLegacyForm
{
    public const HANDLE = 'hyva_admin_discovered_legacy_form';
    public const ELEMENT = 'hyva.admin.discovered.form';
    private const CONTAINER_TEMPLATE = 'Magento_Backend::widget/form/container.phtml';
    private const FORM_TEMPLATE = 'Magento_Backend::widget/form.phtml';
    private const TABS_TEMPLATE = 'Magento_Backend::widget/tabs.phtml';
    private const PAGE_LAYOUTS = ['admin-1column', 'admin-2columns-left'];
    private const RENDERING = ['toHtml', '_toHtml', '_afterToHtml', 'getTemplate', 'fetchView'];
    private const RULE_MODEL = RuleModel::class;

    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly HyvaHandles $handles,
        private readonly LegacyFormElements $elements,
        private readonly LegacyFormButtons $buttons,
        private readonly LegacyFormExtensions $extensions,
        private readonly PreparedAdminAction $actions,
        private readonly AuthorizationInterface $authorization,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly ProviderDraft $providerDraft,
        private readonly BackendSession $session,
        private readonly LoggerInterface $logger,
        private readonly LayoutPresentation $layoutPresentation,
        private readonly Registry $registry,
        private readonly ?LegacyFormDependence $dependence = null,
        private readonly ?LegacyGridTabs $gridTabs = null
    ) {
    }

    /**
     * Whether the page's layout, or a declaration for its action, names a form container.
     */
    public function recognises(string $action, SimpleXMLElement $xml): bool
    {
        if ($this->extensions->page($action) !== null) {
            return true;
        }
        foreach ($xml->xpath('.//block[@class]') as $node) {
            if (is_a(ltrim((string) $node['class'], '\\'), Container::class, true)) {
                return true;
            }
        }
        return false;
    }

    public function prepare(string $action, ThemeInterface $theme, Http $request, SimpleXMLElement $xml, ?string $pageLayout): ?array
    {
        if (!$request->isGet() || $request->isAjax() || $request->getParam('isAjax')) {
            return null;
        }
        $session = $this->sessionData();
        $ruleForms = $this->ruleForms();
        $registered = $this->registryKeys();
        try {
            return $this->providerDraft->prepare(fn (): array => $this->translate($action, $theme, $xml, $pageLayout));
        } catch (LegacyFormRejected $rejection) {
            $this->diagnostics->record($rejection->reason, ['handle' => $action] + $rejection->context);
        } catch (\Throwable $error) {
            $this->diagnostics->record('form.legacy.preparation_failed', ['handle' => $action]);
            $this->logger->debug('Cannot translate the PHP form of ' . $action, ['exception' => $error]);
        } finally {
            $this->restoreRuleForms($ruleForms);
        }
        // Magento's form blocks can consume input a rejected save left in the session; the original page needs it.
        $this->restoreSessionData($session);
        // A container that registers its record while it is built (scheduled import and export) registers it again on
        // the original page, which Magento's registry refuses.
        foreach (array_diff($this->registryKeys(), $registered) as $key) {
            $this->registry->unregister($key);
        }
        return null;
    }

    /** @return string[] */
    private function registryKeys(): array
    {
        $entries = (new ReflectionClass(Registry::class))->getProperty('_registry')->getValue($this->registry);
        return is_array($entries) ? array_map('strval', array_keys($entries)) : [];
    }

    /**
     * @throws LegacyFormRejected
     */
    private function translate(string $action, ThemeInterface $theme, SimpleXMLElement $xml, ?string $pageLayout): array
    {
        $regions = $this->regions($action, $xml);
        $declared = $this->extensions->page($action);
        if ($regions['content'] === null && $declared === null) {
            throw new LegacyFormRejected('form.legacy.container');
        }
        $left = $regions['left'] ?? null;
        if ($pageLayout !== null && $pageLayout !== '' && !in_array($pageLayout, self::PAGE_LAYOUTS, true)) {
            throw new LegacyFormRejected('form.legacy.layout', ['layout' => $pageLayout]);
        }
        $pageLayout = ($left !== null || ($declared['left'] ?? null) !== null) ? 'admin-2columns-left' : ($pageLayout ?: 'admin-1column');

        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_prepare_legacy_form']);
        $update->load([$pageLayout, 'default', $action, ...$this->handles->for([$action], $action)]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $companions = $this->companionBlocks($layout, $regions['companions']);

        if ($regions['content'] !== null) {
            [$containerName, $containerClass] = $regions['content'];
            $container = $layout->getBlock($containerName);
            $tabs = $left !== null ? $layout->getBlock($left[0]) : null;
            if ($left !== null && (!$tabs instanceof Tabs || $this->elements->className($tabs) !== $left[1])) {
                throw new LegacyFormRejected('form.legacy.tabs', ['block' => $left[0]]);
            }
        } else {
            $container = $layout->createBlock($declared['content']);
            $layout->setChild('content', $container->getNameInLayout(), '');
            $containerClass = $declared['content'];
            $tabs = null;
            if ($declared['left'] !== null) {
                $tabs = $layout->createBlock($declared['left']);
                $layout->setChild('left', $tabs->getNameInLayout(), '');
            }
        }
        if (!$container instanceof Container || $this->elements->className($container) !== $containerClass) {
            throw new LegacyFormRejected('form.legacy.container', ['class' => $containerClass]);
        }
        if ($this->extensions->usesOriginal($action, $containerClass)) {
            throw new LegacyFormRejected('form.legacy.original_requested', ['class' => $containerClass]);
        }
        $this->checkContainer($layout, $container);

        $formBlock = $container->getChildBlock('form');
        $this->checkFormBlock($layout, $formBlock, 'form.legacy.form');
        $formBlock->setData('action', $container->getSaveUrl());
        $formBlock->toHtml();
        $form = $this->checkPreparedForm($layout, $formBlock, true);
        $formId = (string) $form->getId();
        $formAction = (string) $form->getAction();

        $prepared = $this->elements->withScripts($companions['scripts'], function () use ($form, $tabs, $layout, $formId): array {
            $prepared = $this->elements->translate($form);
            if ($tabs instanceof Tabs) {
                $prepared = $this->merge($prepared, ...$this->tabs($layout, $tabs, $formId));
            }
            return $prepared;
        });
        foreach ($companions['blocks'] as [$block, $companion]) {
            $prepared = $companion->apply($block, $prepared, $form);
        }
        $this->checkNames($prepared);
        if (!array_filter($prepared['groups'], static fn (array $group): bool => $group['fields'] !== [])) {
            throw new LegacyFormRejected('form.legacy.empty');
        }

        $saveResource = $formAction !== '' ? $this->actions->getResource($formAction, 'POST') : null;
        if ($saveResource === null || !$this->authorization->isAllowed($saveResource)) {
            throw new LegacyFormRejected('form.legacy.controller');
        }
        $toolbar = $this->buttons->translate($this->buttonItems($layout, $container), $formId, $formAction);
        // Magento's form posts itself to the container's validation URL first and saves only when it reports no error.
        $validationUrl = $container->getValidationUrl();
        if ($validationUrl !== null && $validationUrl !== '' && (!is_string($validationUrl)
            || ($resource = $this->actions->getResource($validationUrl, 'POST')) === null
            || !$this->authorization->isAllowed($resource))
        ) {
            throw new LegacyFormRejected('form.legacy.validation_url', ['class' => $containerClass]);
        }

        $replaced = array_values(array_filter([
            $left[0] ?? null, ...$regions['ignored'], ...array_column($regions['companions'], 0),
        ]));
        // The controller may still reach the layout's form container by name (Email Reminders sets its form action).
        $retained = array_values(array_filter([$regions['content'][0] ?? null]));
        $content = array_values(array_diff($layout->getChildNames('content'), [$container->getNameInLayout(), ...$replaced, ...$retained]));

        $fields = array_merge($prepared['hidden'], ...array_column($prepared['groups'], 'fields'));
        return [
            'handles' => array_values(array_unique([self::HANDLE, ...($prepared['handles'] ?? [])])),
            'multipart' => (bool) array_filter($fields, static fn (array $field): bool => !empty($field['upload'])),
        ] + $prepared + $toolbar + [
            'action' => $formAction,
            // A section whose own script posts to the validation URL (the attribute option list) receives it as
            // `validate`, and the generic validation request is left out.
            'validationUrl' => empty($prepared['ownValidation']) ? (string) $validationUrl : '',
            'validate' => (string) $validationUrl,
            'switchers' => $this->dependenceSwitchers($layout, $prepared),
            'replaced' => $replaced,
            'retained' => $retained,
            'legacy' => [
                'content' => $content,
                'declared' => $regions['content'] === null ? $declared : null,
            ],
        ];
    }

    /**
     * The form container, the tabs and the display-only blocks the page layout declares, or a rejection.
     *
     * @return array{content: ?array{0: string, 1: string}, left: ?array{0: string, 1: string}, ignored: string[]}
     * @throws LegacyFormRejected
     */
    private function regions(string $action, SimpleXMLElement $xml): array
    {
        $result = ['content' => null, 'left' => null, 'ignored' => [], 'companions' => []];
        foreach ($xml->children() as $region) {
            $tag = $region->getName();
            if ($tag === 'update') {
                continue;
            }
            if ($tag === 'head') {
                foreach ($region->children() as $asset) {
                    if (!in_array($asset->getName(), LayoutPresentation::HEAD_DIRECTIVES, true)) {
                        throw new LegacyFormRejected('form.legacy.layout', ['node' => $asset->getName()]);
                    }
                }
                continue;
            }
            $containers = match ($tag) {
                'body' => $region->children(),
                'referenceContainer', 'referenceBlock', 'block' => [$region],
                default => throw new LegacyFormRejected('form.legacy.layout', ['node' => $tag]),
            };
            foreach ($containers as $container) {
                $name = (string) $container['name'];
                if ($this->layoutPresentation->isSharedElement($container)) {
                    continue;
                }
                if ($container->getName() === 'referenceContainer' && $name !== '' && count($container->attributes()) === 1
                    && $container->count() === 0
                ) {
                    continue;
                }
                if ($container->getName() === 'block' && ($companion = $this->companion($action, $container)) !== null) {
                    // A block outside any container, such as a renderer the form blocks fetch by name.
                    $result['companions'][] = $companion;
                    continue;
                }
                if ($container->getName() !== 'referenceContainer' || count($container->attributes()) !== 1) {
                    throw new LegacyFormRejected('form.legacy.layout', ['node' => $container->getName(), 'block' => $name]);
                }
                foreach ($container->children() as $child) {
                    $class = ltrim((string) $child['class'], '\\');
                    $block = (string) $child['name'];
                    if ($child->getName() !== 'block' || $class === '' || $block === ''
                        || !preg_match('/\A[a-zA-Z0-9_.-]+\z/', $block)
                    ) {
                        throw new LegacyFormRejected('form.legacy.layout', ['node' => $child->getName(), 'block' => $block]);
                    }
                    if ($this->extensions->ignoresBlock($class) && $child->count() === 0) {
                        $result['ignored'][] = $block;
                        continue;
                    }
                    if ($name === 'content' && $result['content'] === null && is_a($class, Container::class, true)
                        && $this->plainBlock($child, ['template'])
                    ) {
                        $result['content'] = [$block, $class];
                        continue;
                    }
                    if ($name === 'left' && $result['left'] === null && is_a($class, Tabs::class, true)
                        && $this->plainBlock($child, ['block', 'action'])
                    ) {
                        $result['left'] = [$block, $class];
                        continue;
                    }
                    if (($companion = $this->companion($action, $child)) !== null) {
                        $result['companions'][] = $companion;
                        continue;
                    }
                    throw new LegacyFormRejected('form.legacy.layout_companions', [
                        'handle' => $action, 'block' => $block, 'class' => $class,
                    ]);
                }
            }
        }
        return $result;
    }

    /**
     * A block declared in LegacyFormExtensions companions, with no layout instructions besides its arguments.
     *
     * @return array{0: string, 1: string, 2: array|LegacyCompanionInterface}|null
     */
    private function companion(string $action, SimpleXMLElement $node): ?array
    {
        $class = ltrim((string) $node['class'], '\\');
        $name = (string) $node['name'];
        if ($class === '' || !preg_match('/\A[a-zA-Z0-9_.-]+\z/', $name)
            || array_diff(array_keys(iterator_to_array($node->attributes())), ['name', 'class', 'template', 'as', 'before', 'after'])
        ) {
            return null;
        }
        foreach ($node->children() as $child) {
            if ($child->getName() !== 'arguments') {
                return null;
            }
        }
        $declaration = $this->extensions->companion($action, $name, $class);
        return $declaration === null ? null : [$name, $class, $declaration];
    }

    /**
     * The companion blocks of the prepared layout, each the declared class, and the inline scripts they replace.
     *
     * @param array<int, array{0: string, 1: string, 2: array|LegacyCompanionInterface}> $declared
     * @return array{blocks: array<int, array{0: AbstractBlock, 1: LegacyCompanionInterface}>, scripts: array}
     * @throws LegacyFormRejected
     */
    private function companionBlocks(LegacyLayout $layout, array $declared): array
    {
        $result = ['blocks' => [], 'scripts' => []];
        foreach ($declared as [$name, $class, $declaration]) {
            $block = $layout->getBlock($name);
            if (!$block instanceof AbstractBlock || $this->elements->className($block) !== $class) {
                throw new LegacyFormRejected('form.legacy.layout_companions', ['block' => $name, 'class' => $class]);
            }
            if ($declaration instanceof LegacyCompanionInterface) {
                $result['blocks'][] = [$block, $declaration];
                $result['scripts'] = array_replace_recursive($result['scripts'], $declaration->scripts($block));
            }
        }
        return $result;
    }

    private function plainBlock(SimpleXMLElement $node, array $children): bool
    {
        if (array_diff(array_keys(iterator_to_array($node->attributes())), ['name', 'class', 'as', 'before', 'after', ...$children])) {
            return false;
        }
        foreach ($node->children() as $child) {
            if (!in_array($child->getName(), $children, true)) {
                return false;
            }
            if ($child->getName() === 'action' && (string) $child['method'] !== 'addTab') {
                return false;
            }
            if ($child->getName() === 'block' && !$this->plainBlock($child, [])) {
                return false;
            }
        }
        return true;
    }

    /**
     * @throws LegacyFormRejected
     */
    private function checkContainer(LegacyLayout $layout, Container $container): void
    {
        $name = $container->getNameInLayout();
        $form = $container->getChildBlock('form');
        if ($container->getTemplate() !== self::CONTAINER_TEMPLATE
            || $this->overrides($container, Container::class, [...self::RENDERING, 'getFormHtml', 'getFormScripts',
                'getFormInitScripts', 'getButtonsHtml', 'canRender'])
        ) {
            throw new LegacyFormRejected('form.legacy.container', ['class' => $this->elements->className($container)]);
        }
        if (!$form instanceof AbstractBlock || $layout->getChildNames($name) !== [$form->getNameInLayout()]) {
            throw new LegacyFormRejected('form.legacy.container_children', ['class' => $this->elements->className($container)]);
        }
        if (($container->getFormScripts() !== '' || $container->getFormInitScripts() !== '')
            && !$this->extensions->allowsScripts($this->elements->className($container))
        ) {
            throw new LegacyFormRejected('form.legacy.container_script', ['class' => $this->elements->className($container)]);
        }
    }

    /**
     * @throws LegacyFormRejected
     */
    private function checkFormBlock(LegacyLayout $layout, mixed $block, string $reason): void
    {
        if (!$block instanceof WidgetForm || $block->getTemplate() !== self::FORM_TEMPLATE
            || $this->overrides($block, WidgetForm::class, [...self::RENDERING, 'getFormHtml'])
        ) {
            throw new LegacyFormRejected($reason, ['class' => is_object($block) ? $this->elements->className($block) : '']);
        }
    }

    /**
     * @throws LegacyFormRejected
     */
    private function checkPreparedForm(LegacyLayout $layout, WidgetForm $block, bool $container): Form
    {
        foreach ($layout->getChildNames($block->getNameInLayout()) as $child) {
            $childBlock = $layout->getBlock($child);
            $class = $childBlock ? $this->elements->className($childBlock) : '';
            if ($childBlock && $this->extensions->ignoresBlock($class)) {
                continue;
            }
            if ($childBlock && ($this->dependence ?? new LegacyFormDependence())->accepts($childBlock)) {
                // Read into field switchers once the fields are known (dependenceSwitchers()).
                continue;
            }
            throw new LegacyFormRejected(
                $childBlock instanceof Dependence ? 'form.legacy.dependence' : 'form.legacy.form_children',
                ['class' => $class]
            );
        }
        $form = $block->getForm();
        if (!$form instanceof Form) {
            throw new LegacyFormRejected('form.legacy.form', ['class' => $this->elements->className($block)]);
        }
        if ($container && (!$form->getUseContainer() || strtolower((string) $form->getMethod()) !== 'post'
            || (string) $form->getId() === '' || (string) $form->getAction() === ''
            || $form->getData('onsubmit') || $form->getData('target'))
        ) {
            throw new LegacyFormRejected('form.legacy.form', ['class' => $this->elements->className($block)]);
        }
        if (!$container && $form->getUseContainer()) {
            throw new LegacyFormRejected('form.legacy.tab_content', ['class' => $this->elements->className($block)]);
        }
        return $form;
    }

    /**
     * The tabs Magento shows, each read as sections of the one form the tabs fill.
     *
     * @return array<int, array{groups: array, hidden: array}>
     * @throws LegacyFormRejected
     */
    private function tabs(LegacyLayout $layout, Tabs $tabs, string $formId): array
    {
        if ($tabs->getTemplate() !== self::TABS_TEMPLATE
            || $this->overrides($tabs, Tabs::class, [...self::RENDERING, 'getTabContent', 'getTabsIds'])
            || (string) $tabs->getDestElementId() !== $formId
        ) {
            throw new LegacyFormRejected('form.legacy.tabs', ['class' => $this->elements->className($tabs)]);
        }
        foreach ($layout->getChildNames($tabs->getNameInLayout()) as $child) {
            if (!$layout->getBlock($child) instanceof TabInterface) {
                throw new LegacyFormRejected('form.legacy.tabs', ['block' => $child]);
            }
        }
        $before = array_flip(array_keys($layout->getAllBlocks()));
        $tabs->toHtml();
        $created = array_diff_key($layout->getAllBlocks(), $before);
        $property = (new ReflectionClass(Tabs::class))->getProperty('_tabs');
        $entries = (array) $property->getValue($tabs);

        $sections = [];
        foreach ($entries as $id => $tab) {
            if (!$tab instanceof DataObject || !$tabs->canShowTab($tab)) {
                continue;
            }
            $label = trim((string) $tabs->getTabLabel($tab));
            $context = ['tab' => (string) $id];
            $url = (string) $tabs->getTabUrl($tab);
            if (($url !== '' && $url !== '#') || str_contains(' ' . (string) $tabs->getTabClass($tab) . ' ', ' ajax ')
                || $tab->getData('skip_generate_content')
            ) {
                // An ajax tab that only loads a declared grid is shown by the native grid listing (LegacyGridTabs).
                $section = $url !== '' && $url !== '#' && !$tab->getData('skip_generate_content')
                    ? $this->gridTabs?->translate($layout, $url, $label, $context) : null;
                if ($section === null) {
                    throw new LegacyFormRejected('form.legacy.tab_ajax', $context);
                }
                $sections[] = $section;
                continue;
            }
            $adapter = $tab instanceof AbstractBlock ? $this->extensions->tab($this->elements->className($tab)) : null;
            if ($adapter !== null) {
                $section = $adapter->translate($tab, $label, $this->elements);
                if ($tabs->getTabIsHidden($tab) && $section['groups']) {
                    throw new LegacyFormRejected('form.legacy.tab_hidden', $context);
                }
                $sections[] = $section;
                continue;
            }
            $block = $tab instanceof AbstractBlock ? $tab : $this->tabBlock($created, $tab, $context);
            $this->checkFormBlock($layout, $block, 'form.legacy.tab_content');
            $form = $this->checkPreparedForm($layout, $block, false);
            $section = $this->elements->translate($form, $label);
            if ($tabs->getTabIsHidden($tab) && $section['groups']) {
                // Magento keeps a hidden tab's inputs in the form but shows no way to reach them.
                throw new LegacyFormRejected('form.legacy.tab_hidden', $context);
            }
            $sections[] = $section;
        }
        return $sections;
    }

    /**
     * A tab added as data with rendered content: the form block created while the tabs were prepared whose
     * output that content is.
     *
     * @param AbstractBlock[] $created
     * @throws LegacyFormRejected
     */
    private function tabBlock(array $created, DataObject $tab, array $context): WidgetForm
    {
        $content = $tab->getData('content');
        if (!is_string($content) || $content === '') {
            throw new LegacyFormRejected('form.legacy.tab_content', $context);
        }
        $matches = [];
        foreach ($created as $block) {
            if (!$block instanceof WidgetForm || !$block->getForm() instanceof Form) {
                continue;
            }
            try {
                $html = $this->withFreshRuleForms(fn (): string => (string) $block->getForm()->getHtml());
            } catch (\Throwable) {
                // A form that cannot render twice, such as rule conditions, cannot be matched to its tab.
                throw new LegacyFormRejected('form.legacy.tab_content', $context);
            }
            if ($this->normalise($content) === $this->normalise('<div class="entry-edit form-inline">' . $html . '</div>')) {
                $matches[] = $block;
            }
        }
        if (count($matches) !== 1) {
            throw new LegacyFormRejected('form.legacy.tab_content', $context);
        }
        return $matches[0];
    }

    private function normalise(string $html): string
    {
        // Magento gives each rendered element and option a random hook ID; two renders of one form differ only there.
        $html = (string) preg_replace(['/\sformelementhookid="elemId[A-Za-z0-9]+"/', '/\sid="optId[A-Za-z0-9]+"/'], '', $html);
        $html = (string) preg_replace('/\belem[A-Za-z0-9]+Array\b/', 'elemArray', $html);
        // A rule's conditions name their test hooks after the block that last rendered a form.
        $html = (string) preg_replace('/\sdata-ui-id="[^"]*"/', '', $html);
        // A second render repeats the classes an element adds to itself while rendering.
        $html = (string) preg_replace_callback('/\sclass="([^"]*)"/', static fn (array $match): string =>
            ' class="' . implode(' ', array_unique(preg_split('/\s+/', trim($match[1]), -1, PREG_SPLIT_NO_EMPTY))) . '"', $html);
        return trim((string) preg_replace(['/>\s+</', '/\s+/'], ['><', ' '], $html));
    }

    /**
     * @return array<string, Item>
     * @throws LegacyFormRejected
     */
    private function buttonItems(LegacyLayout $layout, Container $container): array
    {
        foreach ($layout->getAllBlocks() as $block) {
            if ($block instanceof ToolbarButton && $block->getContext() !== $container) {
                throw new LegacyFormRejected('form.legacy.button', ['block' => (string) $block->getNameInLayout()]);
            }
        }
        $list = (new ReflectionClass(WidgetContainer::class))->getProperty('buttonList')->getValue($container);
        $items = [];
        foreach ($list->getItems() as $level) {
            foreach ($level as $id => $item) {
                if ($item instanceof Item && !$item->isDeleted()) {
                    $items[(string) $id] = $item;
                }
            }
        }
        return $items;
    }

    private function merge(array $prepared, array ...$sections): array
    {
        foreach ($sections as $section) {
            array_push($prepared['groups'], ...$section['groups']);
            array_push($prepared['hidden'], ...$section['hidden']);
            $handles = [...($prepared['handles'] ?? []), ...($section['handles'] ?? [])];
            $prepared = array_replace($prepared, array_diff_key($section, ['groups' => true, 'hidden' => true]));
            $prepared['handles'] = array_values(array_unique($handles));
        }
        return $prepared;
    }

    /**
     * @throws LegacyFormRejected
     */
    private function checkNames(array $prepared): void
    {
        $names = ['form_key' => true];
        $fields = array_merge($prepared['hidden'], ...array_column($prepared['groups'], 'fields'));
        foreach ($fields as $field) {
            $name = $field['name'] ?? '';
            if ($name === '' || !empty($field['disabled'])) {
                continue;
            }
            if (isset($names[$name])) {
                throw new LegacyFormRejected('form.legacy.element_name', ['name' => $name]);
            }
            $names[$name] = true;
        }
    }

    private function overrides(object $block, string $stock, array $methods): bool
    {
        $type = new ReflectionClass($block instanceof InterceptorInterface ? get_parent_class($block) : $block::class);
        foreach ($methods as $method) {
            if (!$type->hasMethod($method)) {
                continue;
            }
            $declaring = $type->getMethod($method)->getDeclaringClass()->getName();
            if ($declaring !== $stock && is_subclass_of($declaring, $stock)
                && !$this->extensions->allowsRendering($declaring, $method)
            ) {
                return true;
            }
        }
        return false;
    }

    private function sessionData(): array
    {
        $data = $this->session->getData();
        return is_array($data) ? $data : [];
    }

    private function restoreSessionData(array $before): void
    {
        $after = $this->sessionData();
        foreach ($before as $key => $value) {
            if (is_string($key) && !array_key_exists($key, $after)) {
                $this->session->setData($key, $value);
            }
        }
    }

    /**
     * A registered rule model adds its condition inputs to one form it creates on first use, so a second render of
     * its conditions fails on duplicate IDs. Its form is reset after the trial render for Magento's own render.
     *
     * @return array<int, array{0: object, 1: mixed}>
     */
    private function ruleForms(): array
    {
        $entries = (new ReflectionClass(Registry::class))->getProperty('_registry')->getValue($this->registry);
        $models = [];
        foreach (is_array($entries) ? $entries : [] as $value) {
            if (is_object($value) && is_a($value, self::RULE_MODEL)) {
                $models[] = [$value, (new ReflectionClass(self::RULE_MODEL))->getProperty('_form')->getValue($value)];
            }
        }
        return $models;
    }

    /**
     * @throws LegacyFormRejected
     */
    private function dependenceSwitchers(LegacyLayout $layout, array $prepared): array
    {
        $blocks = array_values(array_filter($layout->getAllBlocks(), static fn ($block): bool => $block instanceof Dependence));
        return $blocks ? ($this->dependence ?? new LegacyFormDependence())->switchers(
            $blocks,
            array_merge($prepared['hidden'], ...array_column($prepared['groups'], 'fields'))
        ) : [];
    }

    /**
     * Renders with every registered rule model on a new condition form, then puts its own form back: the second render
     * of a rule's conditions on the form that already holds them fails on duplicate IDs.
     */
    private function withFreshRuleForms(callable $render): mixed
    {
        $models = $this->ruleForms();
        $property = $models ? (new ReflectionClass(self::RULE_MODEL))->getProperty('_form') : null;
        foreach ($models as [$model]) {
            $property->setValue($model, null);
        }
        try {
            return $render();
        } finally {
            $this->restoreRuleForms($models);
        }
    }

    private function restoreRuleForms(array $models): void
    {
        $property = $models ? (new ReflectionClass(self::RULE_MODEL))->getProperty('_form') : null;
        foreach ($models as [$model, $form]) {
            $property->setValue($model, $form);
        }
    }
}
