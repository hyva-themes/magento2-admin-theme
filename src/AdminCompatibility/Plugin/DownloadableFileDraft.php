<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\DownloadableFileStage;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Downloadable\Helper\File;
use Magento\Downloadable\Model\Product\Type;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;

class DownloadableFileDraft
{
    private ?string $reference = null;
    private array $retained = [];

    public function __construct(
        private readonly Http $request,
        private readonly DownloadableFileStage $files,
        private readonly DataPersistorInterface $draft,
        private readonly LockManagerInterface $locks,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects
    ) {
    }

    public function afterUploadFromTmp(File $subject, mixed $result, string $temporary): mixed
    {
        $request = $this->request;
        if ($request->getFullActionName() === 'adminhtml_downloadable_file_upload' && is_array($result)
            && $this->files->record(
                $request->getPostValue(DownloadableFileStage::FIELD),
                (string) $request->getUserParam('type'),
                $temporary,
                $result
            )
        ) {
            $result[DownloadableFileStage::FIELD] = true;
        }
        return $result;
    }

    public function aroundMoveFileFromTmp(
        File $subject,
        callable $proceed,
        string $temporary,
        string $final,
        mixed $file
    ): string {
        $path = $file[0]['file'] ?? null;
        $reuse = is_string($path) ? ($this->retained[$temporary][$path] ?? null) : null;
        if ($this->reference !== null && ($file[0]['status'] ?? null) === 'new' && ($reuse['final'] ?? null) === $final) {
            // The stock initializer treats a file without a saved database row as a new upload.
            $file[0]['status'] = 'old';
            $retained = $this->files->restore($this->reference, $reuse['kind'], $file);
            if ($retained === null) {
                throw new LocalizedException(__('The uploaded files could not be verified. Select the files and try again.'));
            }
            return $proceed($temporary, $final, $retained);
        }
        $result = $proceed($temporary, $final, $file);
        if ($this->reference !== null) {
            $this->files->moved($this->reference, $temporary, $final, $file, $result);
        }
        return $result;
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $this->request;
        $reference = $request->getPostValue(DownloadableFileStage::FIELD);
        if ($reference === null) {
            return $proceed();
        }
        $id = (int) $request->getUserParam('id');
        $set = (int) $request->getUserParam('set');
        if ((int) $request->getParam('id') !== $id || (int) $request->getParam('set') !== $set || (int) $request->getParam('store')
            || $request->getParam('type') !== Type::TYPE_DOWNLOADABLE || !$this->files->supports($reference, $id, $set)
        ) {
            return $this->reject($id, $set);
        }
        $lock = DownloadableFileStage::FIELD . '_' . substr(hash('sha256', $reference), 0, 28);
        if (!$this->locks->lock($lock, 0)) {
            return $this->reject($id, $set);
        }
        try {
            $retained = $this->files->prepareSave($reference, $id, $request->getPostValue('downloadable', []));
            if ($retained === null) {
                return $this->reject($id, $set);
            }
            $this->reference = $reference;
            $this->retained = $retained;
            $result = $proceed();
            if (($this->draft->get('catalog_product')[DownloadableFileStage::FIELD] ?? null) !== $reference) {
                $this->files->release($reference);
            }
            return $result;
        } finally {
            $this->reference = null;
            $this->retained = [];
            $this->locks->unlock($lock);
        }
    }

    private function reject(int $id, int $set): mixed
    {
        $this->messages->addErrorMessage(__('The uploaded files could not be verified. Select the files and try again.'));
        $redirect = $this->redirects->create();
        return $id ? $redirect->setPath('catalog/product/edit', ['id' => $id])
            : $redirect->setPath('catalog/product/new', ['set' => $set, 'type' => Type::TYPE_DOWNLOADABLE]);
    }
}
