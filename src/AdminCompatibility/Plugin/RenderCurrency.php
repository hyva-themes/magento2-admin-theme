<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\CurrencyFields;
use Hyva\AdminCompatibility\Model\Form\CurrencyRatePreview;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\StockClass;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Model\Session;
use Magento\CurrencySymbol\Block\Adminhtml\System\Currency;
use Magento\CurrencySymbol\Block\Adminhtml\System\Currencysymbol;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;

class RenderCurrency
{
    private const RATES = 'adminhtml_system_currency_index';
    private const SYMBOLS = 'adminhtml_system_currencysymbol_index';

    private ?array $draft = null;
    private ?array $preview = null;

    public function __construct(
        private readonly Request $request,
        private readonly Session $session,
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly OriginalPage $originalPage,
        private readonly CurrencyFields $fields,
        private readonly CurrencyRatePreview $previews,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function aroundSetLayout(Currency $source, callable $proceed, LayoutInterface $layout): Currency
    {
        if ($this->request->getFullActionName() !== self::RATES || $this->draft !== null) {
            return $proceed($layout);
        }

        $this->draft = [
            'rates' => $this->session->getRates(),
            'currency_rate_service' => $this->session->getCurrencyRateService(),
        ];
        $this->preview = $this->previews->open($this->request);
        if ($this->preview === null) {
            return $proceed($layout);
        }

        $this->session->setRates($this->preview['rates'])->setCurrencyRateService($this->preview['service']);
        try {
            return $proceed($layout);
        } finally {
            $this->restoreSession();
        }
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        $action = $this->request->getFullActionName();
        if (!$response instanceof Response || !in_array($action, [self::RATES, self::SYMBOLS], true) || !$this->isNative()) {
            return $proceed($response);
        }

        $layout = $page->getLayout();
        $rates = $action === self::RATES;
        $class = $rates ? Currency::class : Currencysymbol::class;
        $template = $rates ? 'Magento_CurrencySymbol::system/currency/rates.phtml' : 'Magento_CurrencySymbol::grid.phtml';
        $native = $layout->getBlock($rates ? 'hyva.admin.currency.rates' : 'hyva.admin.currency.symbols');
        $sources = array_values(array_filter(
            $layout->getChildBlocks('content'),
            static fn ($block): bool => $block instanceof $class
        ));
        $source = count($sources) === 1 ? $sources[0] : null;
        $data = null;
        if ($native && $source && StockClass::is($source, $class)
            && $source->getTemplate() === $template && $this->supportsChildren($source, $rates)
        ) {
            $data = $rates ? $this->fields->rates($source) : $this->fields->symbols($source);
        }
        if ($data === null) {
            $this->restoreSession();
            $response->setRedirect($this->originalPage->getUrl());
            return $page;
        }

        if ($rates) {
            $data = $this->previews->prepare($data, $this->preview);
        }
        $native->setData('currency', $data + [
            'options' => $this->authorization->isAllowed('Magento_Config::currency')
                ? $source->getUrl('adminhtml/system_config/edit', ['section' => 'currency', '_fragment' => 'currency_options-link'])
                : null,
        ]);
        $toolbar = $source->getToolbar();
        foreach ($rates ? ['save_button', 'options_button', 'reset_button'] : ['save_button'] as $alias) {
            $button = $toolbar ? $toolbar->getChildBlock($alias) : null;
            if ($button instanceof Button) {
                $layout->unsetElement($button->getNameInLayout());
            }
        }
        $layout->unsetElement($source->getNameInLayout());

        return $proceed($response);
    }

    private function restoreSession(): void
    {
        foreach ($this->draft ?? [] as $key => $value) {
            if ($value === null) {
                $this->session->unsetData($key);
            } else {
                $this->session->setData($key, $value);
            }
        }
    }

    private function supportsChildren(Currency|Currencysymbol $source, bool $rates): bool
    {
        $children = $source->getLayout()->getChildNames($source->getNameInLayout());
        $expected = [];
        foreach ($rates ? ['rates_matrix', 'import_services', 'import_button'] : [] as $alias) {
            $child = $source->getChildBlock($alias);
            if (!$child) {
                return false;
            }
            $expected[] = $child->getNameInLayout();
        }

        return count($children) === count($expected) && !array_diff($children, $expected);
    }

    private function isNative(): bool
    {
        return $this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME);
    }
}
