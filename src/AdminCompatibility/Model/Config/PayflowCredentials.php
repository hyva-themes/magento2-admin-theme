<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config;

use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Paypal\Block\Adminhtml\System\Config\Payflowlink\Advanced;
use Magento\Paypal\Block\Adminhtml\System\Config\Payflowlink\Info;

class PayflowCredentials
{
    public const GROUPS = [
        'payflow_link' => ['payflow_link_required', 'payflow_link_payflow_link'],
        'payflow_advanced' => ['required_settings', 'payments_advanced'],
        'payflowpro' => ['paypal_payflow_required', 'paypal_payflow_api_settings'],
    ];

    private const FIELDS = [
        'partner' => 'text',
        'vendor' => 'text',
        'user' => 'obscure',
        'pwd' => 'obscure',
        'business_account' => 'text',
        'sandbox_flag' => 'select',
        'buyer_country' => 'select',
        'use_proxy' => 'select',
        'proxy_host' => 'text',
        'proxy_port' => 'text',
    ];

    private const NOTICES = [
        'payflow_link' => ['payflowlink_info', Info::class],
        'payflow_advanced' => ['payflow_advanced_info', Advanced::class],
    ];

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared config metadata check.
    public static function supports(array $field): bool
    {
        if (!in_array($field['shared'] ?? null, ['1', 1, true], true)) {
            return false;
        }
        $path = $field['path'] ?? '';
        foreach (self::GROUPS as $family => $groups) {
            if (str_ends_with($path, '/' . implode('/', $groups))) {
                return self::supportsField($field, $family);
            }
        }
        return false;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Part of the static metadata check.
    private static function supportsField(array $field, string $family): bool
    {
        $id = $field['id'] ?? '';
        $model = ltrim($field['frontend_model'] ?? '', '\\');
        if ($model !== '') {
            return (self::NOTICES[$family] ?? null) === [$id, $model];
        }

        $type = self::FIELDS[$id] ?? null;
        $configPath = $id === 'business_account' ? 'paypal/general/business_account' : "payment/{$family}/{$id}";
        return $type !== null && ($field['type'] ?? 'text') === $type && ($field['config_path'] ?? '') === $configPath
            && ltrim($field['backend_model'] ?? '', '\\') === ($type === 'obscure' ? Encrypted::class : '');
    }
}
