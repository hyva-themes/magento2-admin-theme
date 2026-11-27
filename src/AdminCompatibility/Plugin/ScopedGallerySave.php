<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\DefaultGalleryDraft;
use Hyva\AdminCompatibility\Model\Product\GalleryRemoval;
use Hyva\AdminCompatibility\Model\Product\ScopedGallery;
use Hyva\AdminCompatibility\Model\Product\ScopedInventory;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;

class ScopedGallerySave
{
    private const DRAFT = 'catalog_product';
    private ?array $defaultData = null;

    public function __construct(
        private readonly Http $request,
        private readonly ScopedGallery $gallery,
        private readonly DataPersistorInterface $drafts,
        private readonly DefaultGalleryDraft $defaultGalleryDraft,
        private readonly GalleryRemoval $removals
    ) {
    }

    public function beforeInitialize(Helper $subject, Product $product): void
    {
        $post = $this->request->getPostValue();
        $fields = $post['product'] ?? null;
        if ($this->request->getFullActionName() !== 'catalog_product_save' || !is_array($fields)) {
            return;
        }

        if (isset($post[DefaultGalleryDraft::TOKEN])) {
            $this->defaultData = $this->defaultGalleryDraft->read(
                $product,
                $post[DefaultGalleryDraft::TOKEN],
                $fields,
                $post[DefaultGalleryDraft::UNDO_ROLES] ?? null
            );
            if ($this->defaultData === null || !$this->removals->protect($this->defaultData['media_gallery']['images'])) {
                throw new LocalizedException(__('The product images changed. Reload the product before saving.'));
            }
        }
        if (!isset($post[ScopedInventory::MARKER]) && !isset($post[ScopedGallery::MARKER])) {
            return;
        }

        $marker = $post[ScopedGallery::MARKER] ?? null;
        if ($marker !== null && (!is_array($post['use_default'] ?? [])
            || !$this->gallery->acceptsRoles($product, $marker, $fields, $post['use_default'] ?? []))
        ) {
            throw new LocalizedException(__('The selected image roles changed. Reload the product before saving.'));
        }
        if (!array_key_exists('media_gallery', $fields)) {
            return;
        }
        $token = $post[ScopedGallery::DRAFT_TOKEN] ?? null;
        if (!$this->gallery->accepts($product, $marker, $fields['media_gallery'])
            || ($token !== null && !$this->gallery->matchesDraft($product, $token))
        ) {
            throw new LocalizedException(__('The product images changed. Reload the product before saving.'));
        }
    }

    public function afterInitialize(Helper $subject, Product $product): Product
    {
        $fields = $this->request->getPost('product');
        $marker = $this->request->getPost(ScopedGallery::MARKER);
        if ($this->request->getFullActionName() !== 'catalog_product_save'
            || !is_string($marker) || !is_array($fields)
        ) {
            return $product;
        }

        $roleGallery = $this->gallery->withRoleImages($product, $fields, $this->request->getPost('use_default', []));
        $this->gallery->preserveOmittedRoles($product, $marker, $fields);
        $gallery = $roleGallery ?? $product->getData('media_gallery');
        if (!is_array($gallery['images'] ?? null)) {
            return $product;
        }
        $saved = null;
        foreach ($gallery['images'] as &$image) {
            if (!isset($image['video_title_use_default'])) {
                continue;
            }
            $saved ??= array_column($product->getOrigData('media_gallery')['images'] ?? [], null, 'value_id');
            $original = $saved[$image['value_id']] ?? [];
            if (!ScopedGallery::supportsVideoText($original)) {
                throw new LocalizedException(__('The product video changed. Reload the product before saving.'));
            }
            // ProductVideo writes a new row to Default Config unless the saved defaults are present.
            $image['video_url_default'] = $original['video_url_default'];
            $image['video_title_default'] = $original['video_title_default'];
        }
        unset($image);
        if ($roleGallery !== null || $saved !== null) {
            $product->setData('media_gallery', $gallery);
        }

        return $product;
    }

    public function afterExecute(Save $subject, ResultInterface $result): ResultInterface
    {
        $this->removals->finish();
        $post = $this->request->getPostValue();
        $default = $this->defaultData !== null;
        $tokenKey = $default ? DefaultGalleryDraft::TOKEN : ScopedGallery::DRAFT_TOKEN;
        $token = $post[$tokenKey] ?? null;
        $data = $this->defaultData ?? $post['product']['media_gallery'] ?? null;
        $this->defaultData = null;
        $formKey = $post['form_key'] ?? null;
        if (!is_string($token) || !is_array($data) || !is_string($formKey)) {
            return $result;
        }

        $draft = $this->drafts->get(self::DRAFT);
        $gallery = $draft['product']['media_gallery'] ?? null;
        $stripped = $default ? $this->defaultGalleryDraft->wasStripped($gallery) : ($gallery['images'] ?? null) === [];
        if (is_array($draft) && ($draft['form_key'] ?? null) === $formKey && ($draft[$tokenKey] ?? null) === $token && $stripped) {
            // Magento retains newly uploaded files and filters existing rows out of rejected saves.
            $draft[$default ? DefaultGalleryDraft::DATA : ScopedGallery::DRAFT_IMAGES] = $data;
            $this->drafts->set(self::DRAFT, $draft);
        }

        return $result;
    }
}
