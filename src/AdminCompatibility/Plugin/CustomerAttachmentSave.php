<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Customer\AttachmentField;
use Hyva\AdminCompatibility\Model\Customer\FormDraft;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\Session;
use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Controller\Adminhtml\Index\Save;
use Magento\Customer\Model\Metadata\Form\File;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;

class CustomerAttachmentSave
{
    public function __construct(
        private readonly FormDraft $drafts,
        private readonly CustomerMetadataInterface $metadata,
        private readonly CustomerRepositoryInterface $customers,
        private readonly Filesystem $filesystem,
        private readonly ManagerInterface $messages,
        private readonly Session $session,
        private readonly RedirectFactory $redirects,
        private readonly LockManagerInterface $locks,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function aroundExecute(Save $controller, callable $proceed): ResultInterface
    {
        $request = $controller->getRequest();
        $post = $request->getPostValue();
        $marked = isset($post[FormDraft::PROOF]);
        $id = $post['customer']['entity_id'] ?? 0;
        if (!$marked && (!$this->currentTheme->isSwitchedOn() || !is_scalar($id) || !ctype_digit((string) $id) || !$id)) {
            return $proceed();
        }

        $codes = AttachmentField::codes($this->metadata);
        $native = $marked && ($codes || isset($post[FormDraft::ATTACHMENTS]));
        if (!$native && !$codes) {
            return $proceed();
        }
        $draft = $native ? $this->drafts->trusted($post) : null;
        if ($native && $draft === null) {
            $this->messages->addErrorMessage(__('This customer form expired. Open the customer again.'));
            return $this->redirects->create()->setPath('customer/index/index');
        }

        $id = $draft['id'] ?? (int) $id;
        $lock = $id ? 'hyva_admin_customer_files_' . $id : null;
        if ($lock !== null && !$this->locks->lock($lock, 0)) {
            $this->messages->addErrorMessage(__('Another save for this customer is in progress. Try again.'));
            return $this->retry($id, $native ? $post : [], $codes);
        }

        try {
            if (!$native || ($request instanceof Http && $this->current($request, $id, $post, $codes))) {
                return $proceed();
            }
            $this->messages->addErrorMessage(__('Attachments changed or expired. Review the current files before saving again.'));
            return $this->retry($id, $post, $codes);
        } finally {
            if ($lock !== null) {
                $this->locks->unlock($lock);
            }
        }
    }

    private function current(Http $request, int $id, array $post, array $codes): bool
    {
        $proof = $post[FormDraft::ATTACHMENT_PROOF] ?? null;
        if (!$codes || ($post[FormDraft::ATTACHMENTS] ?? null) !== implode(',', $codes) || !is_string($proof)
            || $request->getFiles()->toArray() !== []
        ) {
            return false;
        }
        $paths = $this->paths($id, $codes);
        if ($paths === null || !hash_equals($this->drafts->attachmentProof($id, $paths), $proof)) {
            return false;
        }
        $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        foreach ($paths as $code => $current) {
            if ($request->getParam($code . File::UPLOADED_FILE_SUFFIX) !== null
                || !AttachmentField::available($media, 'customer', $post['customer'][$code] ?? null, $current)) {
                return false;
            }
        }
        return true;
    }

    private function paths(int $id, array $fields): ?array
    {
        try {
            $customer = $id ? $this->customers->getById($id) : null;
        } catch (NoSuchEntityException) {
            return null;
        }

        $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        $paths = [];
        foreach ($fields as $code) {
            $file = $customer?->getCustomAttribute($code)?->getValue();
            $paths[$code] = AttachmentField::storedPath($media, 'customer', $file);
        }
        return $paths;
    }

    private function retry(int $id, array $post, array $codes): ResultInterface
    {
        if ($post) {
            unset($post[FormDraft::ATTACHMENTS], $post[FormDraft::ATTACHMENT_PROOF]);
            foreach ($codes as $code) {
                unset($post['customer'][$code]);
            }
            $this->session->setCustomerFormData($post);
        }
        return $id ? $this->redirects->create()->setPath('customer/index/edit', ['id' => $id])
            : $this->redirects->create()->setPath('customer/index/new');
    }
}
