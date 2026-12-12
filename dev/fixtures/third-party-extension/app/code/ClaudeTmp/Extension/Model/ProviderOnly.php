<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Model;

/**
 * Values a module adds to a form's data provider without a visible field (claude_tmp/parts/provider_only).
 * Magento's UI form posts its whole data source, so these come back on save in stock Magento.
 */
class ProviderOnly
{
    public static function values(string $type, int $id): array
    {
        return [
            'claude_tmp_hidden' => $type . '-hidden-' . $id,
            'claude_tmp_nested' => ['a' => $type . '-a', 'b' => ['c' => $type . '-c']],
            'claude_tmp_list' => ['first', 'second'],
            'claude_tmp_flag' => true,
            'claude_tmp_number' => 7,
            'claude_tmp_empty' => '',
            'claude_tmp_null' => null,
            'claude_tmp_off' => false,
            'claude_tmp_none' => [],
            'claude_tmp_decimal' => 1.5,
        ];
    }
}
