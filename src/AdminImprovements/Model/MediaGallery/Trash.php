<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\MediaGallery;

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
        $db = $this->connection();
        $table = $this->table(self::TABLE);
        $volume = $this->storage->volumeId();
        $claims = [];
        $db->beginTransaction();
        try {
            $assets = $db->fetchPairs($db->select()->from($this->table(self::ASSET), ['id', 'path'])
                ->where('id IN (?)', $ids)->order('id')->forUpdate(true));
            if (count($assets) !== count($ids) || count(array_unique($assets)) !== count($ids)
                || $db->fetchOne($db->select()->from($table, ['trash_id'])->where('claimed_asset_id IN (?)', $ids)->limit(1))
            ) {
                throw new LocalizedException(__('Some selected images are no longer available.'));
            }
            foreach ($assets as $id => $path) {
                $db->insert($table, [
                    'user_id' => $userId, 'claimed_asset_id' => $id, 'path' => $path, 'snapshot' => '{}',
                    'file_key' => bin2hex(random_bytes(16)), 'volume_id' => $volume, 'phase' => 'staging',
                    'retry_at' => new \Zend_Db_Expr('TIMESTAMPADD(MINUTE, 5, CURRENT_TIMESTAMP)'),
                ]);
                $claims[] = (int) $db->lastInsertId($table);
            }
            $db->commit();
        } catch (\Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }

        // All originals survive staging. A rolled-back batch can discard its private copies.
        $db->beginTransaction();
        try {
            $rows = $db->fetchAll($db->select()->from($table)->where('trash_id IN (?)', $claims)
                ->where('phase = ?', 'staging')->order('trash_id')->forUpdate(true));
            $assets = $db->fetchAssoc($db->select()->from($this->table(self::ASSET))
                ->where('id IN (?)', $ids)->order('id')->forUpdate(true));
            if (count($rows) !== count($ids) || count($assets) !== count($ids)) {
                throw new LocalizedException(__('Some selected images are no longer available.'));
            }
            $keywords = [];
            foreach ($db->fetchAll($db->select()->from($this->table(self::ASSET_KEYWORD))
                ->where('asset_id IN (?)', $ids)) as $record
            ) {
                $keywords[$record['asset_id']][] = (int) $record['keyword_id'];
            }
            foreach ($rows as $row) {
                $asset = $assets[$row['claimed_asset_id']];
                if ($asset['path'] !== $row['path']) {
                    throw new LocalizedException(__('The selected media path has changed.'));
                }
                $source = $this->storage->archive($row['path'], $row['file_key']);
                $db->update($table, [
                    'phase' => 'cleanup', 'retry_at' => null, 'title' => $asset['title'],
                    'snapshot' => $this->serializer->serialize([
                        'asset' => $asset, 'keywords' => $keywords[$asset['id']] ?? [], 'source' => $source,
                    ]),
                ], ['trash_id = ?' => $row['trash_id']]);
            }
            $db->delete($this->table(self::ASSET), ['id IN (?)' => $ids]);
            $db->commit();
        } catch (\Throwable $failure) {
            $db->rollBack();
            $this->service($claims, $volume);
            throw $failure;
        }

        if (!$this->service($claims, $volume)) {
            throw new LocalizedException(__('The images were archived. Media cleanup will be retried.'));
        }
    }

    public function getPage(int $userId, int $page): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()
            ->from($this->table(self::TABLE), ['trash_id', 'path', 'title', 'trashed_at'])
            ->where('user_id = ?', $userId)->where('restored = 0')->where('phase IN (?)', ['archived', 'cleanup'])
            ->where('trashed_at > ' . $this->cutoff())->order(['trashed_at DESC', 'trash_id DESC'])
            ->limit(self::PAGE_SIZE + 1, ($page - 1) * self::PAGE_SIZE));

        return ['items' => array_slice($rows, 0, self::PAGE_SIZE), 'hasMore' => count($rows) > self::PAGE_SIZE];
    }

    public function restore(int $userId, int $trashId): void
    {
        $db = $this->connection();
        $table = $this->table(self::TABLE);
        $volume = $this->storage->volumeId();
        $db->beginTransaction();
        try {
            $row = $db->fetchRow($db->select()->from($table)->where('trash_id = ?', $trashId)
                ->where('user_id = ?', $userId)->where('restored = 0')->where('phase IN (?)', ['archived', 'cleanup', 'restoring'])
                ->where('trashed_at > ' . $this->cutoff())->forUpdate(true));
            if (!$row) {
                throw new LocalizedException(__('This item is no longer in Trash.'));
            }
            $this->assertVolume($row, $volume);
            if ($row['phase'] !== 'restoring') {
                if (!$this->storage->hasArchive($row['file_key'])) {
                    throw new LocalizedException(__('The original file is missing from Trash.'));
                }
                if ($row['phase'] === 'cleanup') {
                    $this->cleanup($row);
                }
                $snapshot = $this->serializer->unserialize($row['snapshot']);
                if ($this->registeredAssets($row['path'], (int) $snapshot['asset']['id'])) {
                    throw new LocalizedException(__('A media asset already exists at the original location.'));
                }
                $this->storage->assertCanRestore($row['path']);
                $db->update($table, ['phase' => 'restoring', 'volume_id' => $volume, 'retry_at' => null],
                    ['trash_id = ?' => $trashId]);
            }
            $db->commit();
        } catch (\Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }
        if (!$this->advance($trashId, $volume, true)) {
            throw new LocalizedException(__('A media asset already exists at the original location.'));
        }
        $this->service([$trashId], $volume);
    }

    public function purgeExpired(): void
    {
        $db = $this->connection();
        $table = $this->table(self::TABLE);
        if (!$this->storage->isAvailable() || !$db->fetchOne($db->select()->from($table, ['trash_id'])->limit(1))) {
            return;
        }
        $volume = $this->storage->volumeId();
        $until = microtime(true) + 20;
        do {
            $ids = $db->fetchCol($db->select()->from($table, ['trash_id'])
                ->where('(volume_id IS NULL OR volume_id = ?)', $volume)
                ->where('(retry_at IS NULL OR retry_at <= CURRENT_TIMESTAMP)')
                ->where("(phase <> 'archived' OR restored = 1 OR trashed_at <= " . $this->cutoff() . ')')
                ->order(['retry_at', 'trash_id'])->limit(100));
            $this->service($ids, $volume);
        } while ($ids && microtime(true) < $until);
    }

    private function service(array $ids, string $volume): bool
    {
        $ok = true;
        foreach ($ids as $id) {
            try {
                $this->advance((int) $id, $volume);
            } catch (\Throwable $failure) {
                $ok = false;
                $this->resource->getConnection()->update($this->table(self::TABLE), [
                    'retry_at' => new \Zend_Db_Expr('TIMESTAMPADD(HOUR, 4, CURRENT_TIMESTAMP)'),
                ], ['trash_id = ?' => $id]);
                $this->logger->error('Media archive operation will be retried.', ['exception' => $failure, 'trash_id' => $id]);
            }
        }
        return $ok;
    }

    private function advance(int $id, string $volume, bool $restoring = false): bool
    {
        $db = $this->connection();
        $table = $this->table(self::TABLE);
        $ok = true;
        $db->beginTransaction();
        try {
            $row = $db->fetchRow($db->select()->from($table, ['*', 'expired' => new \Zend_Db_Expr('trashed_at <= ' . $this->cutoff())])
                ->where('trash_id = ?', $id)->forUpdate(true));
            if ($row) {
                $where = ['trash_id = ?' => $id];
                $this->assertVolume($row, $volume);
                if ((int) $row['restored']) {
                    $this->storage->removeRestoreStage($row['path'], $row['file_key']);
                    $this->storage->purge($row['file_key']);
                    $db->delete($table, $where);
                } elseif ($restoring && $row['phase'] !== 'restoring') {
                    $ok = false;
                } elseif ($row['phase'] === 'staging') {
                    $this->storage->purge($row['file_key']);
                    $db->delete($table, $where);
                } elseif ($row['phase'] === 'cleanup') {
                    $this->cleanup($row);
                    $db->update($table, ['phase' => 'archived', 'volume_id' => $volume, 'claimed_asset_id' => null,
                        'retry_at' => null], $where);
                } elseif ($row['phase'] === 'restoring') {
                    $ok = $this->finishRestore($row);
                } elseif ($row['phase'] === 'purging') {
                    $this->storage->purge($row['file_key']);
                    $db->delete($table, $where);
                } elseif ($row['phase'] === 'archived' && $row['expired']) {
                    $this->storage->removeDerivedFiles($row['path']);
                    $snapshot = $this->serializer->unserialize($row['snapshot']);
                    $assetId = (int) $snapshot['asset']['id'];
                    $content = $this->table(self::CONTENT_ASSET);
                    if ($db->isTableExists($content) && !$db->fetchOne($db->select()
                        ->from($this->table(self::ASSET), ['id'])->where('id = ?', $assetId)->forUpdate(true))
                    ) {
                        $db->delete($content, ['asset_id = ?' => $assetId]);
                    }
                    $db->update($table, ['phase' => 'purging', 'volume_id' => $volume, 'retry_at' => null], $where);
                }
            }
            $db->commit();
            return $ok;
        } catch (\Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }
    }

    private function cleanup(array $row): void
    {
        $snapshot = $this->serializer->unserialize($row['snapshot']);
        $registered = in_array($row['path'], $this->registeredAssets($row['path'], (int) $snapshot['asset']['id']), true);
        if (isset($snapshot['source'])) {
            $this->storage->removeOriginal($row['path'], $row['file_key'], $snapshot['source'], $registered);
        }
        if (!$registered) {
            $this->storage->removeDerivedFiles($row['path']);
        }
    }

    private function finishRestore(array $row): bool
    {
        $db = $this->resource->getConnection();
        $snapshot = $this->serializer->unserialize($row['snapshot']);
        $asset = $snapshot['asset'];
        $assetTable = $this->table(self::ASSET);
        $registered = $this->registeredAssets($row['path'], (int) $asset['id']);
        if ($registered || $this->storage->hasConflictingFile($row['path'], $row['file_key'])
            || ($row['expired'] && !$this->storage->ownsRestore($row['path'], $row['file_key']))
        ) {
            $this->storage->discardUnpublishedRestore($row['path'], $row['file_key'], in_array($row['path'], $registered, true));
            $db->update($this->table(self::TABLE), ['phase' => 'archived', 'claimed_asset_id' => null, 'retry_at' => null],
                ['trash_id = ?' => $row['trash_id']]);
            return false;
        }
        $db->insert($assetTable, array_intersect_key($asset, $db->describeTable($assetTable)));
        $this->restoreKeywords($db, (int) $asset['id'], $snapshot['keywords']);
        $this->storage->restore($row['path'], $row['file_key']);
        $db->update($this->table(self::TABLE), ['restored' => 1, 'claimed_asset_id' => null, 'retry_at' => null],
            ['trash_id = ?' => $row['trash_id']]);
        return true;
    }

    private function registeredAssets(string $path, int $assetId): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchCol($db->select()->from($this->table(self::ASSET), ['path'])
            ->where('path = ?', $path)->orWhere('id = ?', $assetId));
    }

    private function assertVolume(array $row, string $volume): void
    {
        $available = $row['volume_id'] === null ? ((int) $row['restored'] || $this->storage->hasArchive($row['file_key']))
            : $row['volume_id'] === $volume;
        if (!$available) {
            throw new LocalizedException(__('The archived file is unavailable on this node.'));
        }
    }

    private function cutoff(): string
    {
        return 'TIMESTAMPADD(DAY, -' . self::RETENTION_DAYS . ', CURRENT_TIMESTAMP)';
    }

    private function connection(): AdapterInterface
    {
        $db = $this->resource->getConnection();
        if ($db->getTransactionLevel()) {
            throw new \LogicException('Media archive operations require independent transactions.');
        }
        return $db;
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
