<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\EditConflictDraft;
use Hyva\AdminCompatibility\Model\Product\EditRevision;
use Hyva\AdminCompatibility\Model\Product\Form;
use Hyva\AdminCompatibility\Model\Product\RejectedSave;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSave;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSaveRequest;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\View\Result\Page;
use Magento\Catalog\Controller\Adminhtml\Product\Builder;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class ProductEditSave
{
    public function __construct(
        private readonly EditRevision $revisions,
        private readonly Builder $builder,
        private readonly PageFactory $pages,
        private readonly StoreManagerInterface $stores,
        private readonly Form $form,
        private readonly EditConflictDraft $conflictDraft,
        private readonly RejectedSave $rejected,
        private readonly DataPersistorInterface $drafts,
        private readonly RedirectFactory $redirects,
        private readonly ManagerInterface $messages,
        private readonly Validator $formKey,
        private readonly LoggerInterface $logger,
        private readonly LockManagerInterface $locks,
        private readonly CurrentTheme $currentTheme,
        private readonly NativeSaveRequest $nativeRequest,
        private readonly NativeSave $nativeSave
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        try {
            return $this->save($proceed);
        } finally {
            $this->keepNativeDraft();
        }
    }

    /**
     * Magento's controller keeps the request it was given for the form after a rejected save: the editor's request
     * goes back to the editor instead (NativeSave).
     *
     * @return void
     */
    private function keepNativeDraft(): void
    {
        $native = $this->nativeSave->nativeOf($this->drafts->get('catalog_product'));
        if ($native !== null) {
            $this->drafts->set('catalog_product', $native);
        }
    }

    /**
     * Check the editor's revision, then save.
     *
     * @param callable $proceed
     * @return mixed
     */
    private function save(callable $proceed): mixed
    {
        $request = $this->nativeRequest;
        if (!$request instanceof Http || !$request->isPost() || !$request->getParam('id') || !$this->formKey->validate($request)) {
            return $proceed();
        }
        $original = $request->getPostValue();
        $post = $original;
        $token = $post[EditRevision::FIELD] ?? null;
        if ($token === null && !$this->currentTheme->isSwitchedOn()) {
            return $proceed();
        }
        unset($post[EditRevision::FIELD]);
        $lock = 'hyva_admin_product_save_' . (int) $request->getParam('id');
        if (!$this->locks->lock($lock, 2)) {
            return $this->reject(
                $request,
                $post,
                (string) __('Another save is still running. Review your changes and try again.'),
                is_string($token) ? $token : null
            );
        }
        try {
            $checkedRevision = null;
            if ($token !== null) {
                // The saved product is compared as it is stored. Magento's builder plugin would apply the options a
                // configurations change posts (attributes), and the stored variants have no values for an added one.
                $stored = $post;
                unset($stored['attributes']);
                $request->setPostValue($stored);
                $product = $this->builder->build($request);
                $request->setPostValue($post);
                $revision = is_string($token) ? $this->revisions->read($product, $token) : null;
                $fresh = $revision && is_array($post['product'] ?? null) ? $this->freshForm($product) : null;
                if ($fresh === null || $revision['structure'] !== $fresh['structuralRevision']) {
                    return $this->review($request, $post, $revision, (bool) $product->getId());
                }
                $conflicts = $this->revisions->merge($product, $fresh, $revision, $post);
                if ($conflicts) {
                    if (!$this->rejected->appliesTo($product) || $this->rejected->restore($product, $fresh, $post) === null) {
                        return $this->review($request, $post, $revision, true);
                    }
                    return $this->reject($request, $post, (string) __(
                        'Another editor changed %1. Your draft is still in the form. Review these fields and save again to use your values.',
                        implode(', ', $conflicts)
                    ), $this->revisions->issue($product, $fresh));
                }
                $checkedRevision = $this->revisions->issue($product, $fresh);
                $request->setPostValue($post);
            }
            $result = $proceed();
            $this->keepNativeDraft();
            if ($checkedRevision !== null && $result instanceof Redirect && isset($post[RejectedSave::PROOF])) {
                $failed = $this->drafts->get('catalog_product');
                if (($failed[RejectedSave::PROOF] ?? null) === $post[RejectedSave::PROOF]
                    && $this->rejected->appliesTo($product) && $this->rejected->restore($product, $fresh, $failed) !== null
                ) {
                    $this->drafts->clear('catalog_product');
                    return $this->draftRedirect($result, $request, $failed, $checkedRevision);
                }
            }
            return $result;
        } finally {
            if ($token !== null) {
                $request->setPostValue($original);
            }
            $this->locks->unlock($lock);
        }
    }

    private function freshForm(Product $product): ?array
    {
        $previousStore = $this->stores->getStore()->getId();
        $unrelatedDraft = $this->drafts->get('catalog_product');
        if ($unrelatedDraft !== null) {
            $this->drafts->clear('catalog_product');
        }
        try {
            $this->stores->setCurrentStore((int) $product->getStoreId());
            return $this->form->prepare($product);
        } catch (\Throwable $error) {
            $this->logger->warning('Could not compare the current product against the submitted edit.', ['exception' => $error]);
            return null;
        } finally {
            $this->stores->setCurrentStore($previousStore);
            if ($unrelatedDraft !== null) {
                $this->drafts->set('catalog_product', $unrelatedDraft);
            }
        }
    }

    private function review(Http $request, array $post, ?array $revision, bool $exists): Page
    {
        $page = $this->pages->create();
        $page->setHttpResponseCode(409);
        $page->getConfig()->getTitle()->prepend(__('Review your product changes'));
        $block = $page->getLayout()->createBlock(Template::class);
        $block->setTemplate('Hyva_AdminCompatibility::product/conflict.phtml');
        $block->addData($this->revisions->reviewData(
            (int) $request->getParam('id'),
            (int) $request->getParam('store', 0),
            $post,
            $revision,
            $exists
        ));
        return $page->addContent($block);
    }

    private function reject(Http $request, array $post, string $message, ?string $revision): Redirect
    {
        $this->messages->addErrorMessage($message);
        return $this->draftRedirect($this->redirects->create(), $request, $post, $revision);
    }

    private function draftRedirect(Redirect $result, Http $request, array $post, ?string $revision): Redirect
    {
        $id = (int) $request->getParam('id');
        $store = (int) $request->getParam('store', 0);
        $params = ['id' => $id, 'store' => $store];
        if ($revision !== null) {
            $params['_query'] = [EditConflictDraft::PARAM => $this->conflictDraft->keep($id, $store, $post, $revision)];
        } else {
            $this->drafts->set('catalog_product', $post);
        }
        return $result->setPath('catalog/product/edit', $params);
    }
}
