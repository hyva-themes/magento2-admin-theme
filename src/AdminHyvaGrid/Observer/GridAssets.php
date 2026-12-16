<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Observer;

use Hyva\Admin\Block\Adminhtml\HyvaGrid;
use Hyva\AdminHyvaGrid\Model\GridSource;
use Hyva\AdminHyvaGrid\Model\UpstreamVersion;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Page\Config;

class GridAssets implements ObserverInterface
{
    private const UPSTREAM_STYLES = 'Hyva_Admin::css/styles.css';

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

        $assets = $this->page->getAssetCollection();
        $upstreamStyles = isset($assets->getAll()[self::UPSTREAM_STYLES]);
        $listing = $layout->getBlock('hyva.admin.grid');
        $source = $listing ? $listing->getData('view_model') : null;
        if ($source instanceof GridSource) {
            $grids = array_filter(
                $layout->getChildBlocks('hyva.admin.content'),
                static fn ($child) => $child instanceof HyvaGrid
            );
            $grid = reset($grids);
            if (count($grids) === 1 && $source->supports($grid)) {
                // Keep the upstream block around the listing for its ACL and export registration.
                $layout->setChild($grid->getNameInLayout(), 'hyva.admin.grid', 'listing');
                $grid->setTemplate('Hyva_AdminHyvaGrid::listing.phtml');
                $assets->remove(self::UPSTREAM_STYLES);
                return;
            }
            $layout->unsetElement('hyva.admin.grid');
        }
        // The compatibility shell already imports page stylesheets into its magento-legacy layer.
        if ($upstreamStyles && !$shell->getData('compatibility')) {
            $assets->remove(self::UPSTREAM_STYLES);
            $this->addStylesheet($shell, 'upstream_grid_styles', 'Hyva_AdminHyvaGrid::css/upstream-styles.css');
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
        } elseif ($require || !$upstreamStyles) {
            return;
        }

        if ($gridScript) {
            $this->page->addPageAsset($gridScript, ['attributes' => ['defer' => 'defer']]);
        }
        $this->addStylesheet($shell, 'upstream_grid', 'Hyva_AdminHyvaGrid::css/grid.css');
    }

    private function addStylesheet(DataObject $shell, string $key, string $file): void
    {
        $stylesheets = $shell->getData('additional_stylesheets') ?? [];
        $stylesheets[$key] = $file;
        $shell->setData('additional_stylesheets', $stylesheets);
    }
}
