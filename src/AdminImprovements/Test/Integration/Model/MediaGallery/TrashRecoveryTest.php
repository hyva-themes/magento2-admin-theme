<?php

declare(strict_types=1);

namespace Hyva\AdminImprovements\Test\Integration\Model\MediaGallery;

use Hyva\AdminImprovements\Model\MediaGallery\Trash;
use Hyva\AdminImprovements\Model\MediaGallery\TrashStorage;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[DbIsolation(false)]
class TrashRecoveryTest extends TestCase
{
    public function testInterruptedRestoreAndExpiredBacklog(): void
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $db = $resource->getConnection();
        $prefix = 'hyva_test_' . bin2hex(random_bytes(5)) . '_';
        $tables = $this->createStub(ResourceConnection::class);
        $tables->method('getConnection')->willReturn($db);
        $tables->method('getTableName')->willReturnCallback(static fn (string $name): string => $prefix . $name);
        $trashTable = $tables->getTableName('hyva_admin_media_trash');
        $assetTable = $tables->getTableName('media_gallery_asset');
        $linksTable = $tables->getTableName('media_gallery_asset_keyword');

        $storage = $this->createStub(TrashStorage::class);
        $storage->method('volumeId')->willReturn(str_repeat('a', 32));
        $storage->method('isAvailable')->willReturn(true);
        $storage->method('hasArchive')->willReturnCallback(static fn (string $key): bool => $key !== str_repeat('0', 32));
        $interrupt = true;
        $storage->method('restore')->willReturnCallback(function () use (&$interrupt): void {
            if ($interrupt) {
                $interrupt = false;
                throw new \RuntimeException('Interrupted after file publication');
            }
        });
        $trash = new Trash($tables, $storage, new Json(), new NullLogger());

        try {
            $db->query("CREATE TEMPORARY TABLE $trashTable LIKE " . $resource->getTableName('hyva_admin_media_trash'));
            $db->query("CREATE TEMPORARY TABLE $assetTable (id INT PRIMARY KEY, path TEXT, title VARCHAR(255)) ENGINE=InnoDB");
            $db->query("CREATE TEMPORARY TABLE $linksTable (asset_id INT, keyword_id INT) ENGINE=InnoDB");
            $db->insert($assetTable, ['id' => 7, 'path' => 'wysiwyg/recovery.jpg', 'title' => 'Test']);
            $trash->move(42, [7]);
            $id = (int) $db->fetchOne("SELECT trash_id FROM $trashTable");
            try {
                $trash->restore(42, $id);
                self::fail('The injected failure should interrupt the restore.');
            } catch (\RuntimeException $exception) {
                self::assertSame('Interrupted after file publication', $exception->getMessage());
            }
            self::assertSame('restoring', $db->fetchOne("SELECT phase FROM $trashTable"));
            self::assertSame(0, (int) $db->fetchOne("SELECT COUNT(*) FROM $assetTable"));
            $trash->purgeExpired();
            self::assertSame(1, (int) $db->fetchOne("SELECT COUNT(*) FROM $assetTable WHERE id=7"));
            self::assertSame(0, (int) $db->fetchOne("SELECT COUNT(*) FROM $trashTable"));

            $db->insert($trashTable, ['user_id' => 42, 'file_key' => str_repeat('0', 32), 'path' => 'wysiwyg/unavailable.jpg',
                'snapshot' => '{}', 'trashed_at' => '2020-01-01 00:00:00']);
            $trash->move(42, [7]);
            $id = (int) $db->fetchOne("SELECT MAX(trash_id) FROM $trashTable");
            $db->update($trashTable, ['trashed_at' => '2020-01-01 00:00:00'], ['trash_id = ?' => $id]);
            self::assertSame([], $trash->getPage(42, 1)['items']);
            try {
                $trash->restore(42, $id);
                self::fail('An expired entry cannot be restored before the purge job.');
            } catch (LocalizedException) {
                $trash->purgeExpired();
            }
            self::assertSame(1, (int) $db->fetchOne("SELECT COUNT(*) FROM $trashTable"));
            self::assertSame(1, (int) $db->fetchOne("SELECT COUNT(*) FROM $trashTable WHERE retry_at > CURRENT_TIMESTAMP"));
        } finally {
            foreach ([$linksTable, $assetTable, $trashTable] as $table) {
                $db->query("DROP TEMPORARY TABLE IF EXISTS $table");
            }
        }
    }
}
