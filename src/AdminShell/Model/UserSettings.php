<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Hyva\AdminShell\Api\UserSettingsInterface;
use Hyva\AdminShell\Model\UserSettings\CodeDefinition;
use Hyva\AdminShell\Model\UserSettings\CodeRegistry;
use Hyva\AdminShell\Model\UserSettings\MergePatch;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

/**
 * Each admin's settings documents in hyva_admin_user, one row per admin and code. A request loads all of an admin's
 * rows at once (there are only a few) and keeps them until it writes.
 */
class UserSettings implements UserSettingsInterface
{
    public const TABLE = 'hyva_admin_user';
    public const MAX_DEPTH = 16;
    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_PRESERVE_ZERO_FRACTION;

    /** @var array<int, array<string, array{value: array<mixed>, version: string, updatedAt: int}>> */
    private array $entries = [];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CodeRegistry $registry,
        private readonly Session $session
    ) {
    }

    public function get(string $code, ?int $userId = null): array
    {
        return $this->getEntry($code, $userId)['value'] ?? [];
    }

    public function getEntry(string $code, ?int $userId = null): ?array
    {
        $this->definition($code);
        $userId = $this->resolveUser($userId);

        return $userId === null ? null : ($this->load($userId)[$code] ?? null);
    }

    public function set(string $code, array $value, ?int $userId = null): void
    {
        $definition = $this->definition($code);
        $userId = $this->requireUser($userId);
        $json = $this->encode($value, $definition);
        if ($definition->sanitiser !== null) {
            $json = $this->encode($definition->sanitiser->sanitise($value, $userId), $definition);
        }

        $this->resource->getConnection()->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            ['user_id' => $userId, 'code' => $code, 'value' => $json],
            ['value']
        );
        unset($this->entries[$userId]);
    }

    public function merge(string $code, array $patch, ?int $userId = null): array
    {
        $userId = $this->requireUser($userId);
        $value = MergePatch::apply($this->get($code, $userId), $patch);
        $value = is_array($value) ? $value : [];
        $this->set($code, $value, $userId);

        return $this->get($code, $userId);
    }

    public function delete(string $code, ?int $userId = null): void
    {
        $this->definition($code);
        $userId = $this->requireUser($userId);
        $connection = $this->resource->getConnection();
        $connection->delete($this->resource->getTableName(self::TABLE), [
            'user_id = ?' => $userId,
            'code = ?' => $code,
        ]);
        unset($this->entries[$userId]);
    }

    /**
     * @return array<string, array{value: array<mixed>, version: string, updatedAt: int}>
     */
    private function load(int $userId): array
    {
        if (!isset($this->entries[$userId])) {
            $connection = $this->resource->getConnection();
            $select = $connection->select()
                ->from($this->resource->getTableName(self::TABLE), [
                    'code',
                    'value',
                    'updated_at' => new \Zend_Db_Expr('UNIX_TIMESTAMP(updated_at)'),
                ])
                ->where('user_id = ?', $userId);
            $this->entries[$userId] = [];
            foreach ($connection->fetchAll($select) as $row) {
                $json = (string) $row['value'];
                try {
                    $value = json_decode($json, true, self::MAX_DEPTH + 1, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    $value = [];
                }
                $this->entries[$userId][(string) $row['code']] = [
                    'value' => is_array($value) ? $value : [],
                    'version' => self::version($json),
                    'updatedAt' => (int) $row['updated_at'],
                ];
            }
        }

        return $this->entries[$userId];
    }

    /**
     * A short hash of the stored JSON: the browser compares it with the one it last saw.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Keep the public settings version helper.
    public static function version(string $json): string
    {
        return substr(sha1($json), 0, 16);
    }

    private function encode(array $value, CodeDefinition $definition): string
    {
        if ($this->depth($value) > self::MAX_DEPTH) {
            throw new LocalizedException(__('These settings are nested too deeply to save.'));
        }
        // An empty document is stored as an object, the shape every client expects.
        $json = json_encode($value === [] ? new \stdClass() : $value, self::JSON_FLAGS);
        if (strlen($json) > $definition->maxSize) {
            throw new LocalizedException(__('These settings are too large to save.'));
        }

        return $json;
    }

    private function depth(array $value): int
    {
        $depth = 1;
        foreach ($value as $item) {
            if (is_array($item)) {
                $depth = max($depth, 1 + $this->depth($item));
            }
        }

        return $depth;
    }

    private function definition(string $code): CodeDefinition
    {
        $definition = $this->registry->get($code);
        if ($definition === null) {
            throw new LocalizedException(__('"%1" isn’t a registered admin user setting.', $code));
        }

        return $definition;
    }

    private function resolveUser(?int $userId): ?int
    {
        $userId ??= (int) $this->session->getUser()?->getId();

        return $userId > 0 ? $userId : null;
    }

    private function requireUser(?int $userId): int
    {
        return $this->resolveUser($userId)
            ?? throw new LocalizedException(__('Sign in to save your settings.'));
    }
}
