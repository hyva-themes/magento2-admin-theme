<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Routing\BulkInventoryPage;
use Hyva\AdminCompatibility\Model\Routing\ProductBulkAttributePage;
use Hyva\AdminCompatibility\Model\Sales\DocumentCreatePage;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Csp\Api\Data\ModeConfiguredInterface;
use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Mode\ConfigManager;
use Magento\Csp\Model\Mode\Data\ModeConfiguredFactory;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\DesignInterface;

class NativeCsp
{
    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly ModeConfiguredFactory $modeFactory
    ) {
    }

    public function afterGetConfigured(ConfigManager $subject, ModeConfiguredInterface $mode): ModeConfiguredInterface
    {
        return $mode->isReportOnly() && $this->isNative()
            ? $this->modeFactory->create(['reportOnly' => false, 'reportUri' => $mode->getReportUri()])
            : $mode;
    }

    /**
     * Applies to the composite collector that builds the header and to the configuration collector that Magento's
     * InlineUtil reads, so scripts printed through SecureHtmlRenderer on a native page get the nonce the header allows.
     */
    public function afterCollect(PolicyCollectorInterface $subject, array $policies): array
    {
        if (!$this->isNative()) {
            return $policies;
        }

        foreach ($policies as $index => $policy) {
            if ($policy instanceof FetchPolicy && in_array($policy->getId(), ['script-src', 'style-src', 'default-src'], true)) {
                $policies[$index] = new FetchPolicy(
                    id: $policy->getId(),
                    noneAllowed: $policy->isNoneAllowed(),
                    hostSources: $policy->getHostSources(),
                    schemeSources: $policy->getSchemeSources(),
                    selfAllowed: $policy->isSelfAllowed(),
                    nonceValues: $policy->getNonceValues(),
                    hashValues: $policy->getHashes(),
                    dynamicAllowed: $policy->isDynamicAllowed()
                );
            }
        }

        return $policies;
    }

    private function isNative(): bool
    {
        return ($this->request->isGet()
                || ($this->request->isPost() && in_array(strtolower($this->request->getFullActionName()), [
                    DocumentCreatePage::SHIPMENT, ProductBulkAttributePage::ACTION, ...BulkInventoryPage::ACTIONS,
                ], true)))
            && $this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME);
    }
}
