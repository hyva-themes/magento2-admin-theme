<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\App\Area;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\FileSystem;

final class FieldExtensions
{
    private const INCOMPATIBLE_PATTERN_RULES = [
        'validate-number', 'validate-digits', 'validate-integer', 'validate-zero-or-greater',
        'validate-trailing-hyphen', 'validate-url', 'validate-code',
    ];

    public function __construct(
        private readonly FileSystem $files,
        private readonly Validator $templateValidator,
        private readonly array $renderers = [],
        private readonly array $validators = []
    ) {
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
