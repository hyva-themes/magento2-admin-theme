<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Grid counts ("18,930 records", "Select all 18,930 results") in the admin locale, and that locale as a BCP 47 tag
 * for the scripts that write counts in the browser (Intl.NumberFormat).
 */
class GridNumber implements ArgumentInterface
{
    private ?\NumberFormatter $formatter = null;

    public function __construct(private readonly ResolverInterface $localeResolver)
    {
    }

    public function format(int $number): string
    {
        $this->formatter ??= new \NumberFormatter($this->localeResolver->getLocale(), \NumberFormatter::DECIMAL);
        $text = $this->formatter->format($number);

        return is_string($text) ? $text : (string) $number;
    }

    public function languageTag(): string
    {
        return str_replace('_', '-', (string) $this->localeResolver->getLocale());
    }
}
