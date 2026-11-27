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
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Block\Adminhtml\Product\Attribute as AttributeContainer;
use Magento\Catalog\Block\Adminhtml\Product\Attribute\Grid;
use Magento\Catalog\Controller\Adminhtml\Product\Attribute;
use Magento\Catalog\Controller\Adminhtml\Product\Attribute\Index;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;
use Psr\Log\LoggerInterface;

class ProductAttributes implements SourceInterface, ThemeRouteCapabilityInterface
{
    private array $grid = [];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $translator,
        private readonly OriginalPage $originalPage,
        private readonly RedirectFactory $redirects,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if ($this->grid) {
            return true;
        }
        if (!$request instanceof Http || $request->getParam('popup') || $request->getParam('ajax')
            || !$this->authorization->isAllowed(Attribute::ADMIN_RESOURCE)
        ) {
            return false;
        }

        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_product_attributes']);
            $update->load(['admin-1column', 'default', $request->getFullActionName()]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            if ($layout->getChildNames('content')) {
                return false;
            }
            $container = $layout->createBlock(AttributeContainer::class);
            $grid = $container instanceof AttributeContainer ? $container->getChildBlock('grid') : null;
            if (!$this->supportsContainer($container, $layout) || !$grid instanceof Grid
                || !in_array($grid::class, [Grid::class, Grid::class . '\\Interceptor'], true)
            ) {
                return false;
            }
            $this->grid = $this->translator->prepare($grid, $request) ?? [];
        } catch (LocalizedException | \InvalidArgumentException $exception) {
            $this->logger->debug('Cannot translate the product attributes grid.', ['exception' => $exception]);
        }

        return $this->grid !== [];
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    public function afterExecute(Index $action, Page $page): Page|Redirect
    {
        if (!$this->grid) {
            return $page;
        }
        $layout = $page->getLayout();
        $native = $layout->getBlock('hyva.admin.grid');
        if (!$native || $native->getData('view_model') !== $this) {
            return $page;
        }
        $stock = array_filter($layout->getChildBlocks('content'), static fn ($child): bool => $child !== $native);
        $container = reset($stock);
        if (count($stock) !== 1 || !$this->supportsContainer($container, $layout)) {
            return $this->redirects->create()->setUrl($this->originalPage->getUrl());
        }

        foreach ($this->toolbarButtons($container, $layout) as $button) {
            $layout->unsetElement($button->getNameInLayout());
        }
        $layout->unsetElement($container->getNameInLayout());

        return $page;
    }

    private function supportsContainer(mixed $container, LayoutInterface $layout): bool
    {
        if (!$container instanceof AttributeContainer
            || !in_array($container::class, [AttributeContainer::class, AttributeContainer::class . '\\Interceptor'], true)
            || $container->getTemplate() !== 'Magento_Backend::widget/grid/container.phtml'
            || $container->getCreateUrl() !== $container->getUrl('catalog/product_attribute/new')
            || !($grid = $container->getChildBlock('grid'))
        ) {
            return false;
        }
        $buttons = $this->toolbarButtons($container, $layout);
        $addButton = reset($buttons);
        $item = $addButton ? $addButton->getButtonItem() : null;

        return $layout->getChildNames($container->getNameInLayout()) === [$grid->getNameInLayout()]
            && count($buttons) === 1 && $item?->getButtonKey() === 'add_button'
            && $item->getOnclick() === "setLocation('" . $container->getCreateUrl() . "')";
    }

    private function toolbarButtons(AttributeContainer $container, LayoutInterface $layout): array
    {
        return array_filter($layout->getAllBlocks(), static fn ($block): bool =>
            $block instanceof ToolbarButton && $block->getContext() === $container);
    }
}
