<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Listing;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction\Columns\Column as SelectionColumn;

final class InsertListing
{
    private const RENDER_ROUTE = 'mui/index/render';
    private const NAME = '[a-zA-Z][a-zA-Z0-9_]*';
    private const IDENTIFIER = '/\A' . self::NAME . '\z/';

    public function __construct(
        private readonly UiComponentFactory $components,
        private readonly ContextFactory $contexts,
        private readonly LayoutFactory $layouts,
        private readonly UrlInterface $urls,
        private readonly AuthorizationInterface $authorization,
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    /**
     * Translate a picker that stages selections until the modal's confirmation action.
     * The caller supplies the bound fields and maps confirmed rows into the form payload.
     *
     * @param string $parent Magento UI registry path of the modal's parent
     * @param string[] $launcherTemplates Additional presentation templates understood by the caller
     */
    public function translate(
        Container $launcher,
        Container $modal,
        string $parent,
        array $launcherTemplates = []
    ): ?array {
        $children = $modal->getChildComponents();
        $picker = count($children) === 1 ? reset($children) : null;
        if ($launcher->getChildComponents() || !$picker instanceof Container || $picker->getChildComponents()) {
            return $this->reject($modal, 'form.insert_listing.structure');
        }

        $launcher->prepare();
        $button = $launcher->getConfiguration();
        $modalName = $parent . '.' . $modal->getName();
        $pickerName = $picker->getName();
        $picker->prepare();
        $config = $picker->getConfiguration();
        $autoRender = $config['autoRender'] ?? false;
        if (($button['component'] ?? '') !== 'Magento_Ui/js/form/components/button'
            || !in_array($button['template'] ?? null, [
                null, 'ui/form/components/button/simple', 'ui/form/components/button/container', ...$launcherTemplates,
            ], true)
            || !$this->isText($button['title'] ?? null) || !$this->isText($button['notice'] ?? '')
            || !$this->matchesLauncher($button['actions'] ?? null, $modalName, $pickerName, $autoRender)
            || isset($button['provider']) || ($button['componentType'] ?? 'container') !== 'container'
            || array_diff(array_keys($button), [
                'component', 'title', 'template', 'dataScope', 'formElement', 'actions', 'additionalForGroup',
                'additionalClasses', 'disabled', 'visible', 'notice', 'sortOrder', 'componentType', 'provider',
            ])
        ) {
            return $this->reject($launcher, 'form.insert_listing.launcher');
        }

        $modal->prepare();
        $dialog = $modal->getConfiguration();
        $options = $dialog['options'] ?? [];
        $context = $modal->getContext();
        $formProvider = $context->getNamespace() . '.' . $context->getDataProvider()?->getName();
        if (($dialog['component'] ?? '') !== 'Magento_Ui/js/modal/modal-component'
            || array_diff(array_keys($dialog), ['component', 'options', 'sortOrder', 'dataScope', 'componentType', 'template', 'provider'])
            || ($dialog['provider'] ?? $formProvider) !== $formProvider || !empty($dialog['dataScope'])
            || !in_array($dialog['template'] ?? null, [null, 'ui/modal/modal-component'], true)
            || !is_array($options) || !$this->isText($options['title'] ?? null)
            || !in_array($options['type'] ?? 'popup', ['slide', 'popup'], true)
            || array_diff(array_keys($options), ['title', 'type', 'buttons'])
            || !$this->matchesModalButtons($options['buttons'] ?? null, $pickerName)
        ) {
            return $this->reject($modal, 'form.insert_listing.modal_actions');
        }

        $url = $this->urls->getUrl(self::RENDER_ROUTE);
        $namespace = $config['ns'] ?? null;
        $scope = $config['dataScope'] ?? null;
        $links = $config['dataLinks'] ?? null;
        if (($config['component'] ?? '') !== 'Magento_Ui/js/form/components/insert-listing'
            || ($config['behaviourType'] ?? 'simple') !== 'simple'
            || !in_array($config['template'] ?? null, [null, 'ui/form/insert'], true)
            || ($config['realTimeLink'] ?? false) !== true
            || ($config['externalFilterMode'] ?? false) !== true || ($config['externalCondition'] ?? 'nin') !== 'nin'
            || !is_array($links) || ($links['imports'] ?? null) !== false || ($links['exports'] ?? null) !== true
            || count($links) !== 2 || ($config['render_url'] ?? null) !== $url || ($config['update_url'] ?? null) !== $url
            || !is_string($namespace) || !preg_match(self::IDENTIFIER, $namespace)
            || !is_string($scope) || !preg_match(self::IDENTIFIER, $scope)
            || ($config['provider'] ?? $formProvider) !== $formProvider
            || array_diff(array_keys($config), [
                'component', 'behaviourType', 'template', 'autoRender', 'realTimeLink', 'dataLinks',
                'externalFilterMode', 'externalCondition', 'externalProvider', 'selectionsProvider', 'ns',
                'dataScope', 'render_url', 'update_url', 'cssclass', 'sortOrder', 'componentType', 'provider', 'imports', 'exports',
            ])
        ) {
            return $this->reject($picker, 'form.insert_listing.behaviour');
        }

        $bindings = $this->requestBindings($config['imports'] ?? [], $config['exports'] ?? []);
        if ($bindings === null) {
            return $this->reject($picker, 'form.insert_listing.bindings');
        }
        $listing = $this->listingContract($namespace, $config, $url);
        if ($listing === null) {
            return $this->reject($picker, 'form.insert_listing.provider', ['namespace' => $namespace]);
        }

        return $listing + [
            'namespace' => $namespace,
            'url' => $url,
            'scope' => $scope,
            'label' => (string) $button['title'],
            'notice' => (string) ($button['notice'] ?? ''),
            'title' => (string) $options['title'],
            'requestBindings' => $bindings,
            'enabled' => !empty($button['visible'] ?? true) && empty($button['disabled'])
                && $this->authorization->isAllowed($listing['resource']),
        ];
    }

    private function matchesLauncher(mixed $actions, string $modal, string $picker, mixed $autoRender): bool
    {
        if (!is_bool($autoRender)) {
            return false;
        }
        foreach (['openModal', 'toggleModal'] as $method) {
            $open = ['targetName' => $modal, 'actionName' => $method];
            $render = ['targetName' => $modal . '.' . $picker, 'actionName' => 'render'];
            if (($autoRender && $this->matchesActions($actions, [$open]))
                || $this->matchesActions($actions, [$open, $render])
            ) {
                return true;
            }
        }
        return false;
    }

    private function requestBindings(mixed $imports, mixed $exports): ?array
    {
        if (!is_array($imports) || !is_array($exports)) {
            return null;
        }
        foreach ([$imports, $exports] as $links) {
            $templates = $links['__disableTmpl'] ?? [];
            if (!is_array($templates) || array_diff_key($templates, $links)
                || array_filter($templates, static fn (mixed $value): bool => $value !== false)
            ) {
                return null;
            }
        }
        unset($imports['__disableTmpl'], $exports['__disableTmpl']);
        if (array_diff_key($imports, $exports) || array_diff_key($exports, $imports)) {
            return null;
        }
        $bindings = [];
        $fieldPath = self::NAME . '(?:\.' . self::NAME . ')*';
        foreach ($imports as $property => $import) {
            $export = $exports[$property];
            if (!is_string($property) || !preg_match(self::IDENTIFIER, $property)
                || !is_string($import) || !preg_match('/\A\$\{ \$\.provider \}:data\.(' . $fieldPath . ')\z/', $import, $source)
                || !is_string($export) || !preg_match('/\A\$\{ \$\.externalProvider \}:params\.(' . self::NAME . ')\z/', $export, $target)
                || $source[1] === 'form_key'
                || isset($bindings[$target[1]]) || in_array(strtolower($target[1]), [
                    'namespace', 'isajax', 'form_key', 'key', 'filters', 'filters_modifier', 'paging', 'search', 'sorting',
                ], true)
            ) {
                return null;
            }
            $path = explode('.', $source[1]);
            $field = array_shift($path);
            $bindings[$target[1]] = $field . ($path ? '[' . implode('][', $path) . ']' : '');
        }
        return $bindings;
    }

    private function listingContract(string $namespace, array $config, string $url): ?array
    {
        $providerPath = $config['externalProvider'] ?? null;
        $selectionPath = $config['selectionsProvider'] ?? null;
        if (!is_string($providerPath) || !is_string($selectionPath)
            || !preg_match('/\A' . $namespace . '\.(\w+)\z/', $providerPath, $providerParts)
            || !preg_match('/\A' . $namespace . '\.' . $namespace . '\.(\w+)\.(\w+)\z/', $selectionPath, $selectionParts)
        ) {
            return null;
        }

        $listing = $this->components->create($namespace, null, ['context' => $this->contexts->create([
            'namespace' => $namespace, 'pageLayout' => $this->layouts->create(),
        ])]);
        if (!$listing instanceof Listing) {
            return null;
        }
        $children = $listing->getChildComponents();
        $sources = array_filter($children, static fn (UiComponentInterface $child): bool => $child instanceof DataSource);
        $source = count($sources) === 1 ? reset($sources) : null;
        $columns = $children[$selectionParts[1]] ?? null;
        $column = $columns instanceof Columns ? ($columns->getChildComponents()[$selectionParts[2]] ?? null) : null;
        if (!$source instanceof DataSource || !$column instanceof SelectionColumn) {
            return null;
        }

        $provider = $source->getDataProvider();
        $data = $provider->getConfigData();
        $resource = $data['aclResource'] ?? null;
        $identity = $column->getData('config/indexField');
        if ($listing->getContext()->getDataProvider() !== $provider || $provider->getName() !== $providerParts[1]
            || ($data['component'] ?? null) !== 'Magento_Ui/js/grid/provider' || ($data['update_url'] ?? null) !== $url
            || !is_string($resource) || $resource === ''
            || !is_string($identity) || !preg_match(self::IDENTIFIER, $identity)
            || $provider->getPrimaryFieldName() !== $identity
            || ($data['storageConfig']['indexField'] ?? $identity) !== $identity
            || $column->getData('config/component') !== 'Magento_Ui/js/grid/columns/multiselect'
            || $column->getData('config/componentDisabled') || $column->getData('config/visible') === false
        ) {
            return null;
        }

        return ['identity' => $identity, 'resource' => $resource];
    }

    private function matchesModalButtons(mixed $buttons, string $picker): bool
    {
        if (!is_array($buttons) || count($buttons) !== 2) {
            return false;
        }
        $button = array_values($buttons);
        foreach ($button as $item) {
            if (!is_array($item) || !$this->isText($item['text'] ?? null)
                || array_diff(array_keys($item), ['text', 'class', 'actions'])
            ) {
                return false;
            }
        }

        $self = '${ $.name }';
        $cancel = $button[0]['actions'] ?? null;
        $confirm = $button[1]['actions'] ?? null;
        $save = ['targetName' => 'index = ' . $picker, 'actionName' => 'save'];
        return ($this->matchesActions($cancel, [['targetName' => $self, 'actionName' => 'actionCancel']])
                && $this->matchesActions($confirm, [$save, ['targetName' => $self, 'actionName' => 'actionDone']]))
            || ($this->matchesActions($cancel, ['closeModal']) && $this->matchesActions($confirm, [$save, 'closeModal']));
    }

    private function matchesActions(mixed $actions, array $expected): bool
    {
        if (!is_array($actions)) {
            return false;
        }
        return array_map(static function (mixed $action): array|string|null {
            if ($action === 'closeModal') {
                return $action;
            }
            if (!is_array($action) || count($action) !== 2) {
                return null;
            }
            return ['targetName' => $action['targetName'] ?? null, 'actionName' => $action['actionName'] ?? null];
        }, array_values($actions)) === $expected;
    }

    private function isText(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }

    private function reject(UiComponentInterface $component, string $reason, array $context = []): null
    {
        $this->diagnostics->record($reason, $context + [
            'component' => $component->getContext()->getNamespace(), 'control' => $component->getName(),
        ]);

        return null;
    }
}
