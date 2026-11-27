<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Cache\Grid\Column\Statuses;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\Options;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\DataObject;

class CacheStatus implements LegacyFrameRendererInterface
{
    private ?array $invalidated = null;

    public function __construct(private readonly TypeListInterface $types)
    {
    }

    public function supports(Column $column): bool
    {
        return in_array($column::class, [Statuses::class, Statuses::class . '\\Interceptor'], true)
            && $column->getFrameCallback() === [$column, 'decorateStatus']
            && in_array($column->getRenderer()::class, [Options::class, Options::class . '\\Interceptor'], true);
    }

    public function getCell(): string
    {
        return 'status';
    }

    public function value(Column $column, DataObject $item): array
    {
        $this->invalidated ??= $this->types->getInvalidated();
        if (isset($this->invalidated[$item->getId()])) {
            return ['label' => (string) __('Invalidated'), 'tone' => 'warning'];
        }

        return [
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
            'label' => html_entity_decode((string) $column->getRenderer()->render($item), ENT_QUOTES | ENT_HTML5),
            'tone' => $item->getStatus() ? 'success' : 'danger',
        ];
    }
}
