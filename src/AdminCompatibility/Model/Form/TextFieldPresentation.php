<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Ui\StaticTemplate;
use Magento\Framework\View\Design\ThemeInterface;

class TextFieldPresentation
{
    private array $templates = [];

    public function __construct(private readonly StaticTemplate $source)
    {
    }

    /** Return the static classes of a template whose only binding displays the field value. */
    public function classes(string $template, ?ThemeInterface $theme): ?string
    {
        $key = ($theme?->getFullPath() ?? '') . '/' . $template;
        if (!array_key_exists($key, $this->templates)) {
            $this->templates[$key] = $this->read($template, $theme);
        }
        return $this->templates[$key];
    }

    private function read(string $template, ?ThemeInterface $theme): ?string
    {
        $node = $this->source->emptyElement($template, $theme);
        if (!$node || !in_array($node->tagName, ['span', 'div', 'p', 'output'], true)) {
            return null;
        }
        foreach ($node->attributes as $attribute) {
            if (!in_array($attribute->name, ['class', 'data-bind', 'text', 'attr'], true)) {
                return null;
            }
        }
        $binding = preg_replace('/\s+/', '', $node->getAttribute('data-bind'));
        $attributes = preg_replace('/\s+/', '', $node->getAttribute('attr'));
        $value = trim($node->getAttribute('text'));
        if ($binding !== '') {
            if ($node->hasAttribute('text') || $node->hasAttribute('attr')) {
                return null;
            }
            if (preg_match('/\Aattr:\{([^{}]*)\},(text:[^,]+)\z/', $binding, $parts)) {
                $binding = $parts[2];
                $attributes = $parts[1];
            }
            if (!preg_match('/\Atext:([^,]+)(?:,attr:\{([^{}]*)\})?\z/', $binding, $parts)) {
                return null;
            }
            $value = $parts[1];
            $attributes = $parts[2] ?? $attributes;
        }
        if (!in_array($value, ['value', 'value()', '$data.value', '$data.value()'], true)
            || ($attributes !== '' && array_diff(explode(',', $attributes), ['id:uid', 'name:inputName']))
        ) {
            return null;
        }
        return $node->getAttribute('class');
    }
}
