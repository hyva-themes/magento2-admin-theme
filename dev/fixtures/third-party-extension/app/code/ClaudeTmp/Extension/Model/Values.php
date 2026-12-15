<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Model;

use Magento\Framework\App\ResourceConnection;

/** Extension values kept outside Magento's entities, as many third-party modules do. */
class Values
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function load(string $type, int $id): array
    {
        $connection = $this->resource->getConnection();
        $data = $connection->fetchOne($connection->select()->from($this->resource->getTableName('claude_tmp_extension_value'), 'data')
            ->where('entity_type = ?', $type)->where('entity_id = ?', $id));
        return $data ? (array) json_decode($data, true) : [];
    }

    public function save(string $type, int $id, array $data): void
    {
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName('claude_tmp_extension_value'),
            ['entity_type' => $type, 'entity_id' => $id, 'data' => json_encode($data)], ['data']);
    }
}
