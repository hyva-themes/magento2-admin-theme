<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\DeclarationCheck;
use Magento\Framework\App\Area;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\FileSystem;
use Magento\Ui\Component\Form\Field;

class FieldExtensions
{
    private const INCOMPATIBLE_PATTERN_RULES = [
        'validate-number', 'validate-digits', 'validate-integer', 'validate-zero-or-greater',
        'validate-greater-than-zero', 'validate-trailing-hyphen', 'validate-url', 'validate-code',
    ];

    /**
     * Takes template lookup and the extension points modules register for native form fields in di.xml.
     *
     * @param FileSystem $files
     * @param Validator $templateValidator
     * @param TextFieldPresentation $text
     * @param AuthorizationInterface $authorization
     * @param array<string,FieldRendererInterface> $renderers By JS component.
     * @param array<string,FieldValidatorInterface> $validators By validation rule.
     * @param array<string,array> $elementTemplates JS component => form element => original template => native one.
     * @param array<string,array> $fieldValidators By field: the exact rules and the validator that replaces them.
     * @param array<string,FieldValueAdapterInterface> $valueAdapters By field, JS component or component shape.
     * @param array<string,FieldPresentationInterface> $presentations
     * @param DeclarationCheck|null $check Reports a registered object of the wrong type.
     */
    public function __construct(
        private readonly FileSystem $files,
        private readonly Validator $templateValidator,
        private readonly TextFieldPresentation $text,
        private readonly AuthorizationInterface $authorization,
        private readonly array $renderers = [],
        private readonly array $validators = [],
        private readonly array $elementTemplates = [],
        private readonly array $fieldValidators = [],
        private readonly array $valueAdapters = [],
        private readonly array $presentations = [],
        private ?DeclarationCheck $check = null
    ) {
    }

    /**
     * A UI component's configuration, with a field's JS component included.
     *
     * @param UiComponentInterface $component
     * @return array
     */
    public function configuration(UiComponentInterface $component): array
    {
        if (!$component instanceof Field) {
            return (array) $component->getData('config');
        }
        $config = (array) $component->getConfiguration();
        $javascript = $component->getData('js_config/component');
        return $javascript === null ? $config : $config + ['component' => $javascript];
    }

    /**
     * A field's configuration with its native presentation, or null when the native form cannot show the field.
     *
     * Uses a registered native template for the field's element template, or shows a plain text, textarea or
     * display-only text field natively.
     *
     * @param array $config
     * @param ThemeInterface|null $theme
     * @return array|null
     */
    public function prepareField(array $config, ?ThemeInterface $theme = null): ?array
    {
        unset($config['nativePresentation']);
        $acl = $config['aclResource'] ?? null;
        if (!empty($config['componentDisabled'])
            || ($acl !== null && (!is_string($acl) || $acl === '' || !$this->authorization->isAllowed($acl)))
        ) {
            return null;
        }
        $element = $config['formElement'] ?? '';
        $component = $config['component'] ?? '';
        $original = $config['elementTmpl'] ?? '';
        $template = null;
        if (is_string($component) && is_string($element) && is_string($original)) {
            $original = $original === '' ? 'ui/form/element/' . $element : $original;
            $templates = $this->elementTemplates[$component][$element] ?? [];
            $template = $templates[$original] ?? null;
            if ($templates && $template === null && $original !== 'ui/form/element/' . $element
                && !isset($this->renderers[$component]) && !in_array($element, ['input', 'textarea', 'text'], true)
            ) {
                return null;
            }
        }
        if ($template !== null) {
            if ($element === 'hidden' || !is_string($template)
                || ($config['template'] ?? 'ui/form/field') !== 'ui/form/field'
                || array_filter(array_intersect_key($config, array_flip([
                    'imports', 'exports', 'links', 'listens', 'switcherConfig', 'filterBy', 'service',
                    'deps', 'actions', 'additionalForGroup', 'customScope', 'readonly', 'readOnly',
                ])))
                || $this->resolveTemplate($template, $theme) === null
            ) {
                return null;
            }
            $config['nativePresentation'] = ['nativeTemplate' => $template];
            return $config;
        }
        $config = $this->present($config);
        if (!in_array($element, ['input', 'textarea', 'text'], true) || !is_string($component)
            || isset($this->renderers[$component])
            || !in_array($component, [
                'Magento_Ui/js/form/element/abstract', 'Magento_Ui/js/form/element/text',
                'Magento_Ui/js/form/element/textarea',
            ], true)
        ) {
            return $config;
        }
        $template = $config['elementTmpl'] ?? '';
        if (!is_string($template)) {
            return null;
        }
        if (($config['template'] ?? 'ui/form/field') !== 'ui/form/field') {
            return null;
        }
        if ($template === '' && $element === 'text' && $component === 'Magento_Ui/js/form/element/text') {
            $template = 'ui/form/element/text';
        }
        foreach (['readonly', 'readOnly'] as $flag) {
            if (isset($config[$flag]) && !in_array($config[$flag], [true, false, 1, 0, '1', '0'], true)) {
                return null;
            }
        }
        $readonly = !empty($config['readonly']) || !empty($config['readOnly']);
        if ($template === '' || ($element !== 'text' && $template === 'ui/form/element/' . $element)) {
            if (isset($config['placeholder'])) {
                if (!is_scalar($config['placeholder']) && !$config['placeholder'] instanceof Phrase) {
                    return null;
                }
                $config['nativePresentation']['placeholder'] = (string) $config['placeholder'];
            }
            if ($readonly) {
                $config['nativePresentation']['readOnly'] = true;
            }
            return $config;
        }
        $classes = $this->text->classes($template, $theme);
        if ($classes === null || array_filter((array) ($config['validation'] ?? [])) || !empty($config['required'])) {
            return null;
        }
        if (array_filter(array_intersect_key($config, array_flip(['imports', 'exports', 'links', 'listens',
            'switcherConfig', 'filterBy', 'deps', 'actions', 'additionalForGroup', 'customScope'])))) {
            return null;
        }
        $config['nativePresentation'] = ['displayText' => true, 'displayClass' => $classes];
        $config['formElement'] = 'input';
        $config['component'] = 'Magento_Ui/js/form/element/abstract';
        unset($config['elementTmpl']);
        return $config;
    }

    /**
     * Add the hints of the first registered presentation that recognises the field (FieldPresentationInterface).
     *
     * @param array $config
     * @return array
     */
    private function present(array $config): array
    {
        foreach ($this->presentations as $key => $presentation) {
            if (!$presentation instanceof FieldPresentationInterface) {
                $this->invalidObject('presentations', (string) $key, FieldPresentationInterface::class);
                continue;
            }
            $hints = $presentation->present($config);
            if ($hints) {
                $config['nativePresentation'] = ($config['nativePresentation'] ?? []) + $hints;
                break;
            }
        }
        return $config;
    }

    /**
     * The native template a registered renderer picks for the field, or null when there is none or it is missing.
     *
     * @param string $component
     * @param array $configuration
     * @param ThemeInterface|null $theme
     * @return string|null
     */
    public function template(string $component, array $configuration, ?ThemeInterface $theme = null): ?string
    {
        $renderer = $this->renderers[$component] ?? null;
        if ($renderer !== null && !$renderer instanceof FieldRendererInterface) {
            $this->invalidObject('renderers', $component, FieldRendererInterface::class);
        }
        $template = $renderer instanceof FieldRendererInterface ? $renderer->templateFor($configuration) : null;
        return $template === null ? null : $this->resolveTemplate($template, $theme);
    }

    /**
     * The value adapter registered for the field, its JS component, or its component, element and data type.
     *
     * @param string $field
     * @param string $javascript
     * @param array $configuration
     * @return FieldValueAdapterInterface|null
     */
    public function valueAdapter(string $field, string $javascript, array $configuration): ?FieldValueAdapterInterface
    {
        $element = $configuration['formElement'] ?? null;
        $type = $configuration['dataType'] ?? null;
        $shape = is_string($element) && is_string($type) ? "$javascript#$element#$type" : '';
        return $this->valueAdapters[$field] ?? $this->valueAdapters[$javascript] ?? $this->valueAdapters[$shape]
            ?? null;
    }

    /**
     * The template when it resolves to a valid admin template file in the theme, otherwise null.
     *
     * @param string $template
     * @param ThemeInterface|null $theme
     * @return string|null
     */
    public function resolveTemplate(string $template, ?ThemeInterface $theme): ?string
    {
        $parameters = ['area' => Area::AREA_ADMINHTML];
        if ($theme !== null) {
            $parameters['themeModel'] = $theme;
        }
        $file = $this->files->getTemplateFileName($template, $parameters);
        return $file && $this->templateValidator->isValid($file) ? $template : null;
    }

    /**
     * The native pattern and message for validation rules the form does not know, or null when none fits.
     *
     * Empty when every active rule is known and the field has no validator of its own.
     *
     * @param string $element
     * @param array<string,mixed> $rules
     * @param string[] $known Rules the native form checks itself.
     * @param string $field
     * @return array{nativePattern?:string,nativePatternMessage?:string}|null
     */
    public function validation(string $element, array $rules, array $known, string $field = ''): ?array
    {
        $active = array_filter($rules);
        $additional = array_diff_key($active, array_fill_keys($known, true));
        $scoped = $this->fieldValidators[$field] ?? null;
        if (!$additional && $scoped === null) {
            return [];
        }
        if ($element !== 'input'
            || array_intersect_key($active, array_fill_keys(self::INCOMPATIBLE_PATTERN_RULES, true))
        ) {
            return null;
        }
        if (is_array($scoped)) {
            $expected = $scoped['rules'] ?? null;
            if (!is_array($expected)) {
                return null;
            }
            ksort($expected);
            ksort($active);
            if ($active !== $expected) {
                return null;
            }
            $validator = $scoped['validator'] ?? null;
            $setting = true;
        } elseif (count($additional) === 1) {
            $name = array_key_first($additional);
            $validator = $this->validators[$name] ?? null;
            $setting = $additional[$name];
        } else {
            return null;
        }
        $constraint = $validator instanceof FieldValidatorInterface ? $validator->constraint($setting) : null;
        if ($constraint === null || $constraint->pattern === '' || $constraint->message === '') {
            return null;
        }
        return ['nativePattern' => $constraint->pattern, 'nativePatternMessage' => $constraint->message];
    }

    /**
     * Report a registered object that does not implement what its argument needs; it is left out.
     *
     * @param string $argument
     * @param string $key
     * @param string $interface
     * @return void
     */
    private function invalidObject(string $argument, string $key, string $interface): void
    {
        $this->check ??= ObjectManager::getInstance()->get(DeclarationCheck::class);
        $this->check->report(sprintf(
            '"%s" in %s\'s %s argument does not implement %s, so it is left out.',
            $key,
            self::class,
            $argument,
            $interface
        ));
    }
}
