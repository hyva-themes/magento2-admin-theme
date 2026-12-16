<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\ViewModel;

use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\TwoFactorAuth\Api\TfaInterface;

/**
 * The providers an administrator can verify their identity with before setting up another two-factor method.
 *
 * Magento's list links every active provider to its `verifyidentity` extra action, and to the admin start page when a
 * provider declares none. Only providers that declare the action have a verification screen, so the others are left
 * out instead of offering a link that leads nowhere.
 */
class VerifyIdentityProviders implements ArgumentInterface
{
    public function __construct(private readonly ObjectManagerInterface $objects)
    {
    }

    /**
     * @param array<int, array{code?: mixed}> $providers Magento's ProviderSelection::getProvidersList()
     * @return list<array>
     */
    public function filter(array $providers): array
    {
        if (!interface_exists(TfaInterface::class)) {
            return [];
        }
        $tfa = $this->objects->get(TfaInterface::class);
        return array_values(array_filter($providers, static function (mixed $provider) use ($tfa): bool {
            $code = is_array($provider) ? ($provider['code'] ?? null) : null;
            if (!is_string($code) || $code === '') {
                return false;
            }
            $action = $tfa->getProvider($code, false)?->getExtraActions()['verifyidentity'] ?? null;
            return is_string($action) && trim($action) !== '';
        }));
    }
}
