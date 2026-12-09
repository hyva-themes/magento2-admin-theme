<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;

/**
 * The Hyvä Admin login loads reCAPTCHA itself, which needs more hosts than Magento's own reCAPTCHA forms.
 */
class RecaptchaCsp implements PolicyCollectorInterface
{
    public function __construct(private readonly CurrentTheme $currentTheme)
    {
    }

    public function collect(array $defaultPolicies = []): array
    {
        if (!$this->currentTheme->isEnabled()) {
            return $defaultPolicies;
        }

        $defaultPolicies[] = new FetchPolicy('connect-src', false, ['https://www.google.com/recaptcha/']);
        $defaultPolicies[] = new FetchPolicy('frame-src', false, ['https://recaptcha.google.com/recaptcha/']);

        return $defaultPolicies;
    }
}
