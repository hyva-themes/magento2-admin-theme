<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\DefaultGalleryDraft;
use Hyva\AdminCompatibility\Model\Product\GalleryDefaults;
use Hyva\AdminCompatibility\Model\Product\ScopedGallery;
use Hyva\AdminCompatibility\Model\Product\SectionTranslatorInterface;
use Hyva\AdminCompatibility\ViewModel\ProductImageTypes;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Block\Adminhtml\Product\Helper\Form\Gallery;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Media\Config;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Config\DataFactory;

class MediaGallery implements SectionTranslatorInterface
{
    private const VIDEO_DETAILS = ['video_url', 'video_title', 'video_description'];
    // Tiles are about 10rem wide; 320 px covers them on 2x screens.
    private const THUMBNAIL_SIZE = 320;
    // Formats Magento's image adapter resizes without losing anything a tile shows (GIF would lose its animation).
    private const RESIZABLE = ['jpg', 'jpeg', 'png', 'webp', 'avif'];

    public function __construct(
        private readonly GalleryDefaults $defaults,
        private readonly Config $media,
        private readonly DataFactory $uiConfig,
        private readonly UrlInterface $url,
        private readonly Manager $modules,
        private readonly ScopedGallery $scopedGallery,
        private readonly DefaultGalleryDraft $defaultGalleryDraft,
        private readonly Image $images,
        private readonly ProductImageTypes $imageTypes,
        private readonly Filesystem $filesystem,
        private readonly File $fileIo
    ) {
    }

    public function translate(?UiComponentInterface $section, array $source, Product $product): ?array
    {
        $definition = $this->uiConfig->create(['componentName' => 'product_form'])
            ->get('product_form')['children']['gallery'] ?? [];
        $wrapper = $definition['arguments']['data']['wrapper'] ?? [];
        $layout = $definition['arguments']['block']['layout'] ?? '';
        $scoped = (int) $product->getStoreId() !== 0;
        if (($wrapper['componentType'] ?? '') !== 'fieldset' || empty($wrapper['label'])
            || empty($wrapper['canShow']) || empty($definition['attributes'])
            || !str_contains($layout, 'class="' . Gallery::class . '"')
        ) {
            return null;
        }
        $marker = $scoped ? $this->scopedGallery->prepare($product) : null;
        $canEdit = $scoped ? $marker !== null : !$product->getMediaReadonly();

        $gallery = $this->defaults->process($product, $product->getData('media_gallery'));
        $images = [];
        $inputCount = 0;
        $keys = array_fill_keys($marker !== null ? ScopedGallery::KEYS : DefaultGalleryDraft::IMAGE_KEYS, true);
        foreach ($gallery['images'] ?? [] as $image) {
            if (empty($image['file']) || !is_string($image['file'])) {
                return null;
            }
            $value = array_intersect_key($image, $keys);
            $scopedVideo = $marker !== null && ScopedGallery::supportsVideoText($image);
            if ($marker !== null && ($image['media_type'] ?? '') === 'external-video') {
                $fields = $scopedVideo ? [...self::VIDEO_DETAILS, ...ScopedGallery::VIDEO_KEYS] : self::VIDEO_DETAILS;
                $value += array_intersect_key($image, array_fill_keys($fields, true));
            }
            if (count(array_filter($value, 'is_array')) > 0) {
                return null;
            }

            $url = $this->media->getMediaUrl($image['file']);
            $result = [
                'fields' => $value,
                'url' => $url,
                'thumbnailUrl' => $this->thumbnailUrl($product, $image['file']) ?? $url,
            ];
            if ($marker !== null) {
                $result['scopedFields'] = $scopedVideo ? [...ScopedGallery::KEYS, ...ScopedGallery::VIDEO_KEYS] : ScopedGallery::KEYS;
                $fields = $scopedVideo ? [...ScopedGallery::FIELDS, ...ScopedGallery::VIDEO_FIELDS] : ScopedGallery::FIELDS;
                foreach ($fields as $field) {
                    if (!isset($value[$field . '_use_default']) || !array_key_exists($field . '_default', $image)) {
                        return null;
                    }
                    $result['defaults'][$field] = $image[$field . '_default'];
                }
            }
            $inputCount += count($result['scopedFields'] ?? $keys);
            $images[] = $result;
        }
        if ($scoped && !$images) {
            return null;
        }
        usort($images, static fn (array $a, array $b): int => ($a['fields']['position'] ?? PHP_INT_MAX)
            <=> ($b['fields']['position'] ?? PHP_INT_MAX));

        $roles = [];
        foreach ($scoped ? [] : $product->getMediaAttributes() as $attribute) {
            $code = (string) $attribute->getAttributeCode();
            $roles[$code] = [
                'label' => (string) $attribute->getFrontend()->getLabel(),
                'value' => (string) ($product->getData($code) ?: 'no_selection'),
            ];
        }

        $draftToken = $marker !== null ? $this->scopedGallery->draftToken($product, $gallery) : '';
        $defaultDraftToken = !$scoped && $canEdit ? $this->defaultGalleryDraft->prepare($product) : '';
        $deferRemovals = $defaultDraftToken !== '' && $this->defaultGalleryDraft->supportsRemovals($product);
        return [
            'label' => (string) $wrapper['label'],
            'sortOrder' => (int) ($definition['attributes']['sortOrder'] ?? 22),
            'template' => 'Hyva_AdminCompatibility::product/widgets/gallery.phtml',
            'fields' => $marker !== null ? $this->scopedGallery->roleFields($product, $images) : [],
            'data' => [
                'images' => $images,
                'roles' => $roles,
                'canEdit' => $canEdit,
                'scoped' => $scoped,
                'videos' => !$scoped && $this->modules->isEnabled('Magento_ProductVideo'),
                'uploadUrl' => $this->url->getUrl('catalog/product_gallery/upload'),
                'scopedFields' => $marker !== null ? ScopedGallery::KEYS : [],
                'draftToken' => $draftToken,
                'defaultDraftToken' => $defaultDraftToken,
                'deferRemovals' => $deferRemovals,
            ],
            'replaces' => ['product[media_gallery]', ...array_map(static fn ($code) => "product[$code]", array_keys($roles))],
            'inputCount' => $canEdit ? count($roles) + $inputCount + (int) ($draftToken !== '' || $defaultDraftToken !== '')
                + (int) $deferRemovals : 0,
            'marker' => $marker,
        ];
    }

    /**
     * A tile-sized copy of a saved gallery image, the way the product grid makes its thumbnails; null when the
     * original should be shown (an unsaved upload, a missing file or a format the adapter can't resize).
     */
    private function thumbnailUrl(Product $product, string $file): ?string
    {
        $extension = strtolower($this->fileIo->getPathInfo($file)['extension'] ?? '');
        if (!in_array($extension, array_intersect(self::RESIZABLE, $this->imageTypes->getExtensions()), true)
            || !$this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->isFile($this->media->getMediaPath($file))
        ) {
            return null;
        }

        try {
            $url = (string) $this->images->init($product, 'product_listing_thumbnail')->setImageFile($file)
                ->constrainOnly(true)->keepAspectRatio(true)->keepFrame(false)
                ->resize(self::THUMBNAIL_SIZE, self::THUMBNAIL_SIZE)->getUrl();

            // The helper answers a failed resize with the placeholder.
            return $url !== '' && $url !== $this->images->getDefaultPlaceholderUrl() ? $url : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
