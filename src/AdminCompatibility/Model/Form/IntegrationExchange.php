<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Controller\Adminhtml\Integration\TokensExchange;
use Magento\Integration\Model\Integration;

class IntegrationExchange
{
    private const HEADER = 'X-Hyva-Admin-Integration-Exchange';

    public function __construct(
        private readonly Serialize $serializer,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly IntegrationServiceInterface $integrations,
        private readonly IntegrationDraft $drafts,
        private readonly Validator $formKey,
        private readonly JsonFactory $json,
        private readonly CurrentTheme $currentTheme,
        private readonly array $snapshotProviders = []
    ) {
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared integration exchange contract check.
    public static function supports(array $record): bool
    {
        return (int) ($record[Integration::CONSUMER_ID] ?? 0) > 0
            && self::isHttpsUrl($record[Integration::ENDPOINT] ?? null)
            && self::isHttpsUrl($record[Integration::IDENTITY_LINK_URL] ?? null);
    }

    public function prepare(int $id, array $record): string
    {
        $confirmation = bin2hex(random_bytes(16));
        $this->session->setData($this->key($id), [
            'confirmation' => $confirmation,
            'snapshot' => $this->snapshot($id, $record),
        ]);

        return $confirmation;
    }

    public function aroundExecute(TokensExchange $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        $confirmation = $request instanceof Http ? $request->getHeader(self::HEADER) : false;
        if ($confirmation === false) {
            if (!$this->currentTheme->isSwitchedOn()) {
                return $proceed();
            }
            $id = $this->drafts->id($request->getParam(TokensExchange::PARAM_INTEGRATION_ID));
            if (!$id) {
                return $this->json->create()->setHttpResponseCode(400)->setData(['error' => true]);
            }
            try {
                $record = $this->integrations->get($id);
            } catch (LocalizedException) {
                return $proceed();
            }
            if (!self::isHttpsUrl($record->getData(Integration::ENDPOINT))
                || !self::isHttpsUrl($record->getData(Integration::IDENTITY_LINK_URL))
            ) {
                return $this->json->create()->setHttpResponseCode(400)->setData([
                    'error' => true, 'message' => (string) __('Integration authorization requires HTTPS URLs.'),
                ]);
            }
            return $proceed();
        }

        $id = $this->drafts->id($request->getParam(TokensExchange::PARAM_INTEGRATION_ID));
        if (!$id || !$request->isGet() || !$this->formKey->validate($request)
            || !$this->authorization->isAllowed(TokensExchange::ADMIN_RESOURCE)
        ) {
            return $this->json->create()->setHttpResponseCode(403)->setData(['error' => true]);
        }

        $key = $this->key($id);
        $review = $this->session->getData($key);
        if (!is_array($review) || !is_string($confirmation) || !hash_equals($review['confirmation'], $confirmation)) {
            return $this->json->create()->setHttpResponseCode(409)->setData(['error' => true]);
        }
        $this->session->unsetData($key);

        try {
            $record = $this->integrations->get($id)->getData();
            $reauthorize = (int) $record[Integration::STATUS] !== Integration::STATUS_INACTIVE;
            $matches = self::supports($record) && !$this->drafts->needsPermissionSave($id, (int) $record[Integration::CONSUMER_ID])
                && $request->getParam(TokensExchange::PARAM_REAUTHORIZE) === ($reauthorize ? '1' : '0')
                && hash_equals($review['snapshot'], $this->snapshot($id, $record));
        } catch (LocalizedException) {
            // The reviewed integration can be deleted before confirmation.
            $matches = false;
        }

        return $matches ? $proceed() : $this->json->create()->setHttpResponseCode(409)->setData(['error' => true]);
    }

    private function key(int $id): string
    {
        return 'hyva_admin_integration_exchange_' . (int) $this->session->getUser()?->getId() . '_' . $id;
    }

    private function snapshot(int $id, array $record): string
    {
        $resources = (array) ($record['resource'] ?? []);
        sort($resources, SORT_STRING);

        return hash('sha256', $this->serializer->serialize([
            (int) $record[Integration::CONSUMER_ID], (int) $record[Integration::STATUS],
            $record[Integration::NAME], $record[Integration::ENDPOINT], $record[Integration::IDENTITY_LINK_URL],
            $record['token'] ?? null,
            $resources, array_map(
                static fn (IntegrationSnapshotInterface $provider) => $provider->getSnapshot($id),
                $this->snapshotProviders
            ),
        ]));
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared integration URL validation.
    public static function isHttpsUrl(mixed $url): bool
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, '\\')) {
            return false;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the same PHP URL parser used by the validation above.
        $parts = parse_url($url);
        return $parts && strtolower($parts['scheme'] ?? '') === 'https' && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass']);
    }
}
