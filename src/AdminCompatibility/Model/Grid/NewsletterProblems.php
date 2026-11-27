<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Newsletter\Block\Adminhtml\Problem;
use Magento\Newsletter\Block\Adminhtml\Problem\Grid\Filter\Checkbox as CheckboxFilter;
use Magento\Newsletter\Block\Adminhtml\Problem\Grid\Renderer\Checkbox;

class NewsletterProblems extends LegacyListing
{
    public const SUBMISSION = 'hyva_admin_newsletter_problem';

    private ?string $bulkUrl = null;

    protected function supportsLayout(LegacyLayout $layout, Grid $grid): bool
    {
        $container = $layout->getParentName($grid->getNameInLayout());
        $block = $container ? $layout->getBlock($container) : false;
        $checkbox = $grid->getColumnSet() ? $grid->getColumn('checkbox') : false;
        $delete = $layout->getBlock('del.button');
        $unsubscribe = $layout->getBlock('unsubscribe.button');
        $url = $grid->getUrl('newsletter/problem/grid');
        if (!$block instanceof Problem || !in_array($block::class, [Problem::class, Problem::class . '\\Interceptor'], true)
            || $block->getTemplate() !== 'Magento_Newsletter::problem/list.phtml'
            || !$checkbox instanceof Column || $checkbox->getIndex() || $checkbox->getSortable()
            || $checkbox->getData('renderer') !== Checkbox::class || $checkbox->getData('filter') !== CheckboxFilter::class
            || !$delete instanceof Button || $delete->getOnclick() !== 'problemController.deleteSelected();'
            || !$unsubscribe instanceof Button || $unsubscribe->getOnclick() !== 'problemController.unsubscribe();'
            || count($layout->getChildNames($container)) !== 3
            || array_diff([$grid->getNameInLayout(), 'del.button', 'unsubscribe.button'], $layout->getChildNames($container))
            || $grid->getGridUrl() !== $url
        ) {
            return false;
        }

        $layout->unsetElement($checkbox->getNameInLayout());
        $this->bulkUrl = $url;

        return true;
    }

    public function getGrid(): array
    {
        $grid = parent::getGrid();
        if (empty($grid['items']) || $this->bulkUrl === null) {
            return $grid;
        }

        foreach ($grid['items'] as &$row) {
            $row['massaction_id'] = $row['problem_id'];
        }
        unset($row);
        $grid['bulk'] = [
            'field' => 'problem',
            'selectionFormat' => 'array',
            'actions' => [
                [
                    'url' => $this->bulkUrl,
                    'label' => __('Unsubscribe Selected'),
                    'message' => __('Unsubscribe the subscribers in the selected reports?'),
                    'option' => [],
                    'fields' => [self::SUBMISSION => '1', '_unsubscribe' => '1'],
                ],
                [
                    'url' => $this->bulkUrl,
                    'label' => __('Delete Selected Problems'),
                    'message' => __('Delete the selected newsletter problem reports?'),
                    'option' => [],
                    'fields' => [self::SUBMISSION => '1', '_delete' => '1'],
                ],
            ],
        ];

        return $grid;
    }
}
