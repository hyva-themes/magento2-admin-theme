<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Review;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Block\Widget\Form\Generic;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Review\Block\Adminhtml\Rating\Detailed;
use Magento\Review\Block\Adminhtml\Rating\Summary;
use Magento\Review\Model\Review;

class ReviewFormFields
{
    public function __construct(
        private readonly LegacyFields $fields,
        private readonly ReviewRatings $ratings,
        private readonly CustomerRepositoryInterface $customers,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function prepare(Generic $block, ProductInterface $product, ?Review $review, array $draft = []): ?array
    {
        $creating = $review === null;
        $block->setTemplate('')->toHtml();
        $form = $block->getForm();
        $fieldset = $form instanceof Form ? $form->getElement($creating ? 'add_review_form' : 'review_details') : null;
        if (!$fieldset instanceof Fieldset || $form->getMethod() !== 'post') {
            return null;
        }
        $notes = $creating ? ['product_name', 'detailed-rating'] : ['product_name', 'detailed-rating', 'customer', 'summary-rating'];
        foreach ($notes as $name) {
            if ($form->getElement($name)?->getType() !== 'note') {
                return null;
            }
            $fieldset->removeField($name);
        }
        if ($creating) {
            $style = $fieldset->getBeforeElementHtml();
            if (!is_string($style) || !$this->isStockVisibilityMarkup($style)) {
                return null;
            }
            if ($form->getElement('product_id')?->getType() !== 'hidden') {
                return null;
            }
            $form->getElement('product_id')->setValue((int) $product->getId());
            $fieldset->setBeforeElementHtml('');
        } elseif ($form->getElement('detail')?->getStyle() === 'height:24em;') {
            $form->getElement('detail')->setStyle('');
        }

        $hiddenStores = [];
        $visibility = $form->getElement('select_stores');
        if (!$creating && $visibility?->getType() === 'hidden' && $visibility->getName() === 'stores[]') {
            $hiddenStores = array_map('intval', (array) $visibility->getValue());
            $fieldset->removeField('select_stores');
        }

        if (($data = $this->fields->translate($form)) === null) {
            return null;
        }
        $blocks = $block->getLayout()->getAllBlocks();
        $detailed = array_filter($blocks, static fn ($child): bool => $child instanceof Detailed);
        $summary = array_filter($blocks, static fn ($child): bool => $child instanceof Summary);
        if (count($detailed) !== 1 || count($summary) !== ($creating ? 0 : 1)) {
            return null;
        }
        $detailBlock = reset($detailed);
        $stores = $draft ? $this->restore($data, $draft) : null;
        $previous = $review?->getStores();
        $ratingRequest = $creating && $stores ? $detailBlock->getRequest() : null;
        $ratingParams = [];
        if ($ratingRequest) {
            foreach (['select_stores' => $stores, 'ratings' => null] as $param => $value) {
                $ratingParams[$param] = $ratingRequest->getParam($param);
                $ratingRequest->setParam($param, $value);
            }
            $detailBlock->setIndependentMode()->unsetData('rating_collection');
        }
        if ($review && $stores !== null) {
            $review->setStores($stores);
            $detailBlock->unsetData('rating_collection');
        }
        try {
            $ratings = $this->ratings->translate($detailBlock);
        } finally {
            if ($ratingRequest) {
                foreach ($ratingParams as $param => $value) {
                    $ratingRequest->setParam($param, $value);
                }
            }
            if ($review && $stores !== null) {
                $review->setStores($previous);
            }
        }
        if ($ratings === null) {
            return null;
        }
        foreach ($ratings as &$rating) {
            $selected = (int) ($draft['ratings'][$rating['id']] ?? 0);
            if (in_array($selected, array_column($rating['options'], 'value'), true)) {
                $rating['selected'] = $selected;
            }
        }
        unset($rating);

        $ratingSummary = $creating ? null : reset($summary)->getRatingSummary();
        $score = $ratingSummary && $ratingSummary->getCount()
            ? min(100, max(0, (int) ceil($ratingSummary->getSum() / $ratingSummary->getCount()))) : null;
        $productUrl = $this->authorization->isAllowed('Magento_Catalog::products')
            ? $block->getUrl('catalog/product/edit', ['id' => $product->getId()]) : null;

        return $data + [
            'action' => $form->getAction(),
            'product' => ['name' => $product->getName(), 'sku' => $product->getSku(), 'url' => $productUrl],
            'author' => $review ? $this->author($block, $review) : null,
            'summary' => $score,
            'ratings' => $ratings,
            'hiddenStores' => $hiddenStores,
            'ratingsUrl' => $visibility && !($visibility->getType() === 'hidden')
                ? $block->getUrl('hyva_admin_config/review/ratings', $review ? ['id' => $review->getId()] : []) : null,
        ];
    }

    private function restore(array &$editor, array $draft): ?array
    {
        $stores = null;
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $name = $field['name'];
                if (!empty($field['disabled'])) {
                    continue;
                }
                if (isset($draft[$name]) && in_array($field['type'], ['text', 'textarea'], true)) {
                    $field['value'] = $draft[$name];
                } elseif ($name === 'status_id' && $field['type'] === 'select'
                    && in_array($draft[$name], $this->allowedOptions($field), true)
                ) {
                    $field['value'] = $draft[$name];
                } elseif (in_array($name, ['stores', 'select_stores'], true) && $field['type'] === 'multiselect') {
                    $stores = array_values(array_intersect($draft['stores'], $this->allowedOptions($field)));
                    $field['value'] = $stores;
                }
            }
            unset($field);
        }

        return $stores;
    }

    private function allowedOptions(array $field): array
    {
        $values = [];
        foreach (PickerConfig::optionGroups($field['options']) as $options) {
            foreach ($options as $option) {
                if (!$option['disabled']) {
                    $values[] = (string) $option['value'];
                }
            }
        }

        return $values;
    }

    private function isStockVisibilityMarkup(string $html): bool
    {
        if (preg_match('~\A<style(?:\s[^>]*)?>\s*#edit_form\s*\{\s*display:\s*none;\s*\}\s*</style>\z~', trim($html))) {
            return true;
        }
        $normalised = preg_replace('/\belem[A-Za-z0-9]+Array\b/', 'elements', trim($html));
        $normalised = preg_replace('/\s+/', ' ', $normalised);

        return $normalised === '<script type="text&#x2F;javascript"> var elements = document.querySelectorAll(\'#edit_form\');'
            . " if(elements.length !== 'undefined'){ elements.forEach(function(element) { if (element) {"
            . " element.style.display = 'none'; } }); }</script>";
    }

    private function author(Generic $block, Review $review): array
    {
        $id = (int) $review->getCustomerId();
        if ($id) {
            try {
                $customer = $this->customers->getById($id);
                $allowed = $this->authorization->isAllowed('Magento_Customer::manage');

                return [
                    'name' => trim($customer->getFirstname() . ' ' . $customer->getLastname()),
                    'url' => $allowed ? $block->getUrl('customer/index/edit', ['id' => $id, 'active_tab' => 'review']) : null,
                    'email' => $allowed ? $customer->getEmail() : null,
                ];
            } catch (NoSuchEntityException) {
                // The review remains after its customer is deleted.
            }
        }

        return ['name' => (int) $review->getStoreId() === 0 ? __('Administrator') : __('Guest')];
    }
}
