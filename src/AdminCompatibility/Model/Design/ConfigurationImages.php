<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Design;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Io\File as FileIo;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface as MediaUrl;
use Magento\MediaContentApi\Model\Config;
use Magento\MediaGalleryUi\Controller\Adminhtml\Image\OnInsert;
use Magento\MediaGalleryUi\Controller\Adminhtml\Media\Index;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Controller\Adminhtml\Design\Config\FileUploader\Save;
use Magento\Theme\Model\Design\Backend\File;
use Magento\Theme\Model\Design\Config\FileUploader\FileProcessor;
use Magento\Theme\Model\Design\Config\MetadataProviderInterface;
use Magento\Theme\Model\Design\Config\ValueProcessor;
use Magento\Theme\Model\Data\Design\ConfigFactory;

class ConfigurationImages
{
    public function __construct(
        private readonly FileIo $fileIo,
        private readonly MetadataProviderInterface $metadata,
        private readonly AuthorizationInterface $authorization,
        private readonly ObjectManagerInterface $objects,
        private readonly StoreManagerInterface $stores,
        private readonly UrlInterface $urls,
        private readonly Filesystem $filesystem,
        private readonly ValueProcessor $values,
        private readonly ConfigFactory $config
    ) {
    }

    public function prepare(array $config, string $name, mixed $value): ?array
    {
        $upload = $config['uploaderConfig'] ?? [];
        $backend = $this->metadata->get()[$name]['backend_model'] ?? null;
        $media = $config['mediaGallery'] ?? [];
        $mediaStore = $media['storeId'] ?? 0;
        if (array_diff(array_keys($config), ['dataScope', 'initialMediaGalleryOpenSubpath', 'component', 'template',
                'formElement', 'uploaderConfig', 'maxFileSize', 'allowedExtensions', 'label', 'notice', 'componentType',
                'default', 'showFallbackReset', 'mediaGallery', 'disabled', 'is_disable_inheritance', 'sortOrder'])
            || ($config['component'] ?? '') !== 'Magento_Ui/js/form/element/image-uploader'
            || ($config['template'] ?? '') !== 'ui/form/element/uploader/image'
            || !is_string($backend) || !is_a($backend, File::class, true)
            || array_keys($upload) !== ['url'] || !$this->isUploadUrl($upload['url'])
            || !is_scalar($mediaStore) || !ctype_digit((string) $mediaStore)
        ) {
            return null;
        }
        $extensions = preg_split('/\s+/', trim((string) ($config['allowedExtensions'] ?? '')), flags: PREG_SPLIT_NO_EMPTY);
        $maxSize = filter_var($config['maxFileSize'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $current = $this->file($value);
        $default = $this->file($config['default'] ?? []);
        if ($current === false || $default === false || !$extensions || !$maxSize
            || array_filter($extensions, static fn (string $ext): bool => !ctype_alnum($ext))
        ) {
            return null;
        }
        // Only the Media Gallery modules (optional, often removed with a composer replace) add `mediaGallery`.
        $gallery = $media && $this->objects->get(Config::class)->isEnabled()
            && $this->authorization->isAllowed(Index::ADMIN_RESOURCE) && $this->authorization->isAllowed(OnInsert::ADMIN_RESOURCE);
        $disabled = !empty($config['disabled']);

        return [
            'type' => 'image',
            'id' => 'design-config-' . $name,
            'name' => $name,
            'label' => (string) ($config['label'] ?? $name),
            'notice' => (string) ($config['notice'] ?? ''),
            'current' => $current,
            'default' => $default,
            'reset' => !$disabled && !empty($config['showFallbackReset']),
            'disabled' => $disabled,
            'extensions' => $extensions,
            'maxSize' => $maxSize,
            'uploadUrl' => !$disabled && $this->authorization->isAllowed(Save::ADMIN_RESOURCE) ? $upload['url'] : '',
            'listingUrl' => $gallery ? $this->urls->getUrl('mui/index/render') : '',
            'insertUrl' => $gallery ? $this->urls->getUrl('media_gallery/image/oninsert') : '',
            'mediaUrl' => $gallery ? $this->stores->getStore((int) $mediaStore)->getBaseUrl(MediaUrl::URL_TYPE_MEDIA) : '',
            'store' => (int) $mediaStore,
        ];
    }

    public function restore(array $field, mixed $value, string $scope, int $id): array|false|null
    {
        $file = $this->file($value);
        if (!$file) {
            return $file;
        }
        if (isset($file['exists'])) {
            foreach ([$field['current'], $field['default']] as $known) {
                if (($known['file'] ?? null) === $file['file']) {
                    return $known;
                }
            }

            return false;
        }
        $name = $file['file'];
        $fileInfo = $this->fileIo->getPathInfo($name);
        if (($fileInfo['basename'] ?? '') !== $name || !in_array(
            strtolower($fileInfo['extension'] ?? ''),
            array_map('strtolower', $field['extensions']),
            true
        )) {
            return false;
        }

        $base = rtrim($this->stores->getStore($field['store'])->getBaseUrl(MediaUrl::URL_TYPE_MEDIA), '/') . '/';
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $basePath = (string) parse_url($base, PHP_URL_PATH);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $path = parse_url($file['url'], PHP_URL_PATH);
        if (!$basePath || !is_string($path) || !str_starts_with($path, $basePath)) {
            return false;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep literal plus signs in encoded data.
        $relative = rawurldecode(substr($path, strlen($basePath)));
        if (($this->fileIo->getPathInfo($relative)['basename'] ?? '') !== $name || array_intersect(explode('/', $relative), ['', '.', '..'])
            || preg_match('/[\\\\?#\x00-\x1f\x7f]/', $relative)
        ) {
            return false;
        }
        if ($this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->isFile($relative)) {
            return ['name' => $name, 'file' => $name, 'url' => $base . $relative];
        }
        if ($relative !== 'tmp/' . FileProcessor::FILE_DIR . '/' . $name) {
            return false;
        }

        $metadata = $this->metadata->get()[$field['name']];
        $target = $this->config->create($scope, $id);
        $targetScope = $target->getScope();
        $targetId = $target->getScopeId();
        $stored = empty($metadata['base_url']['scope_info']) ? $name
            : $targetScope . ($targetScope === 'default' ? '' : '/' . $targetId) . '/' . $name;

        // Magento may already have moved the upload before rejecting a later field in the transaction.
        $moved = $this->file($this->values->process($stored, $targetScope, $targetId, $metadata));

        return $moved ? ['name' => $name, 'file' => $name, 'url' => $moved['url']] : false;
    }

    private function file(mixed $value): array|false|null
    {
        if ($value === [] || $value === '' || $value === null) {
            return null;
        }
        if (!is_array($value) || count($value) !== 1 || !is_array($file = $value[0] ?? null)
            || !is_string($file['name'] ?? null) || !is_string($file['url'] ?? null)
            || !is_string($file['file'] ?? null)
            || array_diff(array_keys($file), ['name', 'url', 'file', 'size', 'type', 'exists'])
            || array_filter($file, static fn ($v): bool => !is_scalar($v))
        ) {
            return false;
        }

        return $file;
    }

    private function isUploadUrl(mixed $url): bool
    {
        return is_string($url)
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
            && str_contains(strtolower((string) parse_url($url, PHP_URL_PATH)), '/theme/design_config_fileuploader/save/');
    }
}
