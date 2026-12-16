<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Product;

use Hyva\AdminCompatibility\Model\Routing\ProductFormPage;
use Hyva\AdminCompatibility\Model\Routing\ProductFrame;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Store\Switcher;
use Magento\Backend\Block\Template;

class Editor extends Template
{
    /**
     * Takes the prepared product form page and the fallback diagnostics.
     *
     * @param Template\Context $context
     * @param ProductFormPage $page
     * @param FallbackDiagnostics $diagnostics
     * @param array $data
     */
    public function __construct(
        Template\Context $context,
        private readonly ProductFormPage $page,
        private readonly FallbackDiagnostics $diagnostics,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The product form prepared for the native editor, or null when the page falls back.
     *
     * @return array|null
     */
    public function getFormData(): ?array
    {
        return $this->page->getPrepared();
    }

    /**
     * The product save URL for the form's product, type, store view and attribute set.
     *
     * @param array $form
     * @param string|null $back Where Magento goes after saving; null for its default.
     * @return string
     */
    public function getSaveUrl(array $form, ?string $back = 'edit'): string
    {
        return $this->getUrl(
            'catalog/product/save',
            $this->getActionParams($form) + ($back === null ? [] : ['back' => $back])
        );
    }

    /**
     * The product validation URL for the form's product, type, store view and attribute set.
     *
     * @param array $form
     * @return string
     */
    public function getValidationUrl(array $form): string
    {
        return $this->getUrl('catalog/product/validate', $this->getActionParams($form));
    }

    /**
     * The edit URL that previews the form with another attribute set.
     *
     * @param array $form
     * @return string
     */
    public function getAttributeSetPreviewUrl(array $form): string
    {
        return $this->getUrl('catalog/product/edit', $this->getActionParams($form) + [
            '_query' => [ProductFormPage::ATTRIBUTE_SET_PREVIEW => 1],
        ]);
    }

    /**
     * The route params that identify the form's product: id (when saved), type, store and attribute set.
     *
     * @param array $form
     * @return array
     */
    /**
     * Where Discard goes: the same page, except on a new product that shows a refused save. Magento keeps that draft
     * in the session until a save holds, so its Discard opens the new product form with the draft dropped.
     *
     * @param array $form
     * @return string
     */
    public function getDiscardUrl(array $form): string
    {
        return !$form['id'] && !empty($form['restoredDraft'])
            ? $this->getUrl('catalog/product/new', $this->getActionParams($form) + ['_query' => [ProductFormPage::DISCARD => '1']])
            : '';
    }

    private function getActionParams(array $form): array
    {
        return ($form['id'] ? ['id' => $form['id']] : []) + [
            'type' => $form['type'],
            'store' => $form['store'],
            'set' => $form['set'],
        ];
    }

    /**
     * The product's page in Magento's own workspace, optionally embedded in a frame and opened at a section.
     *
     * @param array $form
     * @param bool $embedded
     * @param string $section
     * @return string
     */
    public function getWorkspaceUrl(array $form, bool $embedded = false, string $section = ''): string
    {
        if ($embedded) {
            $this->diagnostics->useFallback('embedded');
        }
        $params = [
            'id' => $form['id'],
            'store' => $form['store'],
            'set' => $form['set'],
            'type' => $form['type'],
            '_query' => $embedded
                ? [ProductFrame::PARAM => '1', SelectTheme::LEGACY_PARAM => '1']
                : [ProductFrame::WORKSPACE_PARAM => 'magento'],
        ];
        if ($section !== '') {
            $params['_fragment'] = $section;
        }

        return $this->getUrl('catalog/product/edit', $params);
    }

    /**
     * The scope picker's options: Default configuration, then each store view grouped by store.
     *
     * @param Switcher $switcher
     * @param array $form
     * @return array<string,array>
     */
    public function getStoreOptions(Switcher $switcher, array $form): array
    {
        $options = ['' => [[
            'id' => 0,
            // The design's name for Magento's admin scope (store 0): the values every store view starts from.
            'label' => __('Default configuration'),
            'url' => $this->getUrl('catalog/product/edit', ['id' => $form['id'], 'store' => 0]),
            // Kept to name the page's scope when Magento's switcher does not offer it (a role limited to websites).
            'offered' => (bool) $switcher->hasDefaultOption(),
        ]]];
        foreach ($switcher->getWebsites() as $website) {
            foreach ($switcher->getStoreGroups($website) as $group) {
                foreach ($switcher->getStores($group) as $store) {
                    $options[$group->getName()][] = [
                        'id' => (int) $store->getId(),
                        'label' => $store->getName(),
                        'url' => $this->getUrl(
                            'catalog/product/edit',
                            ['id' => $form['id'], 'store' => $store->getId()]
                        ),
                    ];
                }
            }
        }

        return $options;
    }
}
