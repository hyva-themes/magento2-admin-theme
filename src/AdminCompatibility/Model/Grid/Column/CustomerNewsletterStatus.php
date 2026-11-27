<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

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
        return in_array($column->getRenderer()::class, [Status::class, Status::class . '\\Interceptor'], true)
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
        if (!in_array($filter::class, [Filter::class, Filter::class . '\\Interceptor'], true)) {
            return null;
        }
        return array_map(static fn (int $status): array => ['value' => (string) $status, 'label' => (string) Status::getStatus($status)], [
            Queue::STATUS_SENT, Queue::STATUS_CANCEL, Queue::STATUS_NEVER, Queue::STATUS_SENDING, Queue::STATUS_PAUSE,
        ]);
    }
}
