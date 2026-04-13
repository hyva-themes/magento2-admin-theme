<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Framework\View\Model\Layout;

use Magento\Framework\App\State;
use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Filesystem\File\ReadFactory;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\Url\ScopeResolverInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\File\CollectorInterface;
use Magento\Framework\View\Layout\LayoutCacheKeyInterface;
use Magento\Framework\View\Model\Layout\Update\Validator;
use Psr\Log\LoggerInterface;

class Merge extends \Magento\Framework\View\Model\Layout\Merge
{
    private EventManager $eventManager;

    /**
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        DesignInterface $design,
        ScopeResolverInterface $scopeResolver,
        CollectorInterface $fileSource,
        CollectorInterface $pageLayoutFileSource,
        State $appState,
        FrontendInterface $cache,
        Validator $validator,
        LoggerInterface $logger,
        ReadFactory $readFactory,
        EventManager $eventManager,
        ?ThemeInterface $theme = null,
        $cacheSuffix = '',
        ?LayoutCacheKeyInterface $layoutCacheKey = null,
        ?SerializerInterface $serializer = null,
        ?int $cacheLifetime = null
    ) {
        \Magento\Framework\View\Model\Layout\Merge::__construct(
            $design,
            $scopeResolver,
            $fileSource,
            $pageLayoutFileSource,
            $appState,
            $cache,
            $validator,
            $logger,
            $readFactory,
            $theme,
            $cacheSuffix,
            $layoutCacheKey,
            $serializer,
            $cacheLifetime
        );
        $this->eventManager = $eventManager;
    }

    protected function _loadFileLayoutUpdatesXml()
    {
        $layoutXml = parent::_loadFileLayoutUpdatesXml();
        $this->eventManager->dispatch('load_file_layout_updates_xml_after', ['layoutXml' => $layoutXml]);

        return $layoutXml;
    }
}

