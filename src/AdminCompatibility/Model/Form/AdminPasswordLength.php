<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\User\Model\UserValidationRules;

class AdminPasswordLength
{
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    // Magento 2.4.6 has no configurable minimum: its length is the fixed validation rule.
    public function getMinimum(): int
    {
        return (int) $this->scopeConfig->getValue('admin/security/minimum_password_length')
            ?: UserValidationRules::MIN_PASSWORD_LENGTH;
    }
}
