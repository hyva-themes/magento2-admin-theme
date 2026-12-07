<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\ViewModel;

use Magento\Backend\Model\VersionCheck\VersionComparisonInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DistributionMetadataInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class UpdateNotice implements ArgumentInterface
{
    private const CACHE_KEY = 'hyva_admin_update_notice_';
    private const CACHE_LIFETIME = 1800;
    private const XML_PATH_ENABLED = 'system/version_check/enabled';
    private const XML_PATH_RELEASES_URL = 'system/version_check/releases_url';

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly ScopeConfigInterface $config,
        private readonly ProductMetadataInterface $product,
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /**
     * @return array{version: string, url: string}|null
     */
    public function getNotice(): ?array
    {
        if (!$this->config->isSetFlag(self::XML_PATH_ENABLED)) {
            return null;
        }
        $url = (string) $this->config->getValue(self::XML_PATH_RELEASES_URL);
        if ($url === '') {
            return null;
        }
        $version = $this->getLatestVersion();

        return $version === '' ? null : ['version' => $version, 'url' => $url];
    }

    private function getLatestVersion(): string
    {
        $key = self::CACHE_KEY . hash('sha256', $this->getInstalledVersion());
        // "No update" is stored as an entry of its own: not every cache backend returns an empty value as a hit.
        $cached = json_decode((string) $this->cache->load($key), true);
        if (is_array($cached) && is_string($cached['latest'] ?? null)) {
            return $cached['latest'];
        }
        $version = $this->resolveLatestVersion();
        $this->cache->save(json_encode(['latest' => $version], JSON_THROW_ON_ERROR), $key, [], self::CACHE_LIFETIME);

        return $version;
    }

    private function resolveLatestVersion(): string
    {
        if (!interface_exists(VersionComparisonInterface::class)) {
            return '';
        }
        $comparison = $this->objectManager->get(VersionComparisonInterface::class);

        return $comparison->isUpdateAvailable() ? (string) $comparison->getLatestVersion() : '';
    }

    private function getInstalledVersion(): string
    {
        return $this->product instanceof DistributionMetadataInterface
            ? (string) $this->product->getDistributionVersion()
            : (string) $this->product->getVersion();
    }
}
