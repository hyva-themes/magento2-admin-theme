<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block;

use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Context;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

/**
 * RequireJS configuration for the original Magento pages Hyvä Admin opens. Rendered per request rather than in a
 * requirejs-config.js, whose merged file is static and would load these modules in the admin while it is switched off.
 */
class OriginalPageRequireJs extends AbstractBlock
{
    private const CONFIG = [
        'config' => [
            'mixins' => [
                'Magento_Ui/js/grid/url-filter-applier' => [
                    'Hyva_AdminCompatibility/js/grid/original-filter-state' => true,
                ],
                'Magento_Ui/js/grid/search/search' => [
                    'Hyva_AdminCompatibility/js/grid/original-search-state' => true,
                ],
            ],
        ],
        // Magento's tabs template requires mage/backend/tabs inline while the page is still parsing, before the mixins
        // loader wraps require, so a mixin does not reach it. A map does: the original page loads the corrected widget.
        'map' => [
            '*' => [
                'mage/backend/tabs' => 'Hyva_AdminCompatibility/js/original-tabs',
            ],
            'Hyva_AdminCompatibility/js/original-tabs' => [
                'mage/backend/tabs' => 'mage/backend/tabs',
            ],
        ],
    ];

    public function __construct(
        Context $context,
        private readonly CurrentTheme $currentTheme,
        private readonly SecureHtmlRenderer $secureHtml,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _toHtml(): string
    {
        // Pages rendered by Hyvä Admin's own theme load no RequireJS.
        if (!$this->currentTheme->isSwitchedOn() || $this->currentTheme->isHyva()) {
            return '';
        }

        return $this->secureHtml->renderTag(
            'script',
            [],
            'require.config(' . json_encode(self::CONFIG, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . ');',
            false
        );
    }
}
