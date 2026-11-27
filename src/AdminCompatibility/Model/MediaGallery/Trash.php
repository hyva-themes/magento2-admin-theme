<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\MediaGallery;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

class Trash
{
    public const RETENTION_DAYS = 7;
    public const MAX_SELECTION = 100;
    public const PAGE_SIZE = 25;
    private const TABLE = 'hyva_admin_media_trash';
    private const ASSET = 'media_gallery_asset';
    private const KEYWORD = 'media_gallery_keyword';
    private const ASSET_KEYWORD = 'media_gallery_asset_keyword';
    private const CONTENT_ASSET = 'media_content_asset';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly TrashStorage $storage,
        private readonly Json $serializer,
        private readonly LoggerInterface $logger
    ) {
    }

    public function move(int $userId, array $ids): void
    {
        $connection = $this->resource->getConnection();
        $assetTable = $this->table(self::ASSET);
        $keywordTable = $this->table(self::ASSET_KEYWORD);
        $moved = [];
        $connection->beginTransaction();
        try {
            $assets = $connection->fetchAll(
                $connection->select()->from($assetTable)->where('id IN (?)', $ids)->order('id')->forUpdate(true)
            );
            if (count($assets) !== count($ids)
                || count(array_unique(array_column($assets, 'path'))) !== count($ids)
            ) {
                throw new LocalizedException(__('Some selected images are no longer available.'));
            }

            $keywords = [];
            foreach ($connection->fetchAll(
                $connection->select()->from($keywordTable)->where('asset_id IN (?)', $ids)
            ) as $record) {
                $keywords[$record['asset_id']][] = (int) $record['keyword_id'];
            }

            foreach ($assets as $asset) {
                $path = (string) $asset['path'];
                $key = bin2hex(random_bytes(16));
                $snapshot = $this->serializer->serialize([
                    'asset' => $asset,
                    'keywords' => $keywords[$asset['id']] ?? [],
                ]);
                $connection->insert($this->table(self::TABLE), [
                    'user_id' => $userId,
                    'file_key' => $key,
                    'path' => $path,
                    'title' => $asset['title'],
                    'snapshot' => $snapshot,
                ]);
                $this->storage->move($path, $key);
                $moved[$key] = $path;
            }
            // Magento's path-based deletion also matches longer paths with the same prefix.
            $connection->delete($assetTable, ['id IN (?)' => $ids]);
            $connection->commit();
        } catch (\Throwable $failure) {
            foreach ($moved as $key => $path) {
                try {
                    $this->storage->restore($path, $key);
                    $this->storage->purge($key);
                } catch (\Throwable $restoreFailure) {
                    $this->logger->critical('Could not roll back a media move', [
                        'path' => $path,
                        'file_key' => $key,
                        'exception' => $restoreFailure,
                    ]);
                }
            }
            $connection->rollBack();
            throw $failure;
        }
    }

    public function getPage(int $userId, int $page): array
    {
        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll($connection->select()
            ->from($this->table(self::TABLE), ['trash_id', 'path', 'title', 'trashed_at'])
            ->where('user_id = ?', $userId)->where('restored = 0')->order(['trashed_at DESC', 'trash_id DESC'])
            ->limit(self::PAGE_SIZE + 1, ($page - 1) * self::PAGE_SIZE));

        return ['items' => array_slice($rows, 0, self::PAGE_SIZE), 'hasMore' => count($rows) > self::PAGE_SIZE];
    }

    public function restore(int $userId, int $trashId): void
    {
        $connection = $this->resource->getConnection();
        $trashTable = $this->table(self::TABLE);
        $restored = null;
        $connection->beginTransaction();
        try {
            $row = $connection->fetchRow($connection->select()->from($trashTable)
                ->where('trash_id = ?', $trashId)->where('user_id = ?', $userId)->where('restored = 0')->forUpdate(true));
            if (!$row) {
                throw new LocalizedException(__('This item is no longer in Trash.'));
            }

            $snapshot = $this->serializer->unserialize($row['snapshot']);
            $asset = $snapshot['asset'];
            $assetTable = $this->table(self::ASSET);
            if ($connection->fetchOne($connection->select()->from($assetTable, ['id'])
                ->where('path = ?', $row['path'])->limit(1))
            ) {
                throw new LocalizedException(__('A media asset already exists at the original location.'));
            }
            $connection->insert($assetTable, array_intersect_key($asset, $connection->describeTable($assetTable)));
            $this->restoreKeywords($connection, (int) $asset['id'], $snapshot['keywords']);
            $restored = $this->storage->restore($row['path'], $row['file_key']);
            $connection->update($trashTable, ['restored' => 1], ['trash_id = ?' => $trashId]);
            $connection->commit();
        } catch (\Throwable $failure) {
            try {
                if ($restored !== null) {
                    $this->storage->removeRestoredFile($row['path'], $restored);
                }
            } finally {
                $connection->rollBack();
            }
            throw $failure;
        }

        try {
            $this->storage->purge($row['file_key'], true);
            $connection->delete($trashTable, ['trash_id = ?' => $trashId]);
        } catch (\Throwable $failure) {
            $this->logger->warning('Could not remove a restored media trash file', ['exception' => $failure]);
        }
    }

    public function purgeExpired(): void
    {
        $connection = $this->resource->getConnection();
        $table = $this->table(self::TABLE);
        $ids = $connection->fetchCol($connection->select()->from($table, ['trash_id'])
            ->where('trashed_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL ? DAY)', self::RETENTION_DAYS)
            ->order(['trashed_at', 'trash_id'])->limit(500));
        $contentTable = $this->table(self::CONTENT_ASSET);
        $hasContent = $ids && $connection->isTableExists($contentTable);
        foreach ($ids as $id) {
            $connection->beginTransaction();
            try {
                $row = $connection->fetchRow($connection->select()->from($table)
                    ->where('trash_id = ?', $id)->forUpdate(true));
                if ($row) {
                    if (!$row['restored'] && $hasContent) {
                        $snapshot = $this->serializer->unserialize($row['snapshot']);
                        $connection->delete($contentTable, ['asset_id = ?' => (int) $snapshot['asset']['id']]);
                    }
                    $this->storage->purge($row['file_key'], (bool) $row['restored']);
                    $connection->delete($table, ['trash_id = ?' => $id]);
                }
                $connection->commit();
            } catch (\Throwable $failure) {
                $connection->rollBack();
                $this->logger->error('Could not purge a media trash file', ['exception' => $failure, 'trash_id' => $id]);
                continue;
            }

            if ($row && !$row['restored']) {
                try {
                    $this->storage->removeDerivedFiles($row['path']);
                } catch (\Throwable $failure) {
                    $this->logger->warning('Could not remove a derived file for expired media', ['exception' => $failure]);
                }
            }
        }
    }

    private function restoreKeywords(AdapterInterface $connection, int $assetId, array $keywords): void
    {
        if (!$keywords) {
            return;
        }
        $ids = $connection->fetchCol($connection->select()->from($this->table(self::KEYWORD), ['id'])
            ->where('id IN (?)', $keywords));
        if ($ids) {
            $connection->insertMultiple($this->table(self::ASSET_KEYWORD), array_map(
                static fn ($id): array => ['asset_id' => $assetId, 'keyword_id' => $id],
                $ids
            ));
        }
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
