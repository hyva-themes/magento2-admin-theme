<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Plugin;

use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Csp\Model\Collector\FetchPolicyMerger;
use Magento\Csp\Model\CompositePolicyCollector;
use Magento\Csp\Model\Policy\FetchPolicy;

/**
 * The Hyvä Admin login loads reCAPTCHA itself, which needs more hosts than Magento's own reCAPTCHA forms.
 */
class RecaptchaCsp
{
    private const HOSTS = [
        'connect-src' => 'https://www.google.com/recaptcha/',
        'frame-src' => 'https://recaptcha.google.com/recaptcha/',
    ];

    public function __construct(
        private readonly CurrentTheme $currentTheme,
        private readonly FetchPolicyMerger $merger
    ) {
    }

    public function afterCollect(CompositePolicyCollector $subject, array $policies): array
    {
        if (!$this->currentTheme->isEnabled()) {
            return $policies;
        }

        foreach (self::HOSTS as $id => $host) {
            $addition = new FetchPolicy($id, false, [$host]);
            foreach ($policies as $index => $policy) {
                if ($policy->getId() === $id && $this->merger->canMerge($policy, $addition)) {
                    $policies[$index] = $this->merger->merge($policy, $addition);
                    continue 2;
                }
            }
            $policies[] = $addition;
        }

        return $policies;
    }
}
