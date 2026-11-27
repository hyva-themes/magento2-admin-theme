<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Layout;

use DOMAttr;
use DOMDocument;
use DOMXPath;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Filesystem\File\ReadFactory;
use Magento\Framework\View\File;

class ResetGenerator
{
    private const OUTPUT_DIR = 'hyva-admin/layout';
    private const FORMAT_VERSION = '1';

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly ReadFactory $reader,
        private readonly ResetRules $rules,
        private readonly FileDriver $fileDriver
    ) {
    }

    public function apply(File $file): File
    {
        $expression = $this->rules->forFile($file);
        if ($expression === null) {
            return $file;
        }

        $source = $this->reader->create($file->getFilename(), DriverPool::FILE)->readAll();
        $fingerprint = hash(
            'sha256',
            implode("\0", [self::FORMAT_VERSION, $file->getFileIdentifier(), $expression, $source])
        );
        $target = self::OUTPUT_DIR . '/' . $fingerprint . '/' . $file->getName();
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);

        if (!$directory->isFile($target)) {
            $xml = $this->transform($file, $source, $expression);
            if ($xml === null) {
                return $file;
            }
            $this->publish($directory, $target, $xml);
        }

        return new ResetFile($directory->getAbsolutePath($target), $file);
    }

    private function transform(File $file, string $source, string $expression): ?string
    {
        $document = new DOMDocument();
        if ($source === '' || !$document->loadXML($source, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new LocalizedException(__('Unable to read admin layout XML in %1.', $file->getFilename()));
        }

        $nodes = (new DOMXPath($document))->query($expression);
        if (!$nodes || $nodes->length === 0) {
            return null;
        }

        foreach ($nodes as $node) {
            if ($node instanceof DOMAttr) {
                $node->ownerElement->removeAttributeNode($node);
            } else {
                $node->parentNode->removeChild($node);
            }
        }

        return $document->saveXML();
    }

    private function publish(WriteInterface $directory, string $target, string $xml): void
    {
        $temporary = $this->fileDriver->getParentDirectory($target) . '/.' . bin2hex(random_bytes(12)) . '.tmp';
        try {
            if ($directory->writeFile($temporary, $xml, 'xb') !== strlen($xml)) {
                throw new LocalizedException(__('Unable to write admin layout reset %1.', $target));
            }
            $directory->renameFile($temporary, $target);
        } finally {
            if ($directory->isFile($temporary)) {
                $directory->delete($temporary);
            }
        }
    }
}
