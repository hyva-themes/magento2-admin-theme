<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * The form-level declarations a compatibility module makes in etc/adminhtml/di.xml.
 */
class Compatibility
{
    /**
     * @param array<string, FormSectionInterface> $sections keyed by "<ui component>.<fieldset>"
     * @param array<string, bool> $compatibleMixins RequireJS mixins or replacement modules the native form accounts for
     * @param array<string, bool> $useOriginal "<ui component>", "<ui component>.<field>" or an AMD component id
     * @param array<string, array> $controls keyed by AMD component id: "as" names the stock component it behaves like,
     *        "ignore" drops a display-only control the native form does not need, "options" are passed to the translator
     */
    public function __construct(
        private readonly array $sections = [],
        private readonly array $compatibleMixins = [],
        private readonly array $useOriginal = [],
        private readonly array $controls = []
    ) {
    }

    public function section(string $namespace, string $fieldset): ?FormSectionInterface
    {
        $section = $this->sections[$namespace . '.' . $fieldset] ?? null;
        return $section instanceof FormSectionInterface ? $section : null;
    }

    /** @return array{as: ?string, ignore: bool, options: array} */
    public function control(string $component): array
    {
        $control = $component === '' ? [] : (array) ($this->controls[$component] ?? []);
        $as = $control['as'] ?? null;
        return [
            'as' => is_string($as) && $as !== '' ? $as : null,
            'ignore' => !empty($control['ignore']),
            'options' => (array) ($control['options'] ?? []),
        ];
    }

    public function allowsMixin(string $module): bool
    {
        return !empty($this->compatibleMixins[$module]);
    }

    public function usesOriginal(string ...$keys): bool
    {
        foreach ($keys as $key) {
            if ($key !== '' && !empty($this->useOriginal[$key])) {
                return true;
            }
        }
        return false;
    }
}
