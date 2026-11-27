<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Magento\Customer\Api\AddressMetadataInterface;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Model\Metadata\Form\File;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem;
use Magento\Framework\Lock\LockManagerInterface;

final class AddressAttachments
{
    public const PROOF = 'hyva_address_attachment_proof';

    public function __construct(
        private readonly AddressMetadataInterface $metadata,
        private readonly AddressRepositoryInterface $addresses,
        private readonly Filesystem $filesystem,
        private readonly LockManagerInterface $locks,
        private readonly JsonFactory $json,
        private readonly AddressDraft $drafts
    ) {
    }

    public function codes(): array
    {
        return AttachmentField::codes($this->metadata, 'adminhtml_customer_address');
    }

    public function proof(int $customer, int $address, array $paths): string
    {
        return $this->drafts->attachmentProof($customer, $address, $paths);
    }

    public function save(Http $request, callable $proceed, int $customer, int $address, bool $native): mixed
    {
        $proof = $request->getPostValue(self::PROOF);
        $codes = $this->codes();
        if (!$native && !$codes) {
            return $proceed();
        }

        $lock = $address && ($codes || $proof !== null) ? 'hyva_admin_address_files_' . $address : null;
        if ($lock !== null && !$this->locks->lock($lock, 0)) {
            return $this->error((string) __('Another save for this address is in progress. Try again.'));
        }
        try {
            if (!$native) {
                return $proceed();
            }
            $current = $address ? $this->owned($customer, $address) : null;
            if ($address && $current === null) {
                return $this->error((string) __('This customer address is unavailable.'), 403);
            }
            return (!$codes && $proof === null) || $this->matches($request, $proof, $customer, $current, $codes) ? $proceed()
                : $this->error((string) __('Attachments changed or expired. Review the current files before saving again.'));
        } finally {
            if ($lock !== null) {
                $this->locks->unlock($lock);
            }
        }
    }

    private function owned(int $customer, int $id): ?AddressInterface
    {
        try {
            $address = $this->addresses->getById($id);
        } catch (NoSuchEntityException) {
            return null;
        }
        return $customer === (int) $address->getCustomerId() ? $address : null;
    }

    private function matches(Http $request, mixed $proof, int $customer, ?AddressInterface $address, array $codes): bool
    {
        if (!$codes || !is_string($proof) || $request->getFiles()->toArray() !== []) {
            return false;
        }

        $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        $paths = [];
        foreach ($codes as $code) {
            $saved = $address?->getCustomAttribute($code)?->getValue();
            $paths[$code] = AttachmentField::storedPath($media, 'customer_address', $saved);
            $value = $request->getPostValue($code);
            if ($request->getParam($code) !== $value || $request->getParam($code . File::UPLOADED_FILE_SUFFIX) !== null
                || !AttachmentField::available($media, 'customer_address', $value, $paths[$code])) {
                return false;
            }
        }

        return hash_equals($this->proof($customer, (int) $address?->getId(), $paths), $proof);
    }

    private function error(string $message, int $status = 200): Json
    {
        return $this->json->create()->setHttpResponseCode($status)->setData(['error' => true, 'messages' => $message]);
    }
}
