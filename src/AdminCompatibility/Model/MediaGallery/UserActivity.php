<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\MediaGallery;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\MediaGalleryApi\Api\GetAssetsByIdsInterface;
use Magento\MediaGalleryApi\Api\IsPathExcludedInterface;

class UserActivity
{
    private const TABLE = 'hyva_admin_media_activity';
    private const LIMITS = ['favourites' => 500, 'recents' => 24, 'folders' => 8];

    public function __construct(
        private readonly Session $session,
        private readonly ResourceConnection $resource,
        private readonly Json $serializer,
        private readonly GetAssetsByIdsInterface $assets,
        private readonly IsPathExcludedInterface $excluded
    ) {
    }

    public function get(): array
    {
        $connection = $this->resource->getConnection();

        return $this->decode($connection->fetchOne($this->select($this->userId())));
    }

    public function save(string $type, int|string $value, bool $add = true): array
    {
        if ($type === 'folders') {
            if ($this->excluded->execute($value)) {
                throw new LocalizedException(__('This media folder is unavailable.'));
            }
        } elseif ($add) {
            $assets = $this->assets->execute([$value]);
            $asset = reset($assets);
            if (!$asset || $this->excluded->execute($asset->getPath())) {
                throw new LocalizedException(__('This media asset is unavailable.'));
            }
        }

        $user = $this->userId();
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $connection->beginTransaction();
        try {
            $connection->insertOnDuplicate($table, ['user_id' => $user, 'activity' => '{}'], ['user_id']);
            $activity = $this->decode($connection->fetchOne($this->select($user)->forUpdate(true)));
            $values = $activity[$type];
            if ($add && $type === 'favourites' && count($values) >= self::LIMITS[$type]
                && !in_array($value, $values, true)
            ) {
                $existing = array_map(static fn ($asset): int => $asset->getId(), $this->assets->execute($values));
                if (count($existing) >= self::LIMITS[$type]) {
                    throw new LocalizedException(__('You can save up to %1 favourite images.', self::LIMITS[$type]));
                }
                $values = array_intersect($values, $existing);
            }

            $values = array_values(array_filter($values, static fn (int|string $item): bool => $item !== $value));
            if ($add) {
                array_unshift($values, $value);
            }
            $values = array_slice($values, 0, self::LIMITS[$type]);
            if ($activity[$type] !== $values) {
                $activity[$type] = $values;
                $connection->update($table, ['activity' => $this->serializer->serialize($activity)], ['user_id = ?' => $user]);
            }
            $connection->commit();
        } catch (\Throwable $error) {
            $connection->rollBack();
            throw $error;
        }

        return $activity;
    }

    private function userId(): int
    {
        return (int) $this->session->getUser()?->getId();
    }

    private function select(int $user): \Magento\Framework\DB\Select
    {
        return $this->resource->getConnection()->select()
            ->from($this->resource->getTableName(self::TABLE), ['activity'])
            ->where('user_id = ?', $user);
    }

    private function decode(mixed $stored): array
    {
        return (is_string($stored) ? $this->serializer->unserialize($stored) : [])
            + ['favourites' => [], 'recents' => [], 'folders' => []];
    }
}
