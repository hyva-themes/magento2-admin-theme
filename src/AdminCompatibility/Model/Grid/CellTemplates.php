<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\Ui\StaticTemplate;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Framework\App\Area;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\FileSystem;

class CellTemplates
{
    public function __construct(
        private readonly FileSystem $files,
        private readonly Validator $validator,
        private readonly SelectTheme $theme,
        private readonly StaticTemplate $source,
        private readonly array $templates = [],
        private readonly array $decorations = []
    ) {
    }

    public function simpleBinding(string $body): ?array
    {
        $node = $this->source->emptyElement($body, $this->theme->getCandidateTheme());
        if (!$node || !in_array($node->tagName, ['div', 'span'], true)) {
            return null;
        }
        $binding = null;
        foreach ($node->attributes as $attribute) {
            if ($attribute->name === 'class') {
                continue;
            }
            if ($binding !== null) {
                return null;
            }
            $binding = $attribute->name === 'data-bind'
                ? $attribute->value : $attribute->name . ':' . $attribute->value;
        }
        if (!preg_match('/\A\s*(text|html)\s*:\s*(.*?)\s*\z/s', $binding ?? '', $match)) {
            return null;
        }
        return match ([$match[1], $match[2]]) {
            ['text', '$col.getLabel($row())'] => ['cell' => 'text', 'classes' => $node->getAttribute('class')],
            ['html', '$row()[$col.index]'] => ['cell' => 'html', 'classes' => ''],
            default => null,
        };
    }

    /** Null for an unregistered body template, false for a missing registered template. */
    public function resolve(string $body): array|false|null
    {
        $template = $this->templates[$body] ?? $this->decorations[$body] ?? null;
        if ($template === null) {
            return null;
        }
        $parameters = ['area' => Area::AREA_ADMINHTML];
        if ($theme = $this->theme->getCandidateTheme()) {
            $parameters['themeModel'] = $theme;
        }
        $file = $this->files->getTemplateFileName($template, $parameters);
        return $file && $this->validator->isValid($file)
            ? ['template' => $template, 'decorate' => !isset($this->templates[$body])] : false;
    }
}
