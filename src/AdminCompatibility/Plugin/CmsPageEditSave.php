<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Cms\EditDraft;
use Hyva\AdminCompatibility\Model\Cms\Form;
use Hyva\AdminCompatibility\Model\Cms\PageRevision;
use Magento\Cms\Controller\Adminhtml\Page\PostDataProcessor;
use Magento\Cms\Controller\Adminhtml\Page\Save;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;

class CmsPageEditSave
{
    public function __construct(
        private readonly PageRevision $revisions,
        private readonly Form $form,
        private readonly EditDraft $draft,
        private readonly PostDataProcessor $processor,
        private readonly Validator $formKey,
        private readonly LockManagerInterface $locks,
        private readonly RedirectFactory $redirects,
        private readonly ManagerInterface $messages
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$request->isPost() || !$this->formKey->validate($request)) {
            return $proceed();
        }
        $original = $request->getPostValue();
        $id = (int) $request->getParam('page_id');
        if (!$id || ($original['page_id'] ?? null) !== $request->getParam('page_id') || !isset($original[PageRevision::FIELD])
            || ($flow = $this->draft->flow($request, 'page', $id, 'save')) === null
        ) {
            return $proceed();
        }
        $post = $original;
        unset($post[PageRevision::FIELD]);
        $baseline = $this->revisions->read($flow, $original[PageRevision::FIELD]);
        $lock = 'hyva_admin_cms_page_save_' . $id;
        if (!$this->locks->lock($lock, 2)) {
            return $this->reject(
                $id,
                $flow,
                $post,
                (string) __('Another save is still running. Review your changes and try again.'),
                $baseline !== null ? $original[PageRevision::FIELD] : null
            );
        }
        try {
            $current = $this->form->prepare('page', $id);
            if ($baseline === null || $current === null) {
                return $this->reject($id, $flow, $post, (string) __('Reopen this page to review its current values.'));
            }
            $conflicts = $this->revisions->merge($baseline, $current['groups'], $this->processor->filter($post), $post);
            if ($conflicts) {
                return $this->reject($id, $flow, $post, (string) __(
                    'Another editor changed %1. Your draft is still in the form. Review these fields and save again to use your values.',
                    implode(', ', $conflicts)
                ), $this->revisions->issue($flow, $current['groups']));
            }
            $request->setPostValue($post);
            $result = $proceed();
            $this->draft->bindFailedPageRevision($id, $flow, fn () => $this->revisions->issue($flow, $current['groups']));
            return $result;
        } finally {
            $request->setPostValue($original);
            $this->locks->unlock($lock);
        }
    }

    private function reject(int $id, string $flow, array $post, string $message, ?string $revision = null): Redirect
    {
        $this->draft->remember('page', $id, $flow, $this->processor->filter($post), $post, $revision);
        $this->messages->addErrorMessage($message);
        return $this->redirects->create()->setUrl($this->draft->editUrl('page', $id, $flow));
    }
}
