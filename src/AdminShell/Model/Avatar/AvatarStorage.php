<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Avatar;

use Hyva\AdminShell\Api\UserSettingsInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Image\Adapter\AdapterInterface;
use Magento\Framework\Image\AdapterFactory;
use Magento\Framework\UrlInterface;
use Magento\MediaStorage\Model\File\UploaderFactory;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Admin profile pictures. An upload is checked by its content, decoded and written again as a small square under
 * pub/media/hyva_admin/avatar with a random name, so no uploaded bytes or metadata are served and pictures can't be
 * found by user id. The admin's "avatar" user setting records the file:
 * {"file": "hyva_admin/avatar/<32 hex>.<jpg|png|webp>", "hash": "<12 hex>", "uploadedAt": <unix time>}.
 */
class AvatarStorage
{
    public const CODE = 'avatar';
    public const DIRECTORY = 'hyva_admin/avatar';
    public const FILE_PATTERN = '#^hyva_admin/avatar/[a-f0-9]{32}\.(?:jpg|png|webp)$#';
    public const SIZE = 256;
    public const MAX_BYTES = 2 * 1024 * 1024;
    public const MIN_SIDE = 32;
    public const MAX_SIDE = 5000;
    /** The extension written for each accepted type, as detected from the content (never SVG). */
    private const TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    private ?bool $webp = null;

    public function __construct(
        private readonly UserSettingsInterface $settings,
        private readonly UploaderFactory $uploaders,
        private readonly AdapterFactory $images,
        private readonly Filesystem $filesystem,
        private readonly StoreManagerInterface $stores,
        private readonly LoggerInterface $logger,
        private readonly File $fileDriver
    ) {
    }

    /**
     * Whether pictures can be WebP: Magento's image adapter must read and write it. Mage-OS's adapters do; the GD
     * adapter of Magento Open Source and Adobe Commerce 2.4 does not.
     */
    public function acceptsWebp(): bool
    {
        if ($this->webp === null) {
            try {
                $image = $this->images->create();
                $this->webp = method_exists($image, 'getSupportedFormats')
                    && in_array('webp', (array) $image->getSupportedFormats(), true);
            } catch (\Throwable) {
                $this->webp = false;
            }
        }

        return $this->webp;
    }

    /**
     * Replaces the admin's picture with the file uploaded under $fileId.
     *
     * @return array{file: string, hash: string, uploadedAt: int}
     * @throws LocalizedException When the upload isn't an acceptable image.
     */
    public function upload(int $userId, string $fileId = 'avatar'): array
    {
        $source = $this->validUpload($fileId);
        $temporary = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $name = bin2hex(random_bytes(16)) . '.' . self::TYPES[$source['type']];
        $work = 'tmp/hyva_admin_avatar/' . $name;

        try {
            $image = $this->images->create();
            $image->open($source['path']);
            $image->keepAspectRatio(true);
            $image->keepFrame(false);
            $image->keepTransparency(true);
            $image->constrainOnly(false);
            $image->quality(85);
            $this->orient($image, $source);
            $width = (int) $image->getOriginalWidth();
            $height = (int) $image->getOriginalHeight();
            $side = min($width, $height);
            $left = intdiv($width - $side, 2);
            $top = intdiv($height - $side, 2);
            if ($width !== $height) {
                $image->crop($top, $left, $width - $side - $left, $height - $side - $top);
            }
            $image->resize(min(self::SIZE, $side), min(self::SIZE, $side));
            $temporary->create('tmp/hyva_admin_avatar');
            $image->save($temporary->getAbsolutePath($work));
            $bytes = $temporary->readFile($work);
        } catch (\Throwable $error) {
            $this->logger->warning('Hyvä Admin could not process a profile picture.', ['exception' => $error]);
            throw new LocalizedException($this->acceptsWebp()
                ? __('The picture couldn’t be read. Try a JPEG, PNG or WebP image.')
                : __('The picture couldn’t be read. Try a JPEG or PNG image.'));
        } finally {
            $temporary->isExist($work) && $temporary->delete($work);
        }

        $file = self::DIRECTORY . '/' . $name;
        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $media->writeFile($file, $bytes);
        $previous = $this->file($userId);
        $value = ['file' => $file, 'hash' => substr(sha1($bytes), 0, 12), 'uploadedAt' => time()];
        try {
            $this->settings->set(self::CODE, $value, $userId);
        } catch (\Throwable $error) {
            $media->delete($file);
            throw $error;
        }
        if ($previous !== null && $previous !== $file) {
            $this->deleteFile($previous);
        }

        return $value;
    }

    /**
     * Forgets the admin's picture and deletes its file.
     */
    public function remove(int $userId): void
    {
        $previous = $this->file($userId);
        $this->settings->delete(self::CODE, $userId);
        if ($previous !== null) {
            $this->deleteFile($previous);
        }
    }

    /**
     * The media path of the admin's picture, or null when they have none.
     */
    public function file(int $userId): ?string
    {
        $file = $this->settings->get(self::CODE, $userId)['file'] ?? null;

        return is_string($file) && preg_match(self::FILE_PATTERN, $file) ? $file : null;
    }

    /**
     * The picture's URL with its hash for cache busting, or null when the admin has none.
     */
    public function url(int $userId): ?string
    {
        $value = $this->settings->get(self::CODE, $userId);
        $file = $this->file($userId);
        if ($file === null) {
            return null;
        }
        $base = $this->stores->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        $hash = is_string($value['hash'] ?? null) ? $value['hash'] : '';

        return $base . $file . ($hash !== '' ? '?v=' . rawurlencode($hash) : '');
    }

    public function deleteFile(string $file): void
    {
        if (!preg_match(self::FILE_PATTERN, $file)) {
            return;
        }
        try {
            $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $media->isExist($file) && $media->delete($file);
        } catch (\Throwable $error) {
            $this->logger->warning('Hyvä Admin could not delete a profile picture.', ['exception' => $error]);
        }
    }

    /**
     * @return array{path: string, type: int, orientation: int}
     * @throws LocalizedException
     */
    private function validUpload(string $fileId): array
    {
        $limits = $this->acceptsWebp()
            ? __('Choose a JPEG, PNG or WebP image of up to 2 MB.')
            : __('Choose a JPEG or PNG image of up to 2 MB.');
        try {
            $uploader = $this->uploaders->create(['fileId' => $fileId]);
            $file = $uploader->validateFile();
        } catch (\Throwable) {
            throw new LocalizedException($limits);
        }
        $path = (string) ($file['tmp_name'] ?? '');
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Verify the path came from an HTTP upload.
        if ((int) ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || $path === '' || !is_uploaded_file($path)) {
            throw new LocalizedException($limits);
        }
        try {
            $size = (int) $this->fileDriver->stat($path)['size'];
        } catch (FileSystemException) {
            throw new LocalizedException($limits);
        }
        if ($size === 0 || $size > self::MAX_BYTES) {
            throw new LocalizedException(__('The picture is larger than 2 MB.'));
        }
        try {
            $bytes = $this->fileDriver->fileGetContents($path);
        } catch (FileSystemException) {
            throw new LocalizedException($limits);
        }
        $info = $this->readImageMetadata(static fn () => getimagesizefromstring($bytes));
        $type = is_array($info) ? (int) $info[2] : 0;
        if (!isset(self::TYPES[$type]) || ($type === IMAGETYPE_WEBP && !$this->acceptsWebp())) {
            throw new LocalizedException($limits);
        }
        [$width, $height] = $info;
        if (min($width, $height) < self::MIN_SIDE || max($width, $height) > self::MAX_SIDE) {
            throw new LocalizedException(__(
                'The picture must be between %1 and %2 pixels on each side.',
                self::MIN_SIDE,
                self::MAX_SIDE
            ));
        }

        $orientation = 1;
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = $this->readImageMetadata(static fn () => exif_read_data($path));
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        }

        return ['path' => $path, 'type' => $type, 'orientation' => $orientation];
    }

    private function readImageMetadata(callable $read): array|false
    {
        // Malformed image metadata can emit warnings even when PHP can still read the image.
        set_error_handler(static fn (): bool => true, E_WARNING | E_NOTICE);
        try {
            return $read();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Turns a camera photo upright: the metadata that says how is not kept. Both of Magento's adapters rotate
     * counter-clockwise.
     */
    private function orient(AdapterInterface $image, array $source): void
    {
        $angle = match ($source['orientation']) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $image->rotate($angle);
        }
    }
}
