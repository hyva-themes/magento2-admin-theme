<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\IntegrationExchange;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\Exception\LocalizedException;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Api\OauthServiceInterface;
use Magento\Integration\Helper\Oauth\Data;
use Magento\Integration\Model\Integration;

// Hyvä Admin's integration hardening. It applies whenever Hyvä Admin is switched on in configuration, so REST, CLI
// and the original admin flows behave as in stock Magento only when it is switched off.
class IntegrationTransport
{
    public function __construct(private readonly CurrentTheme $currentTheme)
    {
    }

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
        if ($this->currentTheme->isSwitchedOn() && !IntegrationExchange::isHttpsUrl($endpointUrl)) {
            throw new LocalizedException(__('Integration authorization requires an HTTPS callback URL.'));
        }
    }

    public function afterGetConsumerPostMaxRedirects(Data $subject, mixed $result): mixed
    {
        // OAuth posts include the consumer secret and verifier. Send them only to the configured endpoint.
        return $this->currentTheme->isSwitchedOn() ? 0 : $result;
    }

    private function validateUrls(array $data): void
    {
        if (!$this->currentTheme->isSwitchedOn()) {
            return;
        }
        foreach ([Integration::ENDPOINT, Integration::IDENTITY_LINK_URL] as $key) {
            $url = $data[$key] ?? '';
            if ($url !== '' && !IntegrationExchange::isHttpsUrl($url)) {
                throw new LocalizedException(__('Integration callback and identity link URLs must use HTTPS.'));
            }
        }
    }
}
