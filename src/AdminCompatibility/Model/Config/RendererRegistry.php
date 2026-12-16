<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config;

use Hyva\AdminCompatibility\Model\Config\Renderer\FieldRendererInterface;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Config\Block\System\Config\Form\Field as FieldRenderer;
use Magento\Config\Block\System\Config\Form\Fieldset;
use Magento\Config\Model\Config\Structure\Element\AbstractComposite;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Group;
use Magento\Framework\ObjectManagerInterface;

class RendererRegistry
{
    private const FIELD_KEYS = [
        '_elementType', 'id', 'path', 'translate', 'type', 'sortOrder', 'showInDefault', 'showInWebsite',
        'showInStore', 'canRestore', 'advanced', 'extends', 'label', 'comment', 'tooltip', 'hint',
        'frontend_class', 'frontend_model', 'backend_model', 'source_model', 'config_path', 'validate',
        'can_be_empty', 'if_module_enabled', 'hide_in_single_store_mode', 'options', 'depends', 'path_hint',
        'hyva_admin_steps', 'hyva_admin_sortable',
    ];

    private const VALIDATORS = [
        'required-entry', 'required-number', 'digits', 'integer', 'no-whitespace', 'validate-number',
        'validate-digits', 'validate-digits-range', 'validate-number-range', 'validate-range', 'validate-length',
        'validate-zero-or-greater', 'validate-greater-than-zero', 'validate-greater-than-one', 'validate-email',
        'validate-emails', 'validate-emailSender', 'validate-url', 'validate-no-html-tags', 'validate-alphanum',
        'positive-numeric', 'validate-hex-colors', 'single-hex-color-validator',
        'validate-per-page-value-list', 'validate-per-page-value',
        'validate-google-map-style', 'validate-default-grid-size', 'validate-select', 'validate-identifier', 'ipv4',
    ];

    /** Output hooks a subclass must inherit unchanged before its parent's adapter can stand in for it. */
    private const PARENT_OUTPUT_METHODS = [
        'render', '_toHtml', '_getElementHtml', '_renderValue', '_decorateRowHtml', 'getTemplate', 'fetchView',
    ];

    private const VALIDATOR_ALIASES = [
        'validate-no-empty' => 'required-entry',
        'validate-not-negative-number' => 'validate-zero-or-greater',
    ];

    /**
     * Renderer maps take a renderer class name (built on first use) or a renderer object; `false` in `frontendModels`
     * keeps the original form. Class names keep a renderer for an optional module, such as UPS, from being built
     * before a field of that module is shown, so a removed module cannot break the whole editor.
     *
     * @param array<string, FieldRendererInterface|string> $types
     * @param array<string, FieldRendererInterface|string|false> $frontendModels
     * @param array<string, FieldRendererInterface|string> $frontendClasses
     * @param array<string, FieldRendererInterface|string> $paths
     * @param array<string, bool> $cloneModels
     * @param array<string, mixed> $frontendGroups
     * @param array<string, FieldRendererInterface|string> $frontendModelParents
     */
    public function __construct(
        private readonly FallbackDiagnostics $diagnostics,
        private readonly ObjectManagerInterface $objects,
        private readonly array $types = [],
        private readonly array $frontendModels = [],
        private readonly array $frontendClasses = [],
        private readonly array $paths = [],
        private readonly array $cloneModels = [],
        private readonly array $frontendGroups = [],
        private readonly array $frontendModelParents = []
    ) {
    }

    public function supportsChildren(AbstractComposite $element): bool
    {
        $model = ltrim($element->getFrontendModel(), '\\');
        if ($model !== '' && !($element instanceof Group
            && ($model === Fieldset::class || isset($this->frontendGroups[$model])))) {
            $this->diagnostics->record('config-unsupported-frontend-model', [
                'path' => $element->getPath(), 'frontendModel' => $model,
            ]);
            return false;
        }
        if ($element instanceof Group && $element->shouldCloneFields()) {
            $cloneModel = ltrim($element->getData()['clone_model'] ?? '', '\\');
            if (!isset($this->cloneModels[$cloneModel])) {
                $this->diagnostics->record('config-unsupported-clone-model', [
                    'path' => $element->getPath(), 'cloneModel' => $cloneModel,
                ]);
                return false;
            }
        }

        foreach ($element->getChildren() as $child) {
            if ($child instanceof Group && $this->supportsChildren($child)) {
                continue;
            }
            if ($child instanceof Field && $this->resolve($child->getData()) !== null) {
                continue;
            }

            return false;
        }

        return true;
    }

    public function resolve(array $configuration): ?FieldRendererInterface
    {
        $renderer = $this->find($configuration);
        if ($renderer !== null && self::isSortable($configuration) && !$renderer instanceof Renderer\Rows) {
            // Only the rows control can be reordered; on any other field the flag would promise what it cannot do.
            $this->diagnostics->record('config-unsupported-field-metadata', [
                'path' => $this->getPath($configuration), 'metadata' => 'hyva_admin_sortable',
            ]);
            return null;
        }

        return $renderer;
    }

    /**
     * Whether a field array opts in to reorderable rows: `<attribute type="hyva_admin_sortable">1</attribute>`.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function isSortable(array $configuration): bool
    {
        return filter_var($configuration['hyva_admin_sortable'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * The renderer the field's frontend model, renderer attribute, class, path or type selects.
     *
     * @param array $configuration
     * @return FieldRendererInterface|null
     */
    private function find(array $configuration): ?FieldRendererInterface
    {
        $model = ltrim($configuration['frontend_model'] ?? '', '\\');
        $type = $configuration['type'] ?? 'text';
        $path = $this->getPath($configuration);
        $validator = $this->getUnsupportedValidator($configuration);
        if ($validator !== null) {
            $this->diagnostics->record('config-unsupported-validator', ['path' => $path, 'validator' => $validator]);
            return null;
        }
        if (isset($configuration['hyva_admin_renderer'])) {
            $class = $configuration['hyva_admin_renderer'];
            if (is_string($class) && is_subclass_of($class, FieldRendererInterface::class)) {
                return $this->objects->get($class);
            }
            $this->diagnostics->record('config-unsupported-field-renderer', ['path' => $path]);
            return null;
        }
        if (PaypalActivation::supports($configuration)) {
            return $this->renderer($this->types[$type] ?? null, 'types', $type)
                ?? $this->unsupportedFieldType($path, $type);
        }
        if ($model !== '' && ($model !== FieldRenderer::class || isset($this->frontendModels[$model]))) {
            if (isset($this->frontendModels[$model])) {
                // An explicit entry wins over parent detection; `false` keeps the original form for that frontend model.
                $entry = $this->frontendModels[$model];
                $renderer = is_string($entry) ? $this->renderer($entry, 'frontendModels', $model) : $entry;
                if ($renderer instanceof FieldRendererInterface) {
                    return $renderer;
                }
                $this->diagnostics->record('config-unsupported-frontend-model', ['path' => $path, 'frontendModel' => $model]);
                return null;
            }
            $parent = $this->getParentRenderer($model);
            if ($parent !== null) {
                return $parent;
            }
            $this->diagnostics->record('config-unsupported-frontend-model', ['path' => $path, 'frontendModel' => $model]);
            return null;
        }
        // Where Magento's file backend saves an upload (upload_dir) and, for an image, where it is shown (base_url).
        // Only the backend model reads them; a file field may declare base_url too, which Magento does not link.
        $keys = in_array($type, ['image', 'file'], true)
            ? [...self::FIELD_KEYS, 'base_url', 'upload_dir'] : self::FIELD_KEYS;
        $credential = PaymentSection::supportsSharedCredentialField($configuration);
        if ($credential || PayflowCredentials::supports($configuration)
            || PaymentSection::supportsSharedExpressField($configuration) || PaymentSection::supportsSharedGatewayField($configuration)
            || PaymentSection::supportsSharedSettlementField($configuration)
        ) {
            $keys[] = 'shared';
        }
        $extra = array_diff(array_keys($configuration), $keys);
        if ($extra) {
            $this->diagnostics->record('config-unsupported-field-metadata', [
                'path' => $path, 'metadata' => (string) reset($extra),
            ]);
            return null;
        }
        if ($credential && $type === 'file') {
            $type = 'paypal_certificate';
        }
        $class = trim($configuration['frontend_class'] ?? '');
        return $this->renderer($this->getClassRenderer($configuration), 'frontendClasses', $class)
            ?? $this->renderer($this->paths[$path] ?? null, 'paths', $path)
            ?? $this->renderer($this->types[$type] ?? null, 'types', $type)
            ?? $this->unsupportedFieldType($path, $type);
    }

    public function getValidationRules(array $configuration): array
    {
        $class = trim($configuration['frontend_class'] ?? '');
        if ($class === 'countries' && ($configuration['type'] ?? '') === 'select'
            && ($configuration['hyva_admin_renderer'] ?? '') === Renderer\Control::class
            && ($configuration['source_model'] ?? '') === \Magento\Directory\Model\Config\Source\Country::class
        ) {
            $class = '';
        }
        if ($class === 'not-required'
            && (PaymentSection::supportsSharedCredentialField($configuration) || PayflowCredentials::supports($configuration))
        ) {
            $class = '';
        }
        if (in_array($class, ['paypal-enabler paypal-ec-separate', 'paypal-enabler paypal-ec-pe'], true)
            && PaypalActivation::supports($configuration)
        ) {
            $class = '';
        }
        $validation = trim(($configuration['validate'] ?? '') . ' ' . ($this->getClassRenderer($configuration) ? '' : $class));

        $rules = array_unique(array_map(
            static fn (string $rule): string => self::VALIDATOR_ALIASES[$rule] ?? $rule,
            preg_split('/\s+/', $validation, -1, PREG_SPLIT_NO_EMPTY)
        ));
        if ($this->getPath($configuration) === 'magento_securitytxt_securitytxt/other_information/preferred_languages') {
            // Security.txt declares this marker without registering a Magento validator.
            $rules = array_diff($rules, ['validate-text']);
        }

        return array_values($rules);
    }

    /**
     * Whether the editor's client validation implements a Magento validation class (after aliasing).
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function isSupportedRule(string $rule): bool
    {
        return in_array(self::VALIDATOR_ALIASES[$rule] ?? $rule, self::VALIDATORS, true)
            || preg_match('/\A(?:(?:digits-range|range)-(-?\d+)?-(-?\d+)?'
                . '|number-range-(-?[\d.,]+)?-(-?[\d.,]+)?|(?:minimum|maximum)-length-\d+)\z/', $rule) === 1;
    }

    /**
     * The client name of a Magento validation class.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function normaliseRule(string $rule): string
    {
        return self::VALIDATOR_ALIASES[$rule] ?? $rule;
    }

    private function getUnsupportedValidator(array $configuration): ?string
    {
        foreach ($this->getValidationRules($configuration) as $rule) {
            if (!self::isSupportedRule($rule)) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Adapt a frontend model that only configures a known Magento base block, such as a field array.
     *
     * A subclass with its own template or output method keeps the original form. Hooks whose result the adapter reads
     * itself (a field array's columns, cell templates and rows) may be overridden: the adapter inspects what they return
     * and returns null when it cannot reproduce it faithfully, such as a cell that is not one text input or select.
     */
    private function getParentRenderer(string $model): ?FieldRendererInterface
    {
        foreach ($this->frontendModelParents as $parent => $renderer) {
            if (is_subclass_of($model, $parent)) {
                return $this->inheritsOutput($model, $parent)
                    ? $this->renderer($renderer, 'frontendModelParents', $parent) : null;
            }
        }

        return null;
    }

    private function inheritsOutput(string $model, string $parent): bool
    {
        $class = new \ReflectionClass($model);
        $base = new \ReflectionClass($parent);
        foreach (self::PARENT_OUTPUT_METHODS as $method) {
            if ($base->hasMethod($method) && $class->getMethod($method)->getDeclaringClass()->getName()
                !== $base->getMethod($method)->getDeclaringClass()->getName()
            ) {
                return false;
            }
        }
        $defaults = $class->getDefaultProperties();
        $baseDefaults = $base->getDefaultProperties();

        return ($defaults['_template'] ?? null) === ($baseDefaults['_template'] ?? null);
    }

    private function unsupportedFieldType(string $path, string $type): ?FieldRendererInterface
    {
        $this->diagnostics->record('config-unsupported-field-type', ['path' => $path, 'fieldType' => $type]);
        return null;
    }

    /**
     * The registered entry for the field's frontend class, without building it.
     */
    private function getClassRenderer(array $configuration): FieldRendererInterface|string|null
    {
        $class = trim($configuration['frontend_class'] ?? '');

        return $this->frontendClasses[$this->getPath($configuration) . ':' . $class]
            ?? $this->frontendClasses[$class] ?? null;
    }

    /**
     * A renderer from a map entry: an object as given, a class or virtual type name built on first use.
     *
     * A missing, empty or `false` entry is null. A name that builds something else is a DI mistake and fails here, as
     * an object entry that is not a renderer fails on the return type.
     */
    private function renderer(mixed $entry, string $map, string $key): ?FieldRendererInterface
    {
        if ($entry === null || $entry === false || $entry === '') {
            return null;
        }
        if (is_string($entry)) {
            $renderer = $this->objects->get($entry);
            if (!$renderer instanceof FieldRendererInterface) {
                throw new \LogicException(sprintf(
                    'RendererRegistry %s entry "%s" names %s, which does not implement %s.',
                    $map,
                    $key,
                    $entry,
                    FieldRendererInterface::class
                ));
            }
            return $renderer;
        }

        return $entry;
    }

    private function getPath(array $configuration): string
    {
        return ltrim(($configuration['path'] ?? '') . '/' . ($configuration['id'] ?? ''), '/');
    }
}
