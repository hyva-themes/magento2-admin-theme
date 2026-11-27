<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\System\Store\Grid\Render;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;
use Magento\Framework\Interception\InterceptorInterface;

class StoreLink implements LegacyRendererInterface
{
    private const COLUMNS = [
        Render\Website::class => ['name', 'website_id', 'code', 'editWebsite'],
        Render\Group::class => ['group_title', 'group_id', 'group_code', 'editGroup'],
        Render\Store::class => ['store_title', 'store_id', 'store_code', 'editStore'],
    ];

    public function supports(Column $column): bool
    {
        $metadata = $this->metadata($column);

        return $metadata && $metadata[0] === $column->getIndex();
    }

    public function getCell(): string
    {
        return 'link';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        [$key, $id, $code, $action] = $this->metadata($column);
        $label = $item->getData($key);
        $itemId = $item->getData($id);
        $itemCode = $item->getData($code) ?? '';
        if ($label === null || $label === '') {
            return [];
        }
        if (!is_scalar($label) || !is_scalar($itemCode)
            || (!is_int($itemId) && !is_string($itemId)) || !ctype_digit((string) $itemId)
        ) {
            return null;
        }

        return [
            'label' => (string) $label,
            'code' => (string) $itemCode,
            'url' => $column->getUrl('adminhtml/system_store/' . $action, [$id => $itemId]),
        ];
    }

    private function metadata(Column $column): array
    {
        $renderer = $column->getRenderer();
        $class = $renderer instanceof InterceptorInterface ? get_parent_class($renderer) : $renderer::class;

        return self::COLUMNS[$class] ?? [];
    }
}
