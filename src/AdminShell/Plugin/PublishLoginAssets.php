<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Plugin;

use Hyva\AdminShell\Model\LoginAssets;
use Magento\Deploy\Console\DeployStaticOptions as Options;
use Magento\Deploy\Service\DeployStaticContent;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Publishes the sign-in page's stylesheet, script and fonts to pub/static with the admin's static content.
 */
class PublishLoginAssets
{
    public function __construct(
        private readonly LoginAssets $assets,
        private readonly LoggerInterface $logger
    ) {
    }

    public function afterDeploy(DeployStaticContent $subject, mixed $result, array $options): mixed
    {
        $areas = $options[Options::AREA] ?? ['all'];
        $excluded = $options[Options::EXCLUDE_AREA] ?? [];
        if (!empty($options[Options::DRY_RUN]) || !empty($options[Options::REFRESH_CONTENT_VERSION_ONLY])
            || !(in_array('all', $areas, true) || in_array('adminhtml', $areas, true))
            || in_array('adminhtml', $excluded, true) || in_array('all', $excluded, true)
        ) {
            return $result;
        }
        try {
            $this->assets->publish();
        } catch (Throwable $exception) {
            // The sign-in page publishes missing files itself.
            $this->logger->error('The sign-in page assets were not published during deployment.', [
                'exception' => $exception,
            ]);
        }

        return $result;
    }
}
