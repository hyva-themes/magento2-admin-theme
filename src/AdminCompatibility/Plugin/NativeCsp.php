<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Csp\NativeInlineScripts;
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
    /**
     * @param Http $request
     * @param DesignInterface $design
     * @param ResetTheme $resetTheme
     * @param ModeConfiguredFactory $modeFactory
     * @param NativeInlineScripts $inlineScripts
     */
    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly ModeConfiguredFactory $modeFactory,
        private readonly NativeInlineScripts $inlineScripts
    ) {
    }

    /**
     * Enforce the configured report-only CSP mode on native pages, keeping its report URI.
     *
     * @param ConfigManager $subject
     * @param ModeConfiguredInterface $mode
     * @return ModeConfiguredInterface
     */
    public function afterGetConfigured(ConfigManager $subject, ModeConfiguredInterface $mode): ModeConfiguredInterface
    {
        return $mode->isReportOnly() && $this->isNative()
            ? $this->modeFactory->create(['reportOnly' => false, 'reportUri' => $mode->getReportUri()])
            : $mode;
    }

    /**
     * Rebuild the script and default fetch policies on native pages so their nonces apply.
     *
     * Applies to the composite collector that builds the header and to the configuration collector that Magento's
     * InlineUtil reads, so scripts printed through SecureHtmlRenderer on a native page get the nonce the header allows.
     * Other modules' inline scripts that the native page prints are allowed by the hash of their exact text
     * (`NativeInlineScripts`), in `script-src`, or in `default-src` when there is no `script-src`.
     *
     * @param PolicyCollectorInterface $subject
     * @param array $policies
     * @return array
     */
    public function afterCollect(PolicyCollectorInterface $subject, array $policies): array
    {
        if (!$this->isNative()) {
            return $policies;
        }

        $scriptPolicy = 'default-src';
        foreach ($policies as $policy) {
            if ($policy instanceof FetchPolicy && $policy->getId() === 'script-src') {
                $scriptPolicy = 'script-src';
            }
        }
        foreach ($policies as $index => $policy) {
            // Preserve Magento's style policy, including its inline setting.
            if ($policy instanceof FetchPolicy && in_array($policy->getId(), ['script-src', 'default-src'], true)) {
                $hashes = $policy->getId() === $scriptPolicy
                    ? $policy->getHashes() + $this->inlineScripts->hashes()
                    : $policy->getHashes();
                $policies[$index] = new FetchPolicy(
                    id: $policy->getId(),
                    noneAllowed: $policy->isNoneAllowed(),
                    hostSources: $policy->getHostSources(),
                    schemeSources: $policy->getSchemeSources(),
                    selfAllowed: $policy->isSelfAllowed(),
                    nonceValues: $policy->getNonceValues(),
                    hashValues: $hashes,
                    dynamicAllowed: $policy->isDynamicAllowed()
                );
            }
        }

        return $policies;
    }

    /**
     * Check whether the request renders a native shell page: a GET, or a POST to a page that renders itself.
     *
     * @return bool
     */
    private function isNative(): bool
    {
        return ($this->request->isGet()
                || ($this->request->isPost() && in_array(strtolower($this->request->getFullActionName()), [
                    DocumentCreatePage::SHIPMENT, ProductBulkAttributePage::ACTION, ...BulkInventoryPage::ACTIONS,
                ], true)))
            && $this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME);
    }
}
