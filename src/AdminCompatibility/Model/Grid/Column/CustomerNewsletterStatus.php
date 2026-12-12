<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Filter\AbstractFilter;
use Magento\Customer\Block\Adminhtml\Edit\Tab\Newsletter\Grid\Filter\Status as Filter;
use Magento\Customer\Block\Adminhtml\Edit\Tab\Newsletter\Grid\Renderer\Status;
use Magento\Framework\DataObject;
use Magento\Newsletter\Model\Queue;

class CustomerNewsletterStatus implements LegacySelectFilterInterface
{
    public function supports(Column $column): bool
    {
        return StockClass::is($column->getRenderer(), Status::class)
            && $column->getIndex() === 'queue_status';
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function value(Column $column, DataObject $item): string
    {
        return (string) $column->getRenderer()->render($item);
    }

    public function filterOptions(AbstractFilter $filter): ?array
    {
        if (!StockClass::is($filter, Filter::class)) {
            return null;
        }
        return array_map(static fn (int $status): array => ['value' => (string) $status, 'label' => (string) Status::getStatus($status)], [
            Queue::STATUS_SENT, Queue::STATUS_CANCEL, Queue::STATUS_NEVER, Queue::STATUS_SENDING, Queue::STATUS_PAUSE,
        ]);
    }
}
