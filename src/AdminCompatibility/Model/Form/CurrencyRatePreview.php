<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\CurrencySymbol\Controller\Adminhtml\System\Currency\FetchRates;
use Magento\CurrencySymbol\Controller\Adminhtml\System\Currency\SaveRates;
use Magento\Directory\Model\Currency\Import\Config as ImportConfig;
use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;

class CurrencyRatePreview
{
    private const ROUTE = 'adminhtml/system_currency/';
    private const FLOW = 'hyva_admin_rate_import';
    private const PROOF = 'hyva_admin_rate_preview';
    private const DISCARD = 'hyva_admin_rate_discard';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly SaveGuard $guard,
        private readonly Session $session,
        private readonly UrlInterface $urls,
        private readonly AuthorizationInterface $authorization,
        private readonly ScopeConfigInterface $config,
        private readonly CurrencyFactory $currencies,
        private readonly ImportConfig $services
    ) {
    }

    public function open(Http $request): ?array
    {
        $flow = $this->drafts->flow($request, self::FLOW);
        $slot = $flow === null ? null : $this->slot($flow);
        if ($slot === null || !$slot->verifies('show', $request->getQueryValue(self::PROOF)) || !$this->isAvailable()
            || $slot->discardIfRequested($request, self::DISCARD) || ($preview = $slot->entry()) === null
        ) {
            return null;
        }

        return ($preview['values']['scope'] ?? null) === $this->scope()
            ? $preview['values'] + ['revision' => $preview['revision'], 'flow' => $flow] : null;
    }

    public function prepare(array $data, ?array $preview): array
    {
        $data['importAction'] = $this->url('fetchRates', $this->drafts->newFlow(), 'import');
        if ($preview) {
            $flow = $preview['flow'];
            $revision = $preview['revision'];
            $data['action'] = $this->url('saveRates', $flow, 'save:' . $revision);
            $data['reset'] = $this->url('index', $flow, 'show', [self::DISCARD => $this->slot($flow)->discardProof(self::DISCARD)]);
        }

        return $data;
    }

    public function aroundExecute(FetchRates|SaveRates $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$this->guard->accepts($request, FetchRates::ADMIN_RESOURCE) || $request->isAjax() || !$this->isAvailable()
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
            || !($flow = $this->drafts->flow($request, self::FLOW))
        ) {
            return $proceed();
        }
        $slot = $this->slot($flow);
        if ($action instanceof FetchRates && $slot->verifies('import', $request->getQueryValue(self::PROOF))) {
            return $this->import($request, $proceed, $flow);
        }
        if ($action instanceof SaveRates && ($preview = $slot->entry()) !== null
            && $slot->verifies('save:' . $preview['revision'], $request->getQueryValue(self::PROOF))
        ) {
            $before = $this->guard->snapshot();
            $result = $proceed();
            if ($this->guard->succeeded($before)) {
                $slot->clear();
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
        $this->slot($flow)->save(['rates' => $rates, 'service' => $service, 'scope' => $this->scope()]);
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

    private function slot(string $flow): DraftSlot
    {
        return $this->drafts->slot(self::FLOW, $flow);
    }

    private function url(string $action, string $flow, string $intent, array $query = []): string
    {
        return $this->urls->getUrl(self::ROUTE . $action, [
            '_query' => [self::FLOW => $flow, self::PROOF => $this->slot($flow)->sign($intent)] + $query,
        ]);
    }
}
