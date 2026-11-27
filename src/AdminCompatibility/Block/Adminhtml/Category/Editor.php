<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Category;

use Hyva\AdminCompatibility\Model\Category\DraftContext;
use Hyva\AdminCompatibility\Model\Routing\CategoryFormPage;
use Magento\Backend\Block\Store\Switcher;
use Magento\Backend\Block\Template;
use Magento\Catalog\Model\Category;

class Editor extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly CategoryFormPage $page,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getFormData(): ?array
    {
        return $this->page->getPrepared();
    }

    public function getSaveUrl(array $form): string
    {
        $params = ['store' => $form['store'], '_query' => [DraftContext::SUBMIT => '1']];
        if ($form['id']) {
            $params['id'] = $form['id'];
        }
        return $this->getUrl('catalog/category/save', $params);
    }

    public function getResetUrl(array $form): string
    {
        $target = ['store' => $form['store']] + ($form['parent']
            ? ['parent' => $form['parent']['id']] : ['id' => $form['id']]);

        return $this->getUrl(DraftContext::route($target), $target + ['_query' => [DraftContext::RESET => $form['recoveryToken']]]);
    }

    public function getCancelUrl(array $form): string
    {
        $parentId = $form['parent']['id'];
        return $parentId === Category::TREE_ROOT_ID
            ? $this->getUrl('catalog/category/index')
            : $this->getUrl('catalog/category/edit', ['id' => $parentId, 'store' => $form['store']]);
    }

    public function getStoreOptions(Switcher $switcher, array $form): array
    {
        if ($form['parent'] || !$switcher->isShow()) {
            return [];
        }

        $options = [];
        if ($switcher->hasDefaultOption()) {
            $options[''][] = [
                'id' => 0,
                'label' => __('All Store Views'),
                'url' => $this->getUrl('catalog/category/edit', ['id' => $form['id'], 'store' => 0]),
            ];
        }
        $path = array_map('intval', explode('/', $form['path']));
        foreach ($switcher->getWebsites() as $website) {
            foreach ($switcher->getStoreGroups($website) as $group) {
                $root = (int) $group->getRootCategoryId();
                $id = in_array($root, $path, true) ? $form['id'] : $root;
                foreach ($switcher->getStores($group) as $store) {
                    $options[$group->getName()][] = [
                        'id' => (int) $store->getId(),
                        'label' => $store->getName(),
                        'url' => $this->getUrl('catalog/category/edit', ['id' => $id, 'store' => $store->getId()]),
                    ];
                }
            }
        }

        return $options;
    }
}
