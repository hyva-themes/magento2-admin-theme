<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Grid\LayoutProbe;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminCompatibility\Model\Review\EditDraft;
use Hyva\AdminCompatibility\Model\Review\ProductPicker;
use Hyva\AdminCompatibility\Model\Review\ReviewAccess;
use Hyva\AdminCompatibility\Model\Review\ReviewContext;
use Hyva\AdminCompatibility\Model\Review\ReviewFormFields;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Model\StockClass;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Form\Container;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;
use Magento\Review\Block\Adminhtml\Add;
use Magento\Review\Block\Adminhtml\Edit;
use Magento\Review\Block\Adminhtml\Product\Grid as ProductGrid;
use Magento\Review\Controller\Adminhtml\Product\Edit as EditAction;
use Magento\Review\Controller\Adminhtml\Product\NewAction;
use Magento\Review\Helper\Action\Pager;
use Magento\Review\Model\Review;
use Psr\Log\LoggerInterface;

class ReviewFormPage implements SourceInterface, ThemeRouteCapabilityInterface, ArgumentInterface, PageHooksInterface
{
    private const EDIT = 'review_product_edit';
    private const NEW = 'review_product_new';
    private const FORM_BLOCK = 'hyva.admin.review.form';

    private ?array $prepared = null;
    private array $grid = [];
    private array $pendingMessages = [];

    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly ReviewAccess $access,
        private readonly LayoutProbe $probe,
        private readonly Registry $registry,
        private readonly ProductRepositoryInterface $products,
        private readonly ProductPicker $picker,
        private readonly ReviewFormFields $fields,
        private readonly EditDraft $draft,
        private readonly ObjectManagerInterface $objects,
        private readonly OriginalPage $originalPage,
        private readonly RedirectFactory $redirects,
        private readonly ManagerInterface $messages,
        private readonly LoggerInterface $logger,
        private readonly ReviewContext $reviewContext
    ) {
    }

    public function beforeCreate(ResultFactory $factory, $type, array $arguments = []): ?array
    {
        if ($type !== ResultFactory::TYPE_PAGE || !in_array($this->request->getFullActionName(), [self::EDIT, self::NEW], true)) {
            return null;
        }

        $this->pendingMessages = $this->messages->getMessages()->getItems();
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->prepared !== null || $this->grid ? [$type, ['isIsolated' => true] + $arguments] : null;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if ($this->prepared !== null || $this->grid) {
            return true;
        }
        if (!$request instanceof Http || !in_array($request->getFullActionName(), [self::EDIT, self::NEW], true)
            || $request->getParam('ajax') || $this->registry->registry('review_data') !== null
            || $this->registry->registry('ret') !== null
        ) {
            return false;
        }
        $creating = $request->getFullActionName() === self::NEW;
        if (!($creating ? $this->access->canManageAll() : $this->access->canManageReviews())
            || ($context = $this->reviewContext->read($request, $creating)) === null
        ) {
            return false;
        }

        try {
            $layout = $this->probe->build(
                $theme,
                'hyva_admin_review_form',
                ['admin-1column', 'default', $request->getFullActionName()]
            );
            if ($layout->getChildNames('content')) {
                return false;
            }
            if ($creating && !isset($context['product_id'])) {
                $this->grid = $this->picker->prepare($layout->createBlock(ProductGrid::class), $request, $context) ?? [];
                return $this->grid !== [];
            }

            $expected = $creating ? Add::class : Edit::class;
            $container = $layout->createBlock($expected);
            $formBlock = $container->getChildBlock('form');
            $class = $creating
                ? \Magento\Review\Block\Adminhtml\Add\Form::class : \Magento\Review\Block\Adminhtml\Edit\Form::class;
            if (!StockClass::is($container, $expected)
                || !$formBlock || !StockClass::is($formBlock, $class)
                || $container->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
                || $formBlock->getTemplate() !== 'Magento_Backend::widget/form.phtml'
                || $layout->getChildNames($container->getNameInLayout()) !== [$formBlock->getNameInLayout()]
                || !$this->supportsButtons($container, $layout)
            ) {
                return false;
            }
            $review = $creating ? null : $this->registry->registry('review_data');
            if (!$creating && (!$review instanceof Review || !$review->getId() || !$this->access->canEdit($review))) {
                return false;
            }
            $product = $this->products->getById((int) ($review ? $review->getEntityPkValue() : $context['product_id']));
            $draft = $this->draft->prepare($request, $context);
            $editor = $this->fields->prepare($formBlock, $product, $review, $draft['values'] ?? []);
            if ($editor === null || $editor['action'] !== $this->stockAction($container, $context, $creating)) {
                return false;
            }
            $this->prepared = array_intersect_key($draft, ['action' => true, 'reset' => true])
                + $editor + $this->actions($container, $context, $creating);
            // Values of a refused save: the form starts with unsaved changes.
            $this->prepared['draft'] = !empty($draft['values']);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the product review editor.', ['exception' => $error]);
        } finally {
            $this->registry->unregister('review_data');
            $this->registry->unregister('ret');
        }

        return $this->prepared !== null;
    }

    public function afterExecute(EditAction|NewAction $action, ResultInterface $result): ResultInterface
    {
        if (!$result instanceof Page || ($this->prepared === null && !$this->grid)) {
            return $result;
        }
        $layout = $result->getLayout();
        $editor = $layout->getBlock(self::FORM_BLOCK);
        if (!$editor || $editor->getData('view_model') !== $this) {
            return $result;
        }
        $stock = [];
        foreach ($layout->getChildBlocks('content') as $name => $block) {
            if ($name === self::FORM_BLOCK || $name === 'hyva.admin.grid') {
                continue;
            }
            if ($block instanceof Add || $block instanceof Edit || $block instanceof ProductGrid) {
                $stock[] = $block;
            } else {
                return $this->redirects->create()->setUrl($this->originalPage->getUrl());
            }
        }
        if (count($stock) !== ($action instanceof NewAction ? 2 : 1)) {
            return $this->redirects->create()->setUrl($this->originalPage->getUrl());
        }
        foreach ($layout->getAllBlocks() as $block) {
            if (in_array($block, $stock, true)
                || ($block instanceof ToolbarButton && in_array($block->getContext(), $stock, true))
            ) {
                $layout->unsetElement($block->getNameInLayout());
            }
        }
        $layout->unsetElement($this->grid ? self::FORM_BLOCK : 'hyva.admin.grid');
        $layout->initMessages();
        $messages = $layout->getMessagesBlock();
        foreach ($this->pendingMessages as $message) {
            if (!in_array($message, $messages->getMessageCollection()->getItems(), true)) {
                $messages->addMessage($message);
            }
        }

        return $result;
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function stockAction(Container $block, array $context, bool $creating): string
    {
        if ($creating) {
            return $block->getUrl('review/product/post');
        }
        $params = ['id' => $context['id'], 'ret' => $context['ret'] ?? null] + $context;

        return $block->getUrl('review/product/save', $params);
    }

    private function actions(Container $block, array $context, bool $creating): array
    {
        $pending = isset($context['ret']);
        $backRoute = $pending ? 'review/product/pending' : 'review/product/index';
        $backParams = [];
        if (!$pending && !empty($context['customerId']) && $this->authorization->isAllowed('Magento_Customer::manage')) {
            $backRoute = 'customer/index/edit';
            $backParams = ['id' => $context['customerId'], 'active_tab' => 'review'];
        } elseif (!$pending && !empty($context['productId']) && $this->authorization->isAllowed('Magento_Catalog::products')) {
            $backRoute = 'catalog/product/edit';
            $backParams = ['id' => $context['productId']];
        }
        $back = $block->getUrl($backRoute, $backParams);
        if ($creating) {
            return [
                'backUrl' => $block->getUrl('review/product/new', array_diff_key($context, ['product_id' => true])),
                'backLabel' => __('Choose another product'),
                'reset' => $block->getUrl('review/product/new', $context),
                'returnToPending' => $pending,
            ];
        }

        $params = isset($context['ret']) ? ['ret' => $context['ret']] : [];
        $id = $context['id'];
        $pager = $this->objects->get(Pager::class);
        $pager->setStorageId('reviews');
        $navigation = [];
        foreach ([
            ['previous', $pager->getPreviousItemId($id), __('Previous review'), __('Save and Previous')],
            ['next', $pager->getNextItemId($id), __('Next review'), __('Save and Next')],
        ] as [$direction, $target, $label, $saveLabel]) {
            if ($target) {
                $navigation[] = [
                    'direction' => $direction,
                    'id' => (int) $target,
                    'url' => $block->getUrl('review/product/edit', ['id' => $target] + $params),
                    'label' => $label,
                    'saveLabel' => $saveLabel,
                ];
            }
        }

        return [
            'backUrl' => $back,
            'backLabel' => __('Back'),
            'reset' => $block->getUrl('review/product/edit', $context),
            'navigation' => $navigation,
            'deletePost' => [
                'url' => $block->getUrl('review/product/delete', ['id' => $id] + $params),
                'label' => __('Delete Review'),
                'prompt' => __('Are you sure you want to do this?'),
            ],
        ];
    }

    private function supportsButtons(Container $container, LayoutInterface $layout): bool
    {
        $known = ['back', 'reset', 'save', 'delete', 'previous', 'next', 'save_and_previous', 'save_and_next'];
        foreach ($layout->getAllBlocks() as $block) {
            if ($block instanceof ToolbarButton && $block->getContext() === $container) {
                $key = (string) $block->getButtonItem()?->getButtonKey();
                if (!in_array(preg_replace('/_button$/', '', $key), $known, true)) {
                    return false;
                }
            }
        }
        return true;
    }
}
