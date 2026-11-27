<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Newsletter\Block\Adminhtml\Template as TemplatePage;
use Magento\Newsletter\Block\Adminhtml\Template\Grid;
use Magento\Newsletter\Controller\Adminhtml\Template;
use Psr\Log\LoggerInterface;

class NewsletterTemplates implements SourceInterface, ThemeRouteCapabilityInterface
{
    private const ACTION = 'newsletter_template_index';
    private const STOCK = 'template';
    private const NATIVE = 'hyva.admin.grid';

    private array $grid = [];
    private bool $controllerReady = false;

    public function __construct(
        private readonly Http $request,
        private readonly Response $response,
        private readonly AuthorizationInterface $authorization,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $translator,
        private readonly OriginalPage $originalPage,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->request->getFullActionName() === self::ACTION) {
            $this->controllerReady = true;
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$this->controllerReady || !$request instanceof Http || !$request->isGet() || $request->getQuery('ajax')
            || !$this->authorization->isAllowed(Template::ADMIN_RESOURCE)
        ) {
            return false;
        }
        if ($this->grid) {
            return true;
        }

        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_newsletter_templates']);
            $update->load(['admin-1column', 'default', self::ACTION]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            if ($layout->getChildNames('content')) {
                return false;
            }
            $layout->createBlock(TemplatePage::class, self::STOCK);
            $grid = $this->stockGrid($layout);
            $this->grid = $grid ? ($this->translator->prepare($grid, $request) ?? []) : [];
        } catch (LocalizedException | \InvalidArgumentException $error) {
            $this->logger->debug('Cannot translate the newsletter template grid.', ['exception' => $error]);
        }

        return $this->grid !== [];
    }

    public function aroundRenderLayout(View $view, callable $proceed, $output = '')
    {
        if ($this->request->getFullActionName() !== self::ACTION || !$this->grid) {
            return $proceed($output);
        }
        $layout = $view->getLayout();
        $native = $layout->getBlock(self::NATIVE);
        if (!$native || $native->getData('view_model') !== $this) {
            return $proceed($output);
        }
        if (!$this->stockGrid($layout)) {
            $this->response->setRedirect($this->originalPage->getUrl());

            return $view;
        }
        $layout->getBlock('page.actions.toolbar')->unsetChild('add_button');
        $layout->unsetElement(self::STOCK);

        return $proceed($output);
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    private function stockGrid(LayoutInterface $layout): ?Grid
    {
        $stock = $layout->getBlock(self::STOCK);
        $grid = $stock ? $stock->getChildBlock('grid') : false;
        $toolbar = $layout->getBlock('page.actions.toolbar');
        $button = $toolbar ? $toolbar->getChildBlock('add_button') : false;
        if (!$stock instanceof TemplatePage || !in_array($stock::class, [TemplatePage::class, TemplatePage::class . '\\Interceptor'], true)
            || !$grid instanceof Grid || !in_array($grid::class, [Grid::class, Grid::class . '\\Interceptor'], true)
            || $stock->getTemplate() !== 'Magento_Newsletter::template/list.phtml'
            || $layout->getChildNames(self::STOCK) !== [$grid->getNameInLayout()]
            || !$button || $button->getOnclick() !== "window.location='" . $stock->getCreateUrl() . "'"
        ) {
            return null;
        }

        return $grid;
    }
}
