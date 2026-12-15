<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\CurrencySymbol\Block\Adminhtml\System\Currency;
use Magento\CurrencySymbol\Block\Adminhtml\System\Currency\Rate\Matrix;
use Magento\CurrencySymbol\Block\Adminhtml\System\Currency\Rate\Services;
use Magento\CurrencySymbol\Block\Adminhtml\System\Currencysymbol;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Html\Select;

class CurrencyFields
{
    public function rates(Currency $block): ?array
    {
        $matrix = $block->getChildBlock('rates_matrix');
        $services = $block->getChildBlock('import_services');
        if (!$this->matches($matrix, Matrix::class, 'Magento_CurrencySymbol::system/currency/rate/matrix.phtml')
            || !$this->matches($services, Services::class, 'Magento_CurrencySymbol::system/currency/rate/services.phtml')
        ) {
            return null;
        }
        $options = $services->getChildBlock('import_services');
        if (!StockClass::is($options, Select::class)
            || $options->getName() !== 'rate_services' || $options->getOnchange() || $options->getExtraParams()
        ) {
            return null;
        }

        $base = $matrix->getDefaultCurrencies();
        $allowed = $matrix->getAllowedCurrencies();
        $previous = $matrix->getOldRates();
        $import = $matrix->getNewRates();
        if (!is_array($base) || !is_array($allowed) || !is_array($previous) || ($import && !is_array($import))) {
            return null;
        }
        $rates = $import ?: $previous;
        $rows = [];
        foreach ($base as $from) {
            if (!$this->code($from) || (isset($rates[$from]) && !is_array($rates[$from]))) {
                return null;
            }
            foreach ($rates[$from] ?? [] as $to => $value) {
                $old = $previous[$from][$to] ?? null;
                if (!$this->code($to) || !in_array($to, $allowed, true)
                    || ($value !== null && !is_scalar($value)) || ($old !== null && !is_scalar($old))
                ) {
                    return null;
                }
                $rows[$from][] = [
                    'to' => $to,
                    'value' => $from === $to ? '1.0000' : (string) ($value > 0 ? $value : ($old ?? '')),
                    'previous' => $import && $from !== $to && $old !== null ? (string) $old : null,
                ];
            }
        }
        $services = $options->getOptions();
        if (!is_array($services)) {
            return null;
        }
        foreach ($services as $option) {
            if (!is_array($option) || !is_scalar($option['value'] ?? null) || !$this->text($option['label'] ?? null)
                || array_diff_key($option, ['value' => true, 'label' => true])
            ) {
                return null;
            }
        }

        return [
            'rows' => $rows,
            'services' => $services,
            'selectedService' => is_scalar($options->getValue()) ? (string) $options->getValue() : '',
            'action' => $matrix->getRatesFormAction(),
            'importAction' => $block->getImportFormAction(),
            'reset' => $block->getUrl('adminhtml/system_currency/index'),
            // Imported rates are shown before they are saved: the form starts with unsaved changes.
            'draft' => (bool) $import,
        ];
    }

    public function symbols(Currencysymbol $block): ?array
    {
        $symbols = $block->getCurrencySymbolsData();
        if (!is_array($symbols)) {
            return null;
        }
        foreach ($symbols as $code => $data) {
            if (!$this->code($code) || !is_array($data) || !$this->text($data['displayName'] ?? null)
                || !$this->text($data['displaySymbol'] ?? null) || !$this->text($data['parentSymbol'] ?? null)
                || !is_bool($data['inherited'] ?? null)
            ) {
                return null;
            }
        }

        return ['rows' => $symbols, 'action' => $block->getFormActionUrl(), 'inheritLabel' => $block->getInheritText()];
    }

    private function code(mixed $code): bool
    {
        return is_string($code) && (bool) preg_match('/\A[A-Z]{3}\z/', $code);
    }

    private function text(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }

    private function matches(mixed $block, string $class, string $template): bool
    {
        return StockClass::is($block, $class)
            && $block->getTemplate() === $template;
    }
}
