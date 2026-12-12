<?php

declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\State;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Model\Theme\Registration;

$site = getcwd();
if (!preg_match('~^/tmp/hyva-admin-prototype\.[A-Za-z0-9]+$~D', $site)
    // phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
    || (require $site . '/app/etc/env.php')['db']['connection']['default']['dbname'] !== 'prototype') {
    throw new RuntimeException('Expected the disposable Magento database.');
}
// phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
require $site . '/app/bootstrap.php';
$objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objects->get(State::class)->setAreaCode('adminhtml');
$objects->get(Registration::class)->register();
$themes = $objects->get(ThemeProviderInterface::class);
$stores = array_values($objects->get(StoreManagerInterface::class)->getStores());
if (count($stores) < 2) {
    throw new RuntimeException('The CMS preview selector fixture needs two store views.');
}
$writer = $objects->get(WriterInterface::class);
foreach (['frontend/Hyva/default', 'frontend/Prototype/preview'] as $index => $theme) {
    $id = $themes->getThemeByFullPath($theme)->getId();
    if (!$id) {
        throw new RuntimeException('Cannot register fixture theme ' . $theme);
    }
    $writer->save('design/theme/theme_id', $id, 'stores', (int) $stores[$index]->getId());
}
$objects->get(ReinitableConfigInterface::class)->reinit();
