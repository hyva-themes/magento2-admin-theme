<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;
use Magento\ImportExport\Block\Adminhtml\Grid\Column\Renderer;

class ImportFile implements LegacyRendererInterface
{
    private const FILES = [
        Renderer\Download::class => 'imported_file',
        Renderer\Error::class => 'error_file',
    ];

    public function supports(Column $column): bool
    {
        return $this->fileField($column) !== null;
    }

    public function getCell(): string
    {
        return 'link';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        $file = $item->getData($this->fileField($column));
        if ($file === null || $file === '') {
            return [];
        }
        if (!is_string($file)) {
            return null;
        }

        return [
            'label' => $file,
            'code' => '',
            'url' => $column->getUrl('adminhtml/history/download', ['filename' => $file]),
        ];
    }

    private function fileField(Column $column): ?string
    {
        $class = $column->getRenderer()::class;

        return self::FILES[$class] ?? self::FILES[str_replace('\\Interceptor', '', $class)] ?? null;
    }
}
