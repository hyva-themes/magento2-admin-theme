<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Config\Model\Config\Reader\Source\Deployed\DocumentRoot;
use Magento\Framework\DataObject;
use Magento\Framework\Filesystem;
use Magento\Sitemap\Block\Adminhtml\Grid\Renderer\Link;
use Magento\Sitemap\Model\Sitemap;

class SitemapLink implements LegacyRendererInterface
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly DocumentRoot $documentRoot
    ) {
    }

    public function supports(Column $column): bool
    {
        return !$column->getIndex() && !$column->getFilter() && !$column->getSortable()
            && StockClass::is($column->getRenderer(), Link::class);
    }

    public function getCell(): string
    {
        return 'link';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        if (!$item instanceof Sitemap) {
            return null;
        }
        $path = $item->getSitemapPath();
        $filename = $item->getSitemapFilename();
        $url = $item->getSitemapUrl($path, $filename);
        $directory = $this->filesystem->getDirectoryRead($this->documentRoot->getPath());

        return [
            'label' => $url,
            'code' => '',
            'url' => $directory->isFile(ltrim($path . $filename, '/')) ? $url : '',
        ];
    }
}
