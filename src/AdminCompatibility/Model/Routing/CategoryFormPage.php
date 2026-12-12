<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Category\DraftContext;
use Hyva\AdminCompatibility\Model\Category\Form;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Backend\Model\Session;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Category\Add;
use Magento\Catalog\Controller\Adminhtml\Category\Edit;
use Magento\Catalog\Model\Category;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class CategoryFormPage implements RouteCapabilityInterface, PageHooksInterface
{
    public const EDIT_ACTION = 'catalog_category_edit';
    public const ADD_ACTION = 'catalog_category_add';

    private mixed $draft = null;
    private ?string $recoveryToken = null;
    private ?array $prepared = null;
    private array $messagesBeforeView = [];

    public function __construct(
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly Session $session,
        private readonly DraftStore $drafts,
        private readonly Form $form,
        private readonly CategoryRepositoryInterface $categories,
        private readonly LoggerInterface $logger,
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly ManagerInterface $messages,
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    public function aroundExecute(Add|Edit $action, callable $proceed): ResultInterface
    {
        $stock = $this->session->getCategoryData();
        $this->draft = $stock;
        $this->messagesBeforeView = $this->messages->getMessages()->getItems();
        $this->restoreDraft($action);
        try {
            $result = $proceed();
        } finally {
            if ($this->recoveryToken !== null) {
                $this->session->setCategoryData($stock);
            }
        }
        if (!$result instanceof Page || !$this->messagesBeforeView || $this->prepared === null) {
            return $result;
        }
        $layout = $result->getLayout();
        if (!$layout->getBlock('hyva.admin.category.editor')) {
            return $result;
        }
        $block = $layout->getMessagesBlock();
        foreach ($this->messagesBeforeView as $message) {
            if (!in_array($message, $block->getMessageCollection()->getItems(), true)) {
                $block->addMessage($message);
            }
        }

        return $result;
    }

    private function restoreDraft(Add|Edit $action): void
    {
        $target = DraftContext::fromRequest($this->request);
        $reset = $this->drafts->token($this->request->getQuery(DraftContext::RESET));
        $token = $reset ?? $this->drafts->token($this->request->getQuery(DraftContext::RETRY));
        if ($target === null || $token === null || ($action instanceof Edit) !== isset($target['id'])
            || !$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)
        ) {
            return;
        }
        $slot = $this->drafts->slot(DraftContext::DRAFT, ...DraftContext::owner($target));
        $stored = $slot->claim($token);
        if ($stored === null) {
            return;
        }
        if ($reset !== null) {
            $slot->clear();
            return;
        }
        if (is_array($stored['data'] ?? null) && DraftContext::fromPost($stored['data']) === $target) {
            $this->recoveryToken = $token;
            $this->draft = $stored['data'];
            $this->session->setCategoryData($this->draft);
        }
    }

    public function beforeCreate(PageFactory|ResultFactory $factory, $type = null, array $arguments = []): ?array
    {
        $action = $this->request->getFullActionName();
        $categoryPage = ($factory instanceof PageFactory && $action === self::EDIT_ACTION)
            || ($factory instanceof ResultFactory && $action === self::ADD_ACTION && $type === ResultFactory::TYPE_PAGE);
        if ($categoryPage
            && !$this->request->getParam('isAjax')
            && $this->registry->registry('current_category') instanceof Category
        ) {
            // Category controllers initialize the registry after the initial admin design load.
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            if ($this->prepared !== null) {
                return [$type ?? false, ['isIsolated' => true] + $arguments];
            }
        }

        return null;
    }

    public function prepare(RequestInterface $request): bool
    {
        $draft = $this->draft ?: [];
        if (!is_array($draft) || $request->getParam('isAjax')
            || !$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)
        ) {
            return false;
        }

        $category = $this->registry->registry('current_category');
        $store = $request->getParam('store', 0);
        if (!$category instanceof Category
            || !is_scalar($store) || !ctype_digit((string) $store)
            || (int) $category->getStoreId() !== (int) $store
        ) {
            return false;
        }

        try {
            if ($this->prepared !== null) {
                return true;
            }

            $id = $request->getParam('id');
            if ($this->request->getFullActionName() === self::ADD_ACTION) {
                $parentId = $request->getParam('parent');
                if ($id !== null || $request->getParam('entity_id') !== null || $category->getId() || (int) $store !== 0
                    || !is_scalar($parentId) || !ctype_digit((string) $parentId) || (int) $parentId < Category::TREE_ROOT_ID
                ) {
                    return false;
                }
                $this->prepared = $this->form->prepare($category, $this->categories->get((int) $parentId, 0), $draft);
            } elseif (is_scalar($id) && ctype_digit((string) $id) && (int) $id >= 2
                && (int) $category->getId() === (int) $id
            ) {
                $this->prepared = $this->form->prepare($category, draft: $draft);
            }
        } catch (NoSuchEntityException) {
            return false;
        } catch (\Throwable $error) {
            $this->diagnostics->record('form-preparation-failed', ['component' => 'category_form']);
            $this->logger->warning('Hyvä Admin could not prepare the category form.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared === null ? null : $this->prepared + ['recoveryToken' => $this->recoveryToken];
    }
}
