<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Ui\JsOverrides;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\LayoutFactory;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form;
use Psr\Log\LoggerInterface;

class UiForm
{
    /**
     * Form-level data scopes the native form reproduces: Magento's "data", or one or two keys below it.
     */
    private const DATA_SCOPE = '/\Adata(?:\.[a-zA-Z][a-zA-Z0-9_]*){0,2}\z/';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly PreparedAdminAction $actions,
        private readonly LayoutFactory $layouts,
        private readonly ContextFactory $contexts,
        private readonly StructureFactory $structures,
        private readonly UiComponentFactory $components,
        private readonly UiFields $fields,
        private readonly UiSwitchers $switchers,
        private readonly UiFormButtons $buttons,
        private readonly ProviderDraft $providerDraft,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly LoggerInterface $logger,
        private readonly Compatibility $compatibility,
        private readonly JsOverrides $javascript
    ) {
    }

    public function prepare(
        string $namespace,
        string $resource,
        RequestInterface $request,
        ?callable $mapRecord = null,
        ?ThemeInterface $theme = null
    ): ?array {
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax()
            || !$this->authorization->isAllowed($resource)
        ) {
            return null;
        }

        try {
            return $this->providerDraft->prepare(fn (): ?array => $this->prepareForm($namespace, $request, $mapRecord, $theme));
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate UI form ' . $namespace, ['exception' => $error]);
            return $this->reject($namespace, 'form-preparation-failed');
        }
    }

    private function prepareForm(
        string $namespace,
        Http $request,
        ?callable $mapRecord,
        ?ThemeInterface $theme
    ): ?array {
        $context = $this->contexts->create(['namespace' => $namespace, 'pageLayout' => $this->layouts->create()]);
        $form = $this->components->create($namespace, null, ['context' => $context, 'structure' => $this->structures->create()]);
        if (!$form instanceof Form || !$this->supportsForm($form, $namespace)) {
            return $this->reject($namespace, 'form-component-unsupported', ['class' => $form::class]);
        }
        if ($this->compatibility->usesOriginal($namespace)) {
            return $this->reject($namespace, 'form-original-requested');
        }
        // "data.general" puts every field below record['general'], posted as general[...]; "data" is the record itself.
        $scope = substr((string) $form->getData('config/dataScope'), strlen('data.')) ?: '';
        if ($scope !== '' && $mapRecord !== null) {
            return $this->reject($namespace, 'form-component-unsupported', ['dataScope' => 'data.' . $scope]);
        }

        $provider = $context->getDataProvider();
        $providerConfig = $provider->getConfigData();
        $primaryField = $provider->getPrimaryFieldName();
        $requestField = $provider->getRequestFieldName();
        $saveUrl = $providerConfig['submit_url'] ?? null;
        if (!$this->isFieldName($primaryField) || !$this->isFieldName($requestField)
            || array_diff(array_keys($providerConfig), ['submit_url', 'validate_url', 'component', 'aclResource'])
            || !empty($providerConfig['validate_url'])
        ) {
            return $this->reject($namespace, 'form-data-provider-unsupported', ['class' => $provider::class]);
        }
        $dataResource = $providerConfig['aclResource'] ?? null;
        $saveResource = is_string($saveUrl) ? $this->actions->getResource($saveUrl, 'POST') : null;
        if ($saveResource === null || !$this->authorization->isAllowed($saveResource)
            || ($dataResource !== null && (!is_string($dataResource) || $dataResource === ''
                || !$this->authorization->isAllowed($dataResource)))
        ) {
            return $this->reject($namespace, 'form-controller-unsupported', ['class' => $provider::class]);
        }

        $id = $request->getParam($requestField);
        if (($mapRecord === null && !$this->supportsRequest($request, $requestField))
            || ($id !== null && (!is_int($id) && !is_string($id)
                || !ctype_digit((string) $id) || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false))
        ) {
            return $this->reject($namespace, 'form-request-unsupported', ['field' => $requestField]);
        }

        $toolbar = $this->buttons->translate($form->getData('buttons') ?? [], $namespace, $saveUrl);
        if ($toolbar === null) {
            return $this->reject($namespace, 'form-toolbar-unsupported');
        }
        $form->unsetData('buttons');
        $this->prepareComponent($form);
        $conflicts = $this->javascript->conflicts($form, $theme);
        foreach ($conflicts as $conflict) {
            $this->reject($namespace, $conflict['code'], array_diff_key($conflict, ['code' => true]));
        }
        if ($conflicts) {
            return null;
        }
        $rejectControl = fn (
            UiComponentInterface $control,
            string $reason = 'form-controls-unsupported',
            array $detail = []
        ) => $this->reject(
            $namespace,
            $reason,
            [
                'control' => $control->getName(),
                'class' => $control::class,
                'javascript' => $control->getData('config/component') ?? $control->getData('js_config/component'),
            ] + $detail
        );
        $switchers = $mapRecord === null ? $this->switchers->translate(
            $form,
            fn (UiComponentInterface $control) => $rejectControl($control, 'form-switcher-unsupported')
        ) : [];
        if ($switchers === null) {
            return null;
        }
        // Switcher rules name their fields by their own data scope, without the form's.
        if ($scope !== '' && !empty($switchers['sources'])) {
            return $this->reject($namespace, 'form-switcher-unsupported', ['dataScope' => 'data.' . $scope]);
        }
        if (!$this->fields->supports($form, $rejectControl, $switchers, $mapRecord === null, $theme, $scope)) {
            return null;
        }

        $record = $form->getDataSourceData()['data'] ?? [];
        // A provider that returns a plain item list gets its record wrapped as ['general' => item] by Magento's form.
        $recordId = $record[$primaryField] ?? (is_array($record) && array_keys($record) === ['general']
            && is_array($record['general']) ? $record['general'][$primaryField] ?? null : null)
            ?? ($scope !== '' && is_array($record) ? $this->scopedValue($record, "$scope.$primaryField") : null);
        if (!is_array($record) || ($id === null
            ? !in_array($recordId, [null, '', 0, '0'], true)
            : (!is_int($recordId) && !is_string($recordId)) || (string) $recordId !== (string) $id)
        ) {
            return $this->reject($namespace, 'form-record-unsupported', ['field' => $primaryField]);
        }
        if ($mapRecord !== null) {
            $record = $mapRecord($record);
        }
        $prefix = str_replace('_', '-', $namespace);
        $translated = $this->fields->translate(
            $form,
            $record,
            $prefix,
            [],
            $switchers,
            $mapRecord === null,
            $theme,
            $scope
        );
        if ($translated === null || !$this->addProviderValues($translated, $record, $prefix)) {
            return $this->reject($namespace, 'form-payload-unsupported', ['field' => $primaryField]);
        }

        return $translated + $toolbar + [
            'record' => $record,
            'action' => $saveUrl,
            'requestField' => $requestField,
            'primaryField' => $primaryField,
            'id' => $id,
            'switchers' => $switchers['bindings'] ?? [],
        ];
    }

    private function supportsForm(Form $form, string $namespace): bool
    {
        $provider = $form->getContext()->getDataProvider();
        if ($provider === null || !StockClass::is($form, Form::class)
            || !in_array($form->getData('template'), ['templates/form/default', 'templates/form/collapsible'], true)
            || $form->getData('actions') || $form->getData('html_blocks')
        ) {
            return false;
        }
        $config = (array) $form->getData('config');
        $js = (array) $form->getData('js_config');
        $name = $provider->getName();
        $providerPath = $namespace . '.' . $name;
        $source = $form->getChildComponents()[$name] ?? null;
        $sourceJs = (array) $source?->getData('js_config');
        $sourceComponent = $sourceJs['component'] ?? $provider->getConfigData()['component'] ?? null;

        return $source instanceof DataSource
            && StockClass::is($source, DataSource::class)
            && $sourceComponent === 'Magento_Ui/js/form/provider'
            && !array_diff(array_keys($sourceJs), ['component'])
            && !$source->getData('config')
            && ($config['namespace'] ?? $namespace) === $namespace
            && is_string($config['dataScope'] ?? 'data')
            && preg_match(self::DATA_SCOPE, $config['dataScope'] ?? 'data') === 1
            && !array_diff(array_keys($config), ['namespace', 'dataScope'])
            && ($js['component'] ?? null) === 'Magento_Ui/js/form/form'
            && ($js['provider'] ?? null) === $providerPath
            && !array_diff(array_keys($js), ['component', 'provider', 'deps'])
            && in_array($js['deps'] ?? [], [[], $providerPath, [$providerPath]], true);
    }

    private function scopedValue(array $record, string $path): mixed
    {
        $value = $record;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }
        return $value;
    }

    private function supportsRequest(Http $request, string $field): bool
    {
        $route = $request->getUserParams();
        $query = $request->getQuery()->toArray();
        return !array_diff(array_keys($route), ['key', $field])
            && !array_diff(array_keys($query), [$field])
            && !array_intersect_key($route, $query);
    }

    private function addProviderValues(array &$fields, array $record, string $prefix): bool
    {
        $names = array_fill_keys(array_merge(array_column($fields['hidden'], 'name'), ...array_map(
            static fn (array $group): array => array_column($group['fields'], 'name'),
            $fields['groups']
        )), true);
        foreach (array_diff_key($record, array_fill_keys($fields['owned'] ?? [], true)) as $name => $value) {
            if ((!isset($names[$name]) && !$this->isFieldName($name))
                || !$this->addProviderValue($fields['hidden'], $names, $prefix, $name, $value)
            ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Post a provider value no field shows, as Magento's form serializer would: arrays flatten to name[key] pairs.
     */
    private function addProviderValue(
        array &$hidden,
        array $names,
        string $prefix,
        string $name,
        mixed $value,
        int $depth = 0
    ): bool {
        // Magento's form serializer omits null provider properties when it flattens the record.
        if (isset($names[$name]) || $value === null) {
            return true;
        }
        if (is_array($value) && $depth < 3) {
            foreach ($value as $key => $item) {
                if (!preg_match('/\A[a-zA-Z0-9_]+\z/', (string) $key)
                    || !$this->addProviderValue($hidden, $names, $prefix, $name . '[' . $key . ']', $item, $depth + 1)
                ) {
                    return false;
                }
            }
            return true;
        }
        if (!is_scalar($value)) {
            return false;
        }
        $hidden[] = [
            'type' => 'hidden',
            'id' => $prefix . '-' . str_replace(['[', ']'], ['-', ''], $name),
            'name' => $name,
            'value' => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value,
            'notice' => '',
            'validation' => [],
            'disabled' => false,
            'required' => false,
            'omitUntouched' => false,
        ];
        return true;
    }

    private function isFieldName(mixed $field): bool
    {
        return is_string($field) && !in_array($field, ['key', 'form_key', 'back'], true)
            && preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $field) === 1;
    }

    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }

    private function reject(string $namespace, string $code, array $context = []): ?array
    {
        $this->diagnostics->record($code, ['component' => $namespace] + $context);
        return null;
    }
}
