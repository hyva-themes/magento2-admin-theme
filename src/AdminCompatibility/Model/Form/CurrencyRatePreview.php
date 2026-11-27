<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\CurrencySymbol\Controller\Adminhtml\System\Currency\FetchRates;
use Magento\CurrencySymbol\Controller\Adminhtml\System\Currency\SaveRates;
use Magento\Directory\Model\Currency\Import\Config as ImportConfig;
use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;

class CurrencyRatePreview
{
    private const ROUTE = 'adminhtml/system_currency/';
    private const FLOW = 'hyva_admin_rate_import';
    private const PROOF = 'hyva_admin_rate_preview';
    private const DISCARD = 'hyva_admin_rate_discard';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly Validator $validator,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls,
        private readonly AuthorizationInterface $authorization,
        private readonly ManagerInterface $messages,
        private readonly ScopeConfigInterface $config,
        private readonly CurrencyFactory $currencies,
        private readonly ImportConfig $services
    ) {
    }

    public function open(Http $request): ?array
    {
        $flow = $this->flow($request);
        if (!$flow || !$this->validProof($request, $flow, 'show') || !$this->isAvailable()
            || !is_array($preview = $this->data->get($this->key($flow)))
        ) {
            return null;
        }
        $discard = $request->getQueryValue(self::DISCARD);
        if (is_string($discard) && hash_equals($this->sign($flow, 'reset:' . $preview['revision']), $discard)) {
            $this->data->clear($this->key($flow));
            return null;
        }

        return $preview['scope'] === $this->scope() ? $preview + ['flow' => $flow] : null;
    }

    public function prepare(array $data, ?array $preview): array
    {
        $data['importAction'] = $this->url('fetchRates', bin2hex(random_bytes(16)), 'import');
        if ($preview) {
            $flow = $preview['flow'];
            $revision = $preview['revision'];
            $data['action'] = $this->url('saveRates', $flow, 'save:' . $revision);
            $data['reset'] = $this->url('index', $flow, 'show', [self::DISCARD => $this->sign($flow, 'reset:' . $revision)]);
        }

        return $data;
    }

    public function aroundExecute(FetchRates|SaveRates $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$request->isPost() || $request->isAjax() || !$this->isAvailable()
            || !$this->validator->validate($request) || $request->getPostValue('form_key') !== $request->getParam('form_key')
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
            || !($flow = $this->flow($request))
        ) {
            return $proceed();
        }
        if ($action instanceof FetchRates && $this->validProof($request, $flow, 'import')) {
            return $this->import($request, $proceed, $flow);
        }
        if ($action instanceof SaveRates && is_array($preview = $this->data->get($this->key($flow)))
            && $this->validProof($request, $flow, 'save:' . $preview['revision'])
        ) {
            $before = $this->messages->getMessages()->getCountByType(MessageInterface::TYPE_SUCCESS);
            $result = $proceed();
            if ($this->messages->getMessages()->getCountByType(MessageInterface::TYPE_SUCCESS) > $before) {
                $this->data->clear($this->key($flow));
            }

            return $result;
        }

        return $proceed();
    }

    private function import(Http $request, callable $proceed, string $flow): mixed
    {
        $service = $request->getPostValue('rate_services');
        if (!is_string($service) || $request->getParam('rate_services') !== $service
            || !in_array($service, $this->services->getAvailableServices(), true)
        ) {
            return $proceed();
        }

        $previous = $this->session->getRates();
        $previousService = $this->session->getCurrencyRateService();
        $this->session->unsetData('rates')->unsetData('currency_rate_service');
        try {
            $result = $proceed();
            $rates = $this->session->getRates();
            $selected = $this->session->getCurrencyRateService();
        } finally {
            $this->session->setRates($previous)->setCurrencyRateService($previousService);
        }
        if ($selected !== $service) {
            return $result;
        }
        if (!$result instanceof Redirect || !$this->supports($rates)) {
            $this->session->setRates($rates)->setCurrencyRateService($selected);
            return $result;
        }
        $this->data->set($this->key($flow), [
            'rates' => $rates,
            'service' => $service,
            'scope' => $this->scope(),
            'revision' => bin2hex(random_bytes(16)),
        ]);
        $result->setUrl($this->url('index', $flow, 'show'));

        return $result;
    }

    private function supports(mixed $rates): bool
    {
        if ($rates === null) {
            return true;
        }
        if (!is_array($rates)) {
            return false;
        }
        foreach ($rates as $from => $row) {
            if (!preg_match('/\A[A-Z]{3}\z/', (string) $from) || !is_array($row)) {
                return false;
            }
            foreach ($row as $to => $value) {
                if (!preg_match('/\A[A-Z]{3}\z/', (string) $to) || ($value !== null && !is_numeric($value))) {
                    return false;
                }
            }
        }

        return true;
    }

    private function scope(): array
    {
        $currency = $this->currencies->create();
        $base = $currency->getConfigBaseCurrencies();
        $allowed = $currency->getConfigAllowCurrencies();
        sort($base);
        sort($allowed);

        return [$base, $allowed];
    }

    private function isAvailable(): bool
    {
        return $this->config->isSetFlag(SelectTheme::XML_PATH_ENABLED)
            && $this->authorization->isAllowed(FetchRates::ADMIN_RESOURCE);
    }

    private function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[a-f0-9]{32}\z/', $flow) ? $flow : null;
    }

    private function validProof(Http $request, string $flow, string $intent): bool
    {
        $proof = $request->getQueryValue(self::PROOF);

        return is_string($proof) && hash_equals($this->sign($flow, $intent), $proof);
    }

    private function key(string $flow): string
    {
        return self::FLOW . '_' . $flow;
    }

    private function sign(string $flow, string $intent): string
    {
        return $this->encryptor->hash($this->key($flow) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }

    private function url(string $action, string $flow, string $intent, array $query = []): string
    {
        return $this->urls->getUrl(self::ROUTE . $action, [
            '_query' => [self::FLOW => $flow, self::PROOF => $this->sign($flow, $intent)] + $query,
        ]);
    }
}
