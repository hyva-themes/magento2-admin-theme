<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Form\UiDateFormat;
use Hyva\AdminCompatibility\Model\Product\Translator\AdvancedPricing;
use Hyva\AdminCompatibility\Model\Product\Translator\FixedProductTax;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Bundle\Model\Product\Type as Bundle;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Downloadable\Model\Product\Type as Downloadable;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\Store\Model\Store;

class RejectedSave
{
    public const PROOF = 'hyva_admin_product_draft';
    private const GALLERY_UNCHANGED = 'hyva_admin_scoped_gallery_unchanged';
    private const STORE = 'catalog_product';
    private const TYPES = [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL];
    private const COLLECTION_SECTIONS = [
        Bundle::TYPE_CODE => 'bundle-items',
        Configurable::TYPE_CODE => 'configurable',
        Downloadable::TYPE_DOWNLOADABLE => 'downloadable',
        Grouped::TYPE_CODE => 'grouped',
    ];
    private const SCOPED_MARKERS = [
        ScopedInventory::MARKER, ScopedTierPrices::TOKEN, ScopedGallery::MARKER, FixedProductTax::MARKER,
        ScopedCustomOptions::TOKEN, ScopedDownloadable::TOKEN, ScopedDownloadable::TITLE_TOKEN, ScopedComposite::MARKER,
    ];
    private const STRUCTURAL = [
        'website_ids', 'copy_to_stores', 'quantity_and_stock_status', 'product_has_weight',
    ];

    /**
     * Wire the drafts, scoped editors and save tokens that rebuild a product form from a rejected save.
     *
     * @param ScopedSaveToken $tokens
     * @param RelationshipDraft $relationships
     * @param AdvancedPricing $pricing
     * @param CustomOptionDraft $customOptions
     * @param BundleDraft $bundle
     * @param DownloadableDraft $downloads
     * @param ConfigurableDraft $configurable
     * @param ScopedGallery $gallery
     * @param DefaultGalleryDraft $defaultGalleryDraft
     * @param ScopedTierPriceEdit $websiteTiers
     * @param AdvancedInventoryDraft $inventory
     * @param Serialize $serializer
     * @param ScopedBundleTitles $bundleTitles
     * @param ScopedDownloadable $scopedDownloadable
     * @param FixedProductTax $fixedTax
     * @param FormFields $fields
     * @param array{payload?:string,clear?:string,toggle?:string} $styleFields
     * @param array<string,bool> $sourceTypes
     */
    public function __construct(
        private readonly ScopedSaveToken $tokens,
        private readonly RelationshipDraft $relationships,
        private readonly AdvancedPricing $pricing,
        private readonly CustomOptionDraft $customOptions,
        private readonly BundleDraft $bundle,
        private readonly DownloadableDraft $downloads,
        private readonly ConfigurableDraft $configurable,
        private readonly ScopedGallery $gallery,
        private readonly DefaultGalleryDraft $defaultGalleryDraft,
        private readonly ScopedTierPriceEdit $websiteTiers,
        private readonly AdvancedInventoryDraft $inventory,
        private readonly Serialize $serializer,
        private readonly ScopedBundleTitles $bundleTitles,
        private readonly ScopedDownloadable $scopedDownloadable,
        private readonly FixedProductTax $fixedTax,
        private readonly FormFields $fields,
        private readonly array $styleFields = [],
        private readonly array $sourceTypes = []
    ) {
    }

    /**
     * Whether a rejected save of this product can be restored into the editor.
     *
     * Other modules' product types the editor handles like Simple products, such as Adobe Commerce gift cards, are
     * declared in DI as `sourceTypes` (type code => true), as for the product page.
     *
     * @param Product $product
     * @return bool
     */
    public function appliesTo(Product $product): bool
    {
        $type = $product->getTypeId();
        if (($this->sourceTypes[$type] ?? false) === true) {
            return true;
        }
        if ($product->getId()) {
            return in_array($type, self::TYPES, true) || $type === Downloadable::TYPE_DOWNLOADABLE
                || $type === Bundle::TYPE_CODE
                || (isset(self::COLLECTION_SECTIONS[$type])
                    && (int) $product->getStoreId() === Store::DEFAULT_STORE_ID);
        }
        return (int) $product->getStoreId() === Store::DEFAULT_STORE_ID
            && in_array(
                $type,
                [...self::TYPES, Grouped::TYPE_CODE, Bundle::TYPE_CODE, Downloadable::TYPE_DOWNLOADABLE],
                true
            );
    }

    /**
     * Add the hidden save tokens that let a rejected save of this form be restored.
     *
     * @param Product $product
     * @param array $form The prepared product form.
     * @return array The form with its proof fields in `hidden`.
     */
    public function addProof(Product $product, array $form): array
    {
        if ($this->appliesTo($product) && ($purpose = $this->purpose($product, $form)) !== null) {
            $form['hidden'][self::PROOF] = $this->tokens->issue($product, $purpose);
            $optionPurpose = array_key_exists('customOptionDraftPurpose', $form)
                ? $form['customOptionDraftPurpose'] : $this->customOptionPurpose($product, $form);
            if ($optionPurpose !== null) {
                $form['hidden'][CustomOptionDraft::PROOF] = $this->tokens->issue($product, $optionPurpose);
            }
            $inventory = $this->inventory->issue($product, $form);
            if ($inventory !== null) {
                $form['hidden'][AdvancedInventoryDraft::MARKER] = $inventory;
            }
        }
        return $form;
    }

    /**
     * Whether a session draft carries the proof, product data and form key of an editor save.
     *
     * @param mixed $draft
     * @return bool
     */
    public function isMarked(mixed $draft): bool
    {
        return is_array($draft) && is_string($draft[self::PROOF] ?? null)
            && is_array($draft['product'] ?? null) && is_string($draft['form_key'] ?? null);
    }

    /**
     * Whether a session draft is a marked save of this product, signed for the form it came from.
     *
     * @param Product $product
     * @param mixed $draft
     * @param array $form
     * @return bool
     */
    public function matches(Product $product, mixed $draft, array $form = []): bool
    {
        return $this->appliesTo($product) && $this->isMarked($draft)
            && ($purpose = $this->purpose($product, $form)) !== null
            && $this->tokens->matches($product, $purpose, $draft[self::PROOF]);
    }

    /**
     * Fill the prepared form with the values of a rejected save, or null when the draft does not fit the form.
     *
     * @param Product $product
     * @param array $form The prepared product form.
     * @param mixed $draft The posted request Magento kept after the rejected save.
     * @return array|null
     */
    public function restore(Product $product, array $form, mixed $draft): ?array
    {
        $isBundle = $product->getTypeId() === Bundle::TYPE_CODE && !$form['scoped'];
        $isScopedBundle = $product->getTypeId() === Bundle::TYPE_CODE && $form['scoped'];
        $isDownloadable = $product->getTypeId() === Downloadable::TYPE_DOWNLOADABLE;
        if (!$form['scoped'] && $product->getId() && isset(self::COLLECTION_SECTIONS[$product->getTypeId()])) {
            $form['collectionDraftRevision'] = $this->collectionRevision($product, $form);
        }
        if (!$this->matches($product, $draft, $form) || !$this->restoreGallery($product, $form, $draft)
            || !$this->defaultGalleryDraft->restore($product, $form, $draft)
            || ($isScopedBundle && !$this->restoreScopedBundleTitles($form, $draft))
        ) {
            return null;
        }
        $optionPurpose = $this->customOptionPurpose($product, $form);
        $optionProof = $draft[CustomOptionDraft::PROOF] ?? null;
        $allowTypeChange = $optionPurpose !== null && is_string($optionProof)
            && $this->tokens->matches($product, $optionPurpose, $optionProof);
        if (array_key_exists(CustomOptionDraft::PROOF, $draft) && !$allowTypeChange) {
            return null;
        }
        $form['customOptionDraftPurpose'] = $optionPurpose;
        unset($draft[CustomOptionDraft::PROOF]);
        $bundleModes = $isBundle ? [
            'product_price_type' => $draft['product']['price_type'] ?? null,
            'product_weight_type' => $draft['product']['weight_type'] ?? null,
        ] : [];
        foreach ($bundleModes as $mode) {
            if (!in_array($mode, ['0', '1'], true)) {
                return null;
            }
        }
        $payload = $this->styleFields['payload'] ?? '';
        $clearField = $this->styleFields['clear'] ?? '';
        $toggle = $this->styleFields['toggle'] ?? '';
        $stylesValue = $toggle !== '' ? ($draft['product'][$toggle] ?? null) : null;
        $clearMarker = $clearField !== '' && array_key_exists($clearField, $draft['product']);
        if ($clearMarker && ($stylesValue !== '0' || $draft['product'][$clearField] !== '1')) {
            return null;
        }
        if ($clearMarker) {
            unset($draft['product'][$clearField]);
        }
        $stylesCleared = false;
        $contentDraft = $payload !== '' && array_key_exists($payload, $draft['product']);
        if ($contentDraft) {
            if (!$this->validStyleDraft(
                $draft['product'][$payload],
                $draft['product']['description'] ?? null,
                $stylesValue
            )) {
                return null;
            }
            unset($draft['product'][$payload]);
        }
        $links = $draft['links'] ?? [];
        if (!is_array($links)) {
            return null;
        }
        if (isset($draft[FixedProductTax::START]) || isset($draft[FixedProductTax::END])) {
            if (($draft[FixedProductTax::START] ?? null) !== '1' || ($draft[FixedProductTax::END] ?? null) !== '1') {
                return $form;
            }
            unset($draft[FixedProductTax::START], $draft[FixedProductTax::END]);
        }
        unset($draft[self::PROOF], $draft['form_key']);
        $posted = [];
        foreach ($draft as $name => $value) {
            $this->flatten($posted, (string) $name, $value);
        }

        $expected = $form['hidden'];
        if ($isScopedBundle) {
            unset($expected[ScopedBundleTitles::PROOF]);
        }
        if (!$this->inventory->restore($product, $form, $posted, $expected)) {
            return null;
        }
        foreach (self::SCOPED_MARKERS as $name) {
            if (!isset($expected[$name])) {
                continue;
            }
            if (!is_string($posted[$name] ?? null) || !$this->tokens->sameSignature($posted[$name], $expected[$name])) {
                return null;
            }
            unset($expected[$name], $posted[$name]);
        }
        foreach ($form['groups'] as &$group) {
            if ($isBundle && $group['id'] === 'bundle-items') {
                $restored = $this->bundle->restore(
                    $product,
                    $group,
                    $draft['bundle_options'] ?? [],
                    $draft['product']['shipment_type'] ?? null
                );
                if ($restored === null) {
                    return null;
                }
                $group = $restored;
            }
            if ($isDownloadable && $group['id'] === 'downloadable') {
                if ($form['scoped']) {
                    if (!$this->scopedDownloadable->restoreDraft($group, $posted)) {
                        return null;
                    }
                    continue;
                }
                $downloads = $draft['downloadable'] ?? [];
                $fileReference = $draft[DownloadableFileStage::FIELD] ?? null;
                $restored = $this->downloads->restore(
                    $product,
                    $group,
                    $draft['product'],
                    $downloads,
                    $draft['is_downloadable'] ?? null,
                    $fileReference
                );
                if ($restored === null) {
                    return null;
                }
                if ($fileReference !== null) {
                    $normalized = [];
                    $original = [];
                    $this->flatten($normalized, 'downloadable', $downloads);
                    $this->flatten($original, 'downloadable', $draft['downloadable'] ?? []);
                    $posted = array_diff_key($posted, $original) + $normalized;
                }
                $group = $restored;
            }
            if ($product->getTypeId() === Configurable::TYPE_CODE && $group['id'] === 'configurable') {
                $linksProof = $group['data']['inputs'][ConfigurableLinks::PROOF] ?? null;
                if ($linksProof !== null) {
                    $pendingProof = $posted[ConfigurableLinks::PROOF] ?? null;
                    if (!is_string($pendingProof) || !$this->tokens->sameSignature($pendingProof, $linksProof)) {
                        return null;
                    }
                    $group['data']['inputs'][ConfigurableLinks::PROOF] = $pendingProof;
                }
                $restored = $this->configurable->restore($product, $group, $posted);
                if ($restored === null) {
                    return null;
                }
                $group = $restored;
            }
            if (!$form['scoped'] && in_array($group['id'], ['related', 'grouped'], true)
                && ($group['template'] ?? null) === 'Hyva_AdminCompatibility::product/collection.phtml'
            ) {
                $restored = $this->relationships->restore($product, $group, $links);
                if ($restored === null) {
                    return null;
                }
                $group = $restored;
            }
            if ($group['id'] === AdvancedPricing::SECTION && !empty($group['websiteEditor'])) {
                if (!$this->restoreWebsiteTiers($product, $group, $draft, $posted)) {
                    return null;
                }
                unset($expected[ScopedTierPriceEdit::PROOF]);
            }
            if (!$form['scoped'] && $group['id'] === AdvancedPricing::SECTION) {
                $restored = $this->pricing->restoreDraft($group, $draft['product']['tier_price'] ?? []);
                if ($restored === null) {
                    return null;
                }
                $group = $restored;
            }
            if (!$form['scoped'] && $group['id'] === 'custom_options') {
                $restored = $this->customOptions->restore($group, $draft['product']['options'] ?? [], $allowTypeChange);
                if ($restored === null) {
                    return null;
                }
                $group = $restored;
            }
            $expected += $this->preserved($group);
            foreach ($group['fields'] as &$field) {
                if ($toggle !== '' && $field['name'] === "product[$toggle]" && !$field['disabled']
                    && $field['type'] === 'checkbox'
                ) {
                    $wasEnabled = (string) $field['value'] === (string) $field['valueMap']['true'];
                    $stylesCleared = $wasEnabled && $stylesValue === '0';
                    $contentDraft = $contentDraft || (!$wasEnabled && $stylesValue === '1');
                }
                if (!$this->restoreField($posted, $expected, $field, $bundleModes)) {
                    return null;
                }
            }
            unset($field);
        }
        unset($group);
        if ($clearMarker && !$stylesCleared) {
            return null;
        }

        ksort($posted);
        ksort($expected);
        $expected = array_map(static fn (mixed $value): mixed => match (true) {
            is_bool($value) => (string) (int) $value,
            is_int($value), is_float($value) => (string) $value,
            default => $value,
        }, $expected);
        return $posted === $expected ? [
            'restoredDraft' => true, 'contentDraft' => $contentDraft, 'stylesCleared' => $stylesCleared,
        ] + $form : null;
    }

    /**
     * Put a store view's posted bundle option titles back in the Bundle items section.
     *
     * @param array $form
     * @param array $draft
     * @return bool False when the posted titles or their proof do not match the form.
     */
    private function restoreScopedBundleTitles(array &$form, array &$draft): bool
    {
        $proof = $form['hidden'][ScopedBundleTitles::PROOF] ?? null;
        $submitted = $draft[ScopedBundleTitles::PROOF] ?? null;
        $hasTitles = array_key_exists(ScopedBundleTitles::FIELD, $draft);
        if ($proof === null) {
            return !$hasTitles && !array_key_exists(ScopedBundleTitles::PROOF, $draft);
        }
        if (!is_string($submitted)) {
            return false;
        }
        foreach ($form['groups'] as &$group) {
            if ($group['id'] !== 'bundle-items') {
                continue;
            }
            if ($hasTitles && !$this->bundleTitles->restoreDraft(
                $group,
                $draft[ScopedBundleTitles::FIELD],
                $this->tokens->sameSignature($submitted, $proof)
            )) {
                return false;
            }
            unset($draft[ScopedBundleTitles::FIELD], $draft[ScopedBundleTitles::PROOF]);
            return true;
        }
        return false;
    }

    /**
     * Restore posted website tier prices into the advanced pricing website editor.
     *
     * @param Product $product
     * @param array $group The advanced pricing section.
     * @param array $draft
     * @param array<string,mixed> $posted The flattened draft; consumed tier rows are removed.
     * @return bool
     */
    private function restoreWebsiteTiers(Product $product, array &$group, array $draft, array &$posted): bool
    {
        $proof = $draft[ScopedTierPriceEdit::PROOF] ?? null;
        $name = ScopedTierPrices::ATTRIBUTE;
        $rows = $draft['product'][$name] ?? [];
        if ($proof === null) {
            return !array_key_exists($name, $draft['product']);
        }
        $saved = $product->getOrigData($name);
        $edit = is_array($saved) ? $this->websiteTiers->prepare($product, $proof, $rows, $saved) : null;
        if ($edit === null) {
            return false;
        }
        if (!isset($edit['stale']) && $edit['changed']) {
            $editor = $this->pricing->restoreDraft($group['websiteEditor'], $rows);
            if ($editor === null) {
                return false;
            }
            $group['websiteEditor'] = $editor;
        }
        unset($posted[ScopedTierPriceEdit::PROOF]);
        $flat = [];
        $this->flatten($flat, "product[$name]", $rows);
        foreach ($flat as $key => $value) {
            unset($posted[$key]);
        }
        return true;
    }

    /**
     * Whether posted per-theme styles are a usable draft: enabled, with a description and CSS per frontend theme.
     *
     * @param mixed $styles
     * @param mixed $description
     * @param mixed $enabled
     * @return bool
     */
    private function validStyleDraft(mixed $styles, mixed $description, mixed $enabled): bool
    {
        if (!is_array($styles) || !$styles || !is_string($description) || $enabled !== '1') {
            return false;
        }
        foreach ($styles as $theme => $css) {
            if (!is_string($theme) || !str_starts_with($theme, 'frontend/') || !is_string($css)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Restore a store view's gallery draft and remove the gallery data Magento adds to every rejected save.
     *
     * @param Product $product
     * @param array $form
     * @param array $draft
     * @return bool
     */
    private function restoreGallery(Product $product, array &$form, array &$draft): bool
    {
        $unchanged = $draft[self::GALLERY_UNCHANGED] ?? null;
        $images = $draft[ScopedGallery::DRAFT_IMAGES] ?? null;
        $token = $draft[ScopedGallery::DRAFT_TOKEN] ?? null;
        if ($unchanged === null && $images === null && $token === null) {
            return $this->dropRetainedMedia($product, $form, $draft);
        }
        if (empty($form['hidden'][ScopedGallery::MARKER])
            || ($unchanged !== null && ($unchanged !== '1' || $images !== null || $token !== null))
        ) {
            return false;
        }
        $galleryKey = array_search('gallery', array_column($form['groups'], 'id'), true);
        if ($galleryKey === false) {
            return false;
        }
        if ($unchanged === null) {
            if (($group = $this->gallery->restore(
                $product,
                $form['groups'][$galleryKey],
                $draft[ScopedGallery::MARKER] ?? null,
                $token,
                $images
            )) === null) {
                return false;
            }
            $form['groups'][$galleryKey] = $group;
        }
        unset($draft[self::GALLERY_UNCHANGED], $draft[ScopedGallery::DRAFT_TOKEN], $draft[ScopedGallery::DRAFT_IMAGES]);

        $posted = &$draft['product'];
        if (!array_key_exists('media_gallery', $posted)) {
            return true;
        }

        $gallery = $product->getData('media_gallery');
        if (!is_array($gallery)) {
            return false;
        }
        $roles = array_column($form['groups'][$galleryKey]['fields'] ?? [], null, 'scope');
        $roleFlags = array_intersect_key((array) ($draft['use_default'] ?? []), $roles);
        $roleDraft = array_filter($roleFlags, static fn (mixed $flag): bool => in_array($flag, ['0', '1'], true));
        // Magento filters existing rows out of the loaded or submitted gallery.
        $gallery['images'] = [];
        if ($posted['media_gallery'] !== $gallery
            && (($images === null && !$roleDraft) || $posted['media_gallery'] !== ['images' => []])
        ) {
            return false;
        }
        unset($posted['media_gallery']);
        foreach (['image', 'small_image', 'thumbnail', 'swatch_image'] as $role) {
            $flag = $draft['use_default'][$role] ?? null;
            $usesDefault = $flag === '1';
            $value = $posted[$role] ?? null;
            if (isset($roles[$role]['inherit']['defaultValue']) && $flag === null
                && in_array($value, [false, null], true)
            ) {
                unset($posted[$role]);
                continue;
            }
            if (isset($roles[$role]['inherit']['defaultValue']) && in_array($flag, ['0', '1'], true)) {
                if ($usesDefault && in_array($value, [false, null], true)) {
                    $posted[$role] = '';
                }
                continue;
            }
            if (!array_key_exists($role, $posted) || ($value !== $product->getData($role)
                    && !($usesDefault && in_array($value, ['', false, null], true)))
            ) {
                return false;
            }
            $key = "product[$role]";
            if (array_key_exists($key, $form['hidden'])) {
                $posted[$role] = $form['hidden'][$key];
            } else {
                unset($posted[$role]);
            }
        }
        return true;
    }

    /**
     * Remove the unchanged gallery and image roles Magento adds to a rejected save.
     *
     * An unchanged gallery posts nothing, but Magento adds the product's images, stripped of every saved row, and its
     * current image roles to the draft of a rejected save. Those are not edits: drop them when they still match.
     *
     * @param Product $product
     * @param array $form
     * @param array $draft
     * @return bool
     */
    private function dropRetainedMedia(Product $product, array $form, array &$draft): bool
    {
        $posted = &$draft['product'];
        // A changed default gallery is restored from its own draft (DefaultGalleryDraft).
        if (!array_key_exists('media_gallery', $posted)
            || array_key_exists(DefaultGalleryDraft::TOKEN, $draft)
            || array_key_exists(DefaultGalleryDraft::DATA, $draft)
        ) {
            return true;
        }
        if (!$this->defaultGalleryDraft->wasStripped($posted['media_gallery'])) {
            return false;
        }
        unset($posted['media_gallery']);
        foreach (['image', 'small_image', 'thumbnail', 'swatch_image'] as $role) {
            if (!array_key_exists($role, $posted)) {
                continue;
            }
            $value = $posted[$role];
            $saved = $product->getData($role);
            if ((!is_string($value) && $value !== null && $value !== false)
                || (string) $value !== (is_scalar($saved) ? (string) $saved : '')
            ) {
                return false;
            }
            $key = "product[$role]";
            if (array_key_exists($key, $form['hidden'])) {
                $posted[$role] = $form['hidden'][$key];
            } else {
                unset($posted[$role]);
            }
        }
        return true;
    }

    /**
     * Restore one field's posted value, or record what an unrestored field must post unchanged.
     *
     * @param array<string,mixed> $posted The flattened draft; restored values are removed.
     * @param array<string,mixed> $expected Values the draft must still post unchanged.
     * @param array $field
     * @param array<string,string> $bundleModes Bundle price and weight modes by the field that switches them.
     * @return bool
     */
    private function restoreField(
        array &$posted,
        array &$expected,
        array &$field,
        array $bundleModes
    ): bool {
        $name = $field['name'];
        if (!empty($field['redirectWhenChanged'])) {
            if (!array_key_exists($name, $posted)) {
                return true;
            }
            if (!in_array($posted[$name], ['', (string) $field['valueMap']['true']], true)) {
                return false;
            }
            $field['value'] = $posted[$name];
            unset($posted[$name]);
            return true;
        }
        if ($field['disabled'] || !empty($field['inventory'])) {
            return true;
        }
        if ($name === 'product[weight]' && !array_key_exists($name, $posted)
            && ($posted['product[product_has_weight]'] ?? null) === '0'
        ) {
            // A product without weight disables the field (product-form.js), so a save posts none.
            return true;
        }
        if (isset($field['useConfig'])) {
            return $this->restoreUseConfig($posted, $field);
        }
        if (isset($field['configFlag'])) {
            $flag = $posted[$field['configFlag']['name']] ?? null;
            if (!in_array($flag, ['0', '1'], true)) {
                return false;
            }
            unset($posted[$field['configFlag']['name']]);
            $field['configFlag']['checked'] = $flag === '1';
        }

        $root = explode('.', $field['scope'], 2)[0];
        $rootField = !empty($field['rootField']);
        if (isset($field['inherit'])) {
            return $this->restoreScopedField($posted, $field, $root);
        }
        $bundleMode = $bundleModes[$field['disabledBy'] ?? ''] ?? null;
        if ($bundleMode !== null) {
            $field['initiallyDisabledBy'] = $bundleMode === '0';
            return $this->restoreValue($posted, $field);
        }
        if ((!$rootField && !str_starts_with($name, 'product[')) || isset($field['condition'])
            || isset($field['disabledBy']) || $field['type'] === 'hidden'
            || (!$rootField && in_array($root, self::STRUCTURAL, true))
        ) {
            if (array_key_exists($name, $posted) || !$field['omitUntouched']) {
                $expected[$name] = (string) $field['value'];
            }
            return true;
        }

        return $this->restoreValue($posted, $field);
    }

    /**
     * A "Use Config Settings" pair posts its value with the flag, and in a store view with "Use Default Value".
     *
     * @param array<string,mixed> $posted
     * @param array $field
     * @return bool
     */
    private function restoreUseConfig(array &$posted, array &$field): bool
    {
        $name = $field['name'];
        $flagName = $field['useConfig']['name'];
        $inherit = isset($field['inherit']) ? ($posted[$field['inherit']['name']] ?? null) : null;
        if ($inherit !== null) {
            if (!in_array($inherit, ['0', '1'], true)) {
                return false;
            }
            unset($posted[$field['inherit']['name']]);
            $field['inherit']['originalValue'] = (string) $field['value'];
            $field['inherit']['originalChecked'] = $field['inherit']['checked'];
            $field['inherit']['checked'] = $inherit === '1';
        } elseif (isset($field['inherit']) && !array_key_exists($name, $posted)
            && !array_key_exists($flagName, $posted)
        ) {
            // An untouched store-view override posts nothing.
            return true;
        }
        $value = $posted[$name] ?? null;
        $flag = $posted[$flagName] ?? null;
        if (!is_string($value) || !in_array($flag, ['0', '1'], true)
            || ($flag === '0' && !in_array($value, ['0', '1'], true))
        ) {
            return false;
        }
        unset($posted[$name], $posted[$flagName]);
        $field['value'] = $flag === '1' ? '2' : $value;
        return true;
    }

    /**
     * Restore a store-view field and its "Use Default Value" checkbox.
     *
     * @param array<string,mixed> $posted
     * @param array $field
     * @param string $root The first segment of the field's scope.
     * @return bool
     */
    private function restoreScopedField(array &$posted, array &$field, string $root): bool
    {
        $inherit = $field['inherit'];
        $hasDefault = isset($inherit['defaultValue']);
        $name = $field['name'];
        $flag = $posted[$inherit['name']] ?? null;
        if ($flag === null) {
            return $hasDefault || !$inherit['checked'];
        }
        unset($posted[$inherit['name']]);
        if ($flag === '1') {
            if (!is_string($posted[$name] ?? null)) {
                return false;
            }
            unset($posted[$name]);
            if ($hasDefault) {
                $field['inherit']['originalValue'] = (string) $field['value'];
                $field['inherit']['originalChecked'] = $inherit['checked'];
                $field['value'] = $inherit['defaultValue'];
            }
            $field['inherit']['checked'] = true;
            return true;
        }
        if ($flag !== '0' || !str_starts_with($name, 'product[')
            || isset($field['condition']) || isset($field['disabledBy'])
            || $field['type'] === 'hidden' || in_array($root, self::STRUCTURAL, true)
        ) {
            return false;
        }

        $original = $field['value'];
        $field['inherit']['originalValue'] = is_array($original) ? implode(',', $original) : (string) $original;
        $field['inherit']['originalChecked'] = $inherit['checked'];
        $field['inherit']['checked'] = false;
        return $this->restoreValue($posted, $field);
    }

    /**
     * Put a posted value into the field when the field can show it.
     *
     * @param array<string,mixed> $posted
     * @param array $field
     * @return bool
     */
    private function restoreValue(array &$posted, array &$field): bool
    {
        $name = $field['name'];
        if ($field['type'] === FixedProductTax::TYPE) {
            return $this->fixedTax->restoreRows($posted, $field);
        }
        if (isset($field['rowField'])) {
            return $this->fields->restoreRows($posted, $field);
        }
        if ($field['type'] === 'multiselect') {
            return $this->restoreMultiSelect($posted, $field);
        }
        if (!array_key_exists($name, $posted)) {
            return (bool) $field['omitUntouched'];
        }
        $value = $posted[$name];
        if (is_string($value) && $value !== '' && isset($field['postDateFormat'])) {
            // Posted as Magento's date element writes it; the field shows it as a date.
            $value = UiDateFormat::toIso($value, (string) $field['postDateFormat']);
        }
        if (!is_string($value) || !$this->canDisplay($field, $value)) {
            return false;
        }

        $field['value'] = $value;
        $field['omitUntouched'] = false;
        unset($posted[$name]);
        return true;
    }

    /**
     * Restore the selected options a multiselect posted as an indexed list.
     *
     * @param array<string,mixed> $posted
     * @param array $field
     * @return bool
     */
    private function restoreMultiSelect(array &$posted, array &$field): bool
    {
        $name = $field['name'];
        $selected = [];
        while (array_key_exists($key = $name . '[' . count($selected) . ']', $posted)) {
            $value = $posted[$key];
            if (!is_string($value) || !$this->canDisplay($field, $value) || in_array($value, $selected, true)) {
                return false;
            }
            $selected[] = $value;
            unset($posted[$key]);
        }
        if ($selected) {
            $field['value'] = $selected;
            $field['omitUntouched'] = false;
        } elseif (($posted[$name] ?? null) === '' && empty($field['omitEmptySentinel'])) {
            $field['value'] = [];
            $field['omitUntouched'] = false;
            unset($posted[$name]);
        } elseif (!$field['omitUntouched'] && (array_filter((array) $field['value'], 'strlen')
            || empty($field['omitEmptySentinel']))) {
            return false;
        }
        return true;
    }

    /**
     * Whether the field can show a posted value: a known option, a valid date or number, or free text.
     *
     * @param array $field
     * @param string $value
     * @return bool
     */
    private function canDisplay(array $field, string $value): bool
    {
        if ($field['type'] === 'checkbox') {
            return in_array($value, array_map('strval', $field['valueMap']), true);
        }
        if (in_array($field['type'], ['select', 'multiselect'], true)) {
            foreach (PickerConfig::optionGroups($field['options']) as $options) {
                foreach ($options as $option) {
                    if (empty($option['disabled']) && (string) ($option['value'] ?? '') === $value) {
                        return true;
                    }
                }
            }
            return false;
        }
        if ($field['type'] === 'date' && $value !== '') {
            return preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $date)
                && checkdate((int) $date[2], (int) $date[3], (int) $date[1]);
        }
        $validation = $field['validation'];
        $digitText = isset($validation['validate-digits'], $validation['max_text_length']);
        if ($field['type'] === 'input' && $value !== '' && !$digitText
            && array_intersect_key($validation, array_flip([
                'validate-number', 'validate-zero-or-greater', 'validate-digits', 'validate-integer',
            ]))
        ) {
            return (bool) preg_match('/\A-?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?\z/', $value);
        }
        return in_array($field['type'], ['input', 'textarea', 'date', 'wysiwyg'], true);
    }

    /**
     * Hidden values a section must post back unchanged, keyed by input name.
     *
     * @param array $group
     * @return array<string,mixed>
     */
    private function preserved(array $group): array
    {
        $data = $group['data'] ?? [];
        if (($group['template'] ?? null) !== 'Hyva_AdminCompatibility::product/source-assignments.phtml') {
            return $data['preserved'] ?? [];
        }
        $expected = [];
        foreach ($data['rows'] as $index => $row) {
            $this->flatten($expected, $data['prefix'] . '[' . $index . ']', $row['values']);
        }
        return $expected;
    }

    /**
     * Flatten a nested posted value into input names such as `product[name][0]`.
     *
     * @param array<string,mixed> $values
     * @param string $name
     * @param mixed $value
     * @return void
     */
    private function flatten(array &$values, string $name, mixed $value): void
    {
        if (!is_array($value) || !$value) {
            $values[$name] = $value;
            return;
        }
        foreach ($value as $key => $item) {
            $this->flatten($values, $name . '[' . $key . ']', $item);
        }
    }

    /**
     * The save token purpose for this product and form, or null when a scoped or collection form has no revision.
     *
     * @param Product $product
     * @param array $form
     * @return string|null
     */
    private function purpose(Product $product, array $form): ?string
    {
        $purpose = self::STORE . ':' . $product->getTypeId();
        if ($product->getTypeId() === Bundle::TYPE_CODE && (int) $product->getStoreId() !== Store::DEFAULT_STORE_ID) {
            return isset($form['hidden'][ScopedComposite::MARKER]) ? $purpose : null;
        }
        if ($product->getTypeId() === Downloadable::TYPE_DOWNLOADABLE
            && (int) $product->getStoreId() !== Store::DEFAULT_STORE_ID
        ) {
            return isset($form['hidden'][ScopedDownloadable::TOKEN], $form['hidden'][ScopedDownloadable::TITLE_TOKEN])
                ? $purpose : null;
        }
        if (!$product->getId() || !isset(self::COLLECTION_SECTIONS[$product->getTypeId()])) {
            return $purpose;
        }

        $revision = $form['collectionDraftRevision'] ?? $this->collectionRevision($product, $form);
        return $revision === null ? null : $purpose . ':' . $revision;
    }

    /**
     * The token purpose that lets a draft change custom option types, tied to the options' revision.
     *
     * @param Product $product
     * @param array $form
     * @return string|null
     */
    private function customOptionPurpose(Product $product, array $form): ?string
    {
        if ($form['scoped'] || !$product->getId()) {
            return null;
        }
        foreach ($form['groups'] as $group) {
            if ($group['id'] === 'custom_options') {
                $revision = $this->customOptions->revision($group);
                return $revision === null ? null : self::STORE . ':custom_options:' . $revision;
            }
        }
        return null;
    }

    /**
     * A hash of the collection section's saved rows, so a draft is not restored over a changed collection.
     *
     * @param Product $product
     * @param array $form
     * @return string|null
     */
    private function collectionRevision(Product $product, array $form): ?string
    {
        $section = self::COLLECTION_SECTIONS[$product->getTypeId()] ?? null;
        foreach ($form['groups'] ?? [] as $group) {
            $values = $group['data']['preserved'] ?? null;
            if ($group['id'] === $section && is_array($values)) {
                if ($section === 'grouped') {
                    return $this->relationships->groupedRevision($group);
                }
                if ($section === 'configurable') {
                    unset($values[ConfigurableLinks::PROOF]);
                }
                ksort($values, SORT_STRING);
                return hash('sha256', $this->serializer->serialize($values));
            }
        }
        return null;
    }
}
