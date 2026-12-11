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
    public function __construct(
        Template\Context $context,
        private readonly ProductFormPage $page,
        private readonly FallbackDiagnostics $diagnostics,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getFormData(): ?array
    {
        return $this->page->getPrepared();
    }

    public function getSaveUrl(array $form, ?string $back = 'edit'): string
    {
        return $this->getUrl('catalog/product/save', $this->getActionParams($form) + ($back === null ? [] : ['back' => $back]));
    }

    public function getValidationUrl(array $form): string
    {
        return $this->getUrl('catalog/product/validate', $this->getActionParams($form));
    }

    public function getAttributeSetPreviewUrl(array $form): string
    {
        return $this->getUrl('catalog/product/edit', $this->getActionParams($form) + [
            '_query' => [ProductFormPage::ATTRIBUTE_SET_PREVIEW => 1],
        ]);
    }

    private function getActionParams(array $form): array
    {
        return ($form['id'] ? ['id' => $form['id']] : []) + [
            'type' => $form['type'],
            'store' => $form['store'],
            'set' => $form['set'],
        ];
    }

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

    public function getStoreOptions(Switcher $switcher, array $form): array
    {
        $options = ['' => [[
            'id' => 0,
            // The design's name for Magento's admin scope (store 0): the values every store view starts from.
            'label' => __('Default configuration'),
            'url' => $this->getUrl('catalog/product/edit', ['id' => $form['id'], 'store' => 0]),
        ]]];
        foreach ($switcher->getWebsites() as $website) {
            foreach ($switcher->getStoreGroups($website) as $group) {
                foreach ($switcher->getStores($group) as $store) {
                    $options[$group->getName()][] = [
                        'id' => (int) $store->getId(),
                        'label' => $store->getName(),
                        'url' => $this->getUrl('catalog/product/edit', ['id' => $form['id'], 'store' => $store->getId()]),
                    ];
                }
            }
        }

        return $options;
    }
}
