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
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Text\ListText;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;
use Magento\Review\Block\Adminhtml\Grid as ReviewGrid;
use Magento\Review\Block\Adminhtml\Main;
use Magento\Review\Block\Adminhtml\Rss\Grid\Link as RssLink;
use Magento\Review\Controller\Adminhtml\Product;
use Magento\Review\Controller\Adminhtml\Product\Index;
use Magento\Review\Controller\Adminhtml\Product\Pending;
use Psr\Log\LoggerInterface;

class ReviewListings implements SourceInterface, ThemeRouteCapabilityInterface
{
    private const INDEX = 'review_product_index';
    private const PENDING = 'review_product_pending';
    private const PENDING_ACL = 'Magento_Review::pending';
    private const PENDING_KEY = 'usePendingFilter';

    private array $grid = [];
    private array $actions = [];
    private array $pendingMessages = [];

    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $translator,
        private readonly OriginalPage $originalPage,
        private readonly RedirectFactory $redirects,
        private readonly ManagerInterface $messages,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeCreate(ResultFactory $factory, $type, array $arguments = []): ?array
    {
        if ($type !== ResultFactory::TYPE_PAGE
            || !in_array($this->request->getFullActionName(), [self::INDEX, self::PENDING], true)
        ) {
            return null;
        }

        $this->pendingMessages = $this->messages->getMessages()->getItems();
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->grid ? [$type, ['isIsolated' => true] + $arguments] : null;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if ($this->grid) {
            return true;
        }
        if (!$request instanceof Http || $request->getParam('ajax')) {
            return false;
        }
        $action = $request->getFullActionName();
        $pending = $action === self::PENDING;
        if ((!($pending && $this->authorization->isAllowed(self::PENDING_ACL))
                && !$this->authorization->isAllowed(Product::ADMIN_RESOURCE))
            || ($params = $this->context($request)) === null
        ) {
            return false;
        }
        $registered = $pending && $this->registry->registry(self::PENDING_KEY) === null;
        if ($registered) {
            $this->registry->register(self::PENDING_KEY, true);
        }

        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_reviews']);
            $update->load(['admin-1column', 'default', $action]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            if ($layout->getChildNames('content') || ($rss = $this->rss($layout)) === null) {
                return false;
            }

            $main = $layout->createBlock(Main::class);
            $grid = $main->getChildBlock('grid');
            $create = $this->createAction($main, $layout, $pending);
            if ($create === null || !$grid instanceof ReviewGrid
                || !in_array($grid::class, [ReviewGrid::class, ReviewGrid::class . '\\Interceptor'], true)
                || $layout->getChildNames($main->getNameInLayout()) !== [$grid->getNameInLayout()]
            ) {
                return false;
            }
            $grid->setProductId($params['productId'] ?? null);
            $grid->setCustomerId($params['customerId'] ?? null);
            $data = $this->translator->prepare($grid, $request);
            if ($data !== null) {
                $this->grid = $data + ['routeParams' => $params];
                $this->actions = array_merge($create, $rss);
            }
        } catch (LocalizedException | \InvalidArgumentException $error) {
            $this->logger->debug('Cannot translate the review grid.', ['exception' => $error]);
        } finally {
            if ($registered) {
                $this->registry->unregister(self::PENDING_KEY);
            }
        }

        return $this->grid !== [];
    }

    public function afterExecute(Index|Pending $action, ResultInterface $page): ResultInterface
    {
        if (!$page instanceof Page || !$this->grid) {
            return $page;
        }
        $layout = $page->getLayout();
        $native = $layout->getBlock('hyva.admin.grid');
        if (!$native || $native->getData('view_model') !== $this) {
            return $page;
        }
        $stock = array_filter($layout->getChildBlocks('content'), static fn ($child): bool => $child !== $native);
        $main = reset($stock);
        if (count($stock) !== 1 || !$main instanceof Main
            || $this->createAction($main, $layout, $action instanceof Pending) === null
        ) {
            return $this->redirects->create()->setUrl($this->originalPage->getUrl());
        }
        foreach ($this->buttons($main, $layout) as $button) {
            $layout->unsetElement($button->getNameInLayout());
        }
        $layout->unsetElement($main->getNameInLayout());
        $layout->initMessages();
        $messages = $layout->getMessagesBlock();
        foreach ($this->pendingMessages as $message) {
            if (!in_array($message, $messages->getMessageCollection()->getItems(), true)) {
                $messages->addMessage($message);
            }
        }

        return $page;
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    public function getActions(): array
    {
        return $this->actions;
    }

    private function context(RequestInterface $request): ?array
    {
        $params = [];
        foreach (['productId', 'customerId'] as $key) {
            $value = $request->getParam($key);
            if ($value === null) {
                continue;
            }
            if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value) || (int) $value < 0) {
                return null;
            }
            if ((int) $value > 0) {
                $params[$key] = (int) $value;
            }
        }

        return $params;
    }

    private function createAction(Main $main, LayoutInterface $layout, bool $pending): ?array
    {
        if (!in_array($main::class, [Main::class, Main::class . '\\Interceptor'], true)
            || $main->getTemplate() !== 'Magento_Backend::widget/grid/container.phtml'
        ) {
            return null;
        }
        $buttons = $this->buttons($main, $layout);
        if (!$buttons) {
            return [];
        }
        $button = reset($buttons)->getButtonItem();
        $url = $main->getUrl('review/product/new');
        if ($pending || count($buttons) !== 1 || $button?->getButtonKey() !== 'add_button'
            || $button->getOnclick() !== "setLocation('" . $url . "')"
        ) {
            return null;
        }

        return [['url' => $url, 'label' => $main->getAddButtonLabel(), 'variant' => 'primary']];
    }

    private function rss(LayoutInterface $layout): ?array
    {
        $container = $layout->getBlock('grid.bottom.links');
        if (!$container) {
            return [];
        }
        $link = $layout->getBlock('grid.rss.link');
        if (!$container instanceof ListText || !$link instanceof RssLink
            || !in_array($link::class, [RssLink::class, RssLink::class . '\\Interceptor'], true)
            || $link->getTemplate() !== 'Magento_Review::rss/grid/link.phtml'
            || $layout->getChildNames('grid.bottom.links') !== ['grid.rss.link']
        ) {
            return null;
        }

        $url = $link->isRssAllowed() ? $link->getLink() : null;

        return $url ? [['url' => $url, 'label' => $link->getLabel(), 'variant' => 'secondary']] : [];
    }

    private function buttons(Main $main, LayoutInterface $layout): array
    {
        return array_filter($layout->getAllBlocks(), static fn ($block): bool =>
            $block instanceof ToolbarButton && $block->getContext() === $main);
    }
}
