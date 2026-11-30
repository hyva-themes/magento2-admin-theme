<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Observer;

use Hyva\AdminHyvaGrid\Model\UpstreamVersion;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Page\Config;

class GridAssets implements ObserverInterface
{
    public function __construct(
        private readonly UpstreamVersion $version,
        private readonly Config $page
    ) {
    }

    public function execute(Observer $observer): void
    {
        if ($this->version->major() !== 2) {
            return;
        }
        $layout = $observer->getData('layout');
        $shell = $layout->getBlock('hyva.admin.assets');
        if (!$shell) {
            return;
        }

        $require = $layout->getBlock('require.js');
        $gridScript = 'Hyva_Admin::js/grid.js';
        if ($require && $require->getTemplate() === 'Hyva_Admin::page/js/require_js.phtml') {
            // The upstream component and the shell must register before the same Alpine runtime starts.
            $gridScript = $require->getData('grid_js_path');
            $runtime = $require->getData('alpinejs_path');
            if ($runtime && $runtime !== 'Hyva_Admin::js/alpine.js') {
                $shell->setData('alpine_runtime', $runtime);
            }
            $require->unsetData('grid_js_path')->unsetData('alpinejs_path');
        } elseif ($require || !isset($this->page->getAssetCollection()->getAll()['Hyva_Admin::css/styles.css'])) {
            return;
        }

        if ($gridScript) {
            $this->page->addPageAsset($gridScript, ['attributes' => ['defer' => 'defer']]);
        }
        $stylesheets = $shell->getData('additional_stylesheets') ?? [];
        $stylesheets['upstream_grid'] = 'Hyva_AdminHyvaGrid::css/grid.css';
        $shell->setData('additional_stylesheets', $stylesheets);
    }
}
