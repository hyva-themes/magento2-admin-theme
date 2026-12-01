<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\IntegrationExchange;
use Magento\Framework\Exception\LocalizedException;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Api\OauthServiceInterface;
use Magento\Integration\Helper\Oauth\Data;
use Magento\Integration\Model\Integration;

class IntegrationTransport
{
    public function beforeCreate(IntegrationServiceInterface $subject, array $integrationData): void
    {
        $this->validateUrls($integrationData);
    }

    public function beforeUpdate(IntegrationServiceInterface $subject, array $integrationData): void
    {
        $this->validateUrls($integrationData);
    }

    public function beforePostToConsumer(OauthServiceInterface $subject, $consumerId, $endpointUrl): void
    {
        if (!IntegrationExchange::isHttpsUrl($endpointUrl)) {
            throw new LocalizedException(__('Integration authorization requires an HTTPS callback URL.'));
        }
    }

    public function afterGetConsumerPostMaxRedirects(Data $subject, mixed $result): int
    {
        // OAuth posts include the consumer secret and verifier. Send them only to the configured endpoint.
        return 0;
    }

    private function validateUrls(array $data): void
    {
        foreach ([Integration::ENDPOINT, Integration::IDENTITY_LINK_URL] as $key) {
            $url = $data[$key] ?? '';
            if ($url !== '' && !IntegrationExchange::isHttpsUrl($url)) {
                throw new LocalizedException(__('Integration callback and identity link URLs must use HTTPS.'));
            }
        }
    }
}
