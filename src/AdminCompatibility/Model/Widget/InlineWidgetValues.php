<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Widget;

use Magento\Widget\Helper\Conditions;

class InlineWidgetValues
{
    public function __construct(private readonly Conditions $conditions)
    {
    }

    public function read(mixed $directive): ?array
    {
        if (!is_string($directive) || strlen($directive) > 65536
            || !preg_match('/\A\{\{widget\s+(.+)\}\}\z/is', $directive, $matches)
        ) {
            return null;
        }

        $parameters = trim($matches[1]);
        $values = [];
        for ($offset = 0, $length = strlen($parameters); $offset < $length; $offset += strlen($parts[0])) {
            if (!preg_match('/\G([a-zA-Z_][a-zA-Z0-9_]*)="([^"]*)"(?:\s+|\z)/', $parameters, $parts, 0, $offset)
                || array_key_exists($parts[1], $values)
            ) {
                return null;
            }
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- The widget directive encodes entities before URL decoding.
            $value = rawurldecode(html_entity_decode($parts[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (!preg_match('//u', $value) || str_contains($value, "\0")) {
                return null;
            }
            $values[$parts[1]] = $value;
        }
        $type = $values['type'] ?? '';
        unset($values['type']);
        if ($type === '' || array_key_exists('conditions', $values)) {
            return null;
        }
        if (isset($values['conditions_encoded'])) {
            $values['conditions'] = $this->conditions->decode($values['conditions_encoded']);
            unset($values['conditions_encoded']);
        }
        if (isset($values['page_var_name'])) {
            if (($values['show_pager'] ?? '') !== '1' || !preg_match('/\Ap[a-z]{5}\z/', $values['page_var_name'])) {
                return null;
            }
            unset($values['page_var_name']);
        }

        return ['type' => $type, 'values' => $values];
    }
}
