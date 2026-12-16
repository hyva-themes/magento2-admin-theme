<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Widget;

use Hyva\AdminCompatibility\Model\RuleForm\ProductConditionTree;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Search;
use Magento\CatalogWidget\Block\Product\Widget\Conditions;
use Magento\CatalogWidget\Model\Rule;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\ObjectManagerInterface;

class WidgetConditions
{
    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly ProductConditionTree $trees,
        private readonly ResolverInterface $locale,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls
    ) {
    }

    public function prepare(mixed $saved): ?array
    {
        $saved ??= [];
        if (!is_array($saved) || !class_exists(Rule::class)) {
            return null;
        }

        $tree = $this->trees->prepare($this->objects->create(Rule::class), $saved);
        $limit = (int) ini_get('max_input_vars');
        if (!$tree || ($limit > 0 && $tree['inputCount'] >= $limit)) {
            return null;
        }

        return [
            'conditions' => $tree + ['budget' => $limit > 0 ? $limit : PHP_INT_MAX],
            'treeNamespace' => 'parameters',
            'treeId' => 'ha-widget-conditions',
            'locale' => str_replace('_', '-', $this->locale->getLocale()),
            'skuSearch' => $this->authorization->isAllowed(Search::ADMIN_RESOURCE)
                ? $this->urls->getUrl('catalog/product/search') : '',
        ];
    }

    public function field(AbstractElement $option, array $editor): ?array
    {
        $renderer = $option->getRenderer();
        if (!StockClass::is($renderer, Conditions::class)
            || $renderer->getTemplate() !== 'Magento_CatalogWidget::product/widget/conditions.phtml'
            || $option->getType() !== 'text' || $option->getReadonly() || $option->getDisabled()
        ) {
            return null;
        }

        return [
            'type' => 'widget_conditions',
            'editor' => $editor + ['treeLabel' => (string) $option->getLabel()],
        ];
    }
}
