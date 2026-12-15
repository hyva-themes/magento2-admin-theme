<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Category\DraftContext;
use Hyva\AdminCompatibility\Model\Category\ImageDraft;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Backend\Model\Session;
use Magento\Catalog\Controller\Adminhtml\Category\Save;
use Magento\Catalog\Model\Category;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Registry;

class CategoryDraftRecovery
{
    private mixed $previous = null;

    public function __construct(
        private readonly Http $request,
        private readonly Session $session,
        private readonly DraftStore $drafts,
        private readonly Registry $registry,
        private readonly ImageDraft $images
    ) {
    }

    public function beforeExecute(Save $action): void
    {
        if ($this->request->isPost()) {
            $this->previous = $this->session->getCategoryData();
        }
    }

    public function afterExecute(Save $action, ResultInterface $result): ResultInterface
    {
        if (!$this->request->isPost() || !$result instanceof Redirect) {
            return $result;
        }
        $post = $this->request->getPostValue();
        $target = DraftContext::fromPost($post);
        if ($target === null || !is_string($post['form_key'] ?? null)) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        $route = DraftContext::route($target);
        $slot = $this->drafts->slot(DraftContext::DRAFT, ...DraftContext::owner($target));
        $draft = $this->session->getCategoryData();
        if ($draft === $this->previous) {
            if (preg_match('~/catalog/category/edit(?:/|$)~i', $path)) {
                $slot->clear();
            }
            return $result;
        }
        if (!$this->isNativeSave() || !is_array($draft) || DraftContext::fromPost($draft) !== $target
            || ($draft['form_key'] ?? null) !== $post['form_key']
            || !preg_match('~/' . $route . '(?:/|$)~i', $path)
        ) {
            return $result;
        }

        $category = $this->registry->registry('current_category');
        if ($category instanceof Category && is_array($post['image'] ?? null) && ($draft['image'] ?? null) === $post['image']) {
            $relocated = $this->images->relocated($category, $post['image']);
            if ($relocated !== null) {
                $draft['image'] = $relocated;
            }
        }

        $token = $slot->stash(['data' => $draft]);
        $this->session->setCategoryData($this->previous);
        $result->setPath($route, $target + ['_query' => [DraftContext::RETRY => $token]]);

        return $result;
    }

    private function isNativeSave(): bool
    {
        return $this->request->getQuery(DraftContext::SUBMIT) === '1' || $this->request->getQuery(ImageDraft::FLAG) === '1';
    }
}
