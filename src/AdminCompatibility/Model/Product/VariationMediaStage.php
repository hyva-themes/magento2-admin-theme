<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Backend\Model\Auth\Session;
use Magento\Catalog\Model\Product\Media\Config;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;

class VariationMediaStage
{
    public const FIELD = 'hyva_admin_variation_media';
    public const ROLES = ['image', 'small_image', 'thumbnail', 'swatch_image'];
    private const MAX_STAGES = 12;
    private const MAX_FILES = 200;

    public function __construct(
        private readonly Session $session,
        private readonly Filesystem $filesystem,
        private readonly Config $media,
        private readonly EncryptorInterface $encryptor,
        private readonly FormKey $formKey
    ) {
    }

    public function reference(int $attributeSet, int $productId = 0): string
    {
        $parts = [self::FIELD, $attributeSet, $this->userId(), $this->formKey->getFormKey(), bin2hex(random_bytes(16))];
        if ($productId) {
            $parts[] = $productId;
        }
        return $this->encryptor->encrypt(implode(':', $parts));
    }

    public function roles(): array
    {
        return array_values(array_intersect(self::ROLES, $this->media->getMediaAttributeCodes()));
    }

    public function record(string $reference, string $file): void
    {
        $stages = $this->stages();
        $files = $stages[$reference] ?? [];
        if ($files === false || (count($files) >= self::MAX_FILES && !isset($files[$file]))
            || $this->scope($reference) === null || ($fingerprint = $this->fingerprint($file)) === null
        ) {
            return;
        }
        $files[$file] = $fingerprint;
        unset($stages[$reference]);
        $stages[$reference] = $files;
        $this->session->setData(self::FIELD, array_slice($stages, -self::MAX_STAGES, null, true));
    }

    public function claim(string $reference, int $attributeSet, array $rows, int $productId = 0): bool
    {
        $stages = $this->stages();
        $stage = $stages[$reference] ?? [];
        if (!$stage || $this->scope($reference) !== [$attributeSet, $productId]
            || !$rows || !array_is_list($rows) || count($rows) > Configurations::VARIANT_LIMIT
        ) {
            return false;
        }

        $files = [];
        $roles = array_fill_keys($this->media->getMediaAttributeCodes(), true);
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['newProduct'] ?? null) !== 1 || isset($row['id'])
                || (isset($row['media_gallery']) && !is_array($row['media_gallery']))
            ) {
                return false;
            }
            $assigned = array_intersect_key($row, $roles);
            $gallery = $row['media_gallery']['images'] ?? [];
            if (!$assigned && $gallery === []) {
                continue;
            }
            if (!is_array($gallery) || (!isset($assigned['image']) && !isset($assigned['thumbnail']))) {
                return false;
            }
            $rowFiles = [];
            foreach ($gallery as $image) {
                $file = $image['file'] ?? null;
                if (!is_string($file) || isset($rowFiles[$file]) || !isset($stage[$file])
                    || (!isset($files[$file]) && !hash_equals($stage[$file], $this->fingerprint($file) ?? ''))
                ) {
                    return false;
                }
                $rowFiles[$file] = $files[$file] = true;
            }
            if (array_filter($assigned, static fn ($file): bool => !is_string($file) || !isset($rowFiles[$file]))) {
                return false;
            }
        }
        if (!$files) {
            return false;
        }

        unset($stages[$reference]);
        $stages[$reference] = false;
        $this->session->setData(self::FIELD, array_slice($stages, -self::MAX_STAGES, null, true));

        return true;
    }

    private function stages(): array
    {
        return (array) $this->session->getData(self::FIELD);
    }

    private function userId(): int
    {
        return (int) $this->session->getUser()?->getId();
    }

    private function scope(string $reference): ?array
    {
        if (!preg_match('/\A[0-9]+:' . Encryptor::CIPHER_AEAD_CHACHA20POLY1305 . ':[A-Za-z0-9+\/=]{1,512}\z/', $reference)) {
            return null;
        }
        try {
            $parts = explode(':', $this->encryptor->decrypt($reference));
        } catch (\Exception) {
            return null;
        }
        return in_array(count($parts), [5, 6], true) && $parts[0] === self::FIELD && $this->userId() > 0
            && $parts[2] === (string) $this->userId() && hash_equals($this->formKey->getFormKey(), $parts[3])
            ? [(int) $parts[1], (int) ($parts[5] ?? 0)] : null;
    }

    private function fingerprint(string $file): ?string
    {
        if (!preg_match('~\A/[a-z0-9_-]/[a-z0-9_-]/[a-z0-9_-][a-z0-9_.-]*\.(jpg|jpeg|gif|png|webp|avif)\.tmp\z~i', $file)) {
            return null;
        }
        try {
            $directory = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
            $path = $this->media->getTmpMediaPath(substr($file, 0, -4));
            if (!$directory->isFile($path)) {
                return null;
            }
            $input = $directory->openFile($path);
            $hash = hash_init('sha256');
            try {
                while (!$input->eof()) {
                    hash_update($hash, $input->read(65536));
                }
                return hash_final($hash);
            } finally {
                $input->close();
            }
        } catch (FileSystemException) {
            return null;
        }
    }
}
