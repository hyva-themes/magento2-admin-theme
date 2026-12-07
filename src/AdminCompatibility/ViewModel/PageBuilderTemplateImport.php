<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Remote templates synchronised by Mage-OS Page Builder Template Import/Export, for the native Import Template dialog.
 *
 * Reads the module's table directly so the admin theme does not depend on the optional module's classes.
 */
class PageBuilderTemplateImport implements ArgumentInterface
{
    private const TABLE = 'remote_pagebuilder_template';
    private const LIMIT = 500;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * @return list<array{id: int, name: string, updated: ?string}>
     */
    public function getRemoteTemplates(): array
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        if (!$connection->isTableExists($table)) {
            return [];
        }

        $rows = $connection->fetchAll(
            $connection->select()
                ->from($table, ['entity_id', 'template_name', 'last_update'])
                ->order(['template_name ASC', 'entity_id ASC'])
                ->limit(self::LIMIT)
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['entity_id'],
            'name' => (string) $row['template_name'],
            'updated' => $row['last_update'] !== null ? (string) $row['last_update'] : null,
        ], $rows);
    }
}
