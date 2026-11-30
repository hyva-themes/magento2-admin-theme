<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\App\Area;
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
        'validate-trailing-hyphen', 'validate-url', 'validate-code',
    ];

    public function __construct(
        private readonly FileSystem $files,
        private readonly Validator $templateValidator,
        private readonly TextFieldPresentation $text,
        private readonly AuthorizationInterface $authorization,
        private readonly array $renderers = [],
        private readonly array $validators = []
    ) {
    }

    public function configuration(UiComponentInterface $component): array
    {
        if (!$component instanceof Field) {
            return (array) $component->getData('config');
        }
        $config = (array) $component->getConfiguration();
        $javascript = $component->getData('js_config/component');
        return $javascript === null ? $config : $config + ['component' => $javascript];
    }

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
        if (!in_array($element, ['input', 'textarea', 'text'], true) || !is_string($component)
            || isset($this->renderers[$component])
            || !in_array($component, [
                'Magento_Ui/js/form/element/abstract', 'Magento_Ui/js/form/element/text', 'Magento_Ui/js/form/element/textarea',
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

    public function template(string $component, array $configuration, ?ThemeInterface $theme = null): ?string
    {
        $renderer = $this->renderers[$component] ?? null;
        $template = $renderer instanceof FieldRendererInterface ? $renderer->templateFor($configuration) : null;
        if ($template === null) {
            return null;
        }
        $parameters = ['area' => Area::AREA_ADMINHTML];
        if ($theme !== null) {
            $parameters['themeModel'] = $theme;
        }
        $file = $this->files->getTemplateFileName($template, $parameters);
        return $file && $this->templateValidator->isValid($file) ? $template : null;
    }

    public function validation(string $element, array $rules, array $known): ?array
    {
        $additional = array_diff_key(array_filter($rules), array_fill_keys($known, true));
        if (!$additional) {
            return [];
        }
        if ($element !== 'input' || count($additional) !== 1
            || array_intersect_key($rules, array_fill_keys(self::INCOMPATIBLE_PATTERN_RULES, true))
        ) {
            return null;
        }
        $name = array_key_first($additional);
        $validator = $this->validators[$name] ?? null;
        $constraint = $validator instanceof FieldValidatorInterface ? $validator->constraint($additional[$name]) : null;
        if ($constraint === null || $constraint->pattern === '' || $constraint->message === '') {
            return null;
        }
        return ['nativePattern' => $constraint->pattern, 'nativePatternMessage' => $constraint->message];
    }
}
