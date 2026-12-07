<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model;

use Hyva\AdminShell\Model\UserSettings;
use Hyva\AdminShell\Model\UserSettings\CodeRegistry;
use Hyva\AdminShell\Model\UserSettings\Sanitiser\Appearance;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\User;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class UserSettingsTest extends TestCase
{
    private AdapterInterface&MockObject $connection;
    /** @var list<array<string, mixed>> */
    private array $rows = [];
    /** @var list<array<string, mixed>> */
    private array $written = [];

    protected function setUp(): void
    {
        $this->connection = $this->createMock(AdapterInterface::class);
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $this->connection->method('select')->willReturn($select);
        $this->connection->method('fetchAll')->willReturnCallback(fn (): array => $this->rows);
        $this->connection->method('insertOnDuplicate')->willReturnCallback(function (string $table, array $data): int {
            $this->written[] = $data;
            $this->rows = [['code' => $data['code'], 'value' => $data['value'], 'updated_at' => '1700000000']];
            return 1;
        });
    }

    public function testReadsTheSignedInAdminsDocument(): void
    {
        $this->rows = [['code' => 'appearance', 'value' => '{"scheme":"dark"}', 'updated_at' => '1700000000']];
        $settings = $this->settings(7);

        self::assertSame(['scheme' => 'dark'], $settings->get('appearance'));
        self::assertSame([
            'value' => ['scheme' => 'dark'],
            'version' => UserSettings::version('{"scheme":"dark"}'),
            'updatedAt' => 1700000000,
        ], $settings->getEntry('appearance'));
        self::assertSame([], $settings->get('shortcuts'));
    }

    public function testNothingToReadWithoutAnAdmin(): void
    {
        $this->connection->expects(self::never())->method('fetchAll');

        self::assertNull($this->settings(null)->getEntry('appearance'));
    }

    public function testRejectsUnregisteredCodes(): void
    {
        $this->expectException(LocalizedException::class);

        $this->settings(7)->set('anything', ['a' => 1]);
    }

    public function testRejectsDocumentsOverTheLimit(): void
    {
        $this->expectException(LocalizedException::class);

        $this->settings(7)->set('shortcuts', ['keys' => str_repeat('x', 200)]);
    }

    public function testSanitisesAndStoresEmptyDocumentsAsObjects(): void
    {
        $settings = $this->settings(7);
        $settings->set('appearance', []);

        self::assertSame(['user_id' => 7, 'code' => 'appearance', 'value' => '{}'], $this->written[0]);

        $this->expectException(LocalizedException::class);
        $settings->set('appearance', ['not a name' => true]);
    }

    public function testMergesIntoTheStoredDocument(): void
    {
        $this->rows = [['code' => 'appearance', 'value' => '{"scheme":"dark","density":"compact"}', 'updated_at' => '1']];

        $merged = $this->settings(7)->merge('appearance', ['scheme' => null, 'motion' => 'reduced']);

        self::assertSame('{"density":"compact","motion":"reduced"}', $this->written[0]['value']);
        self::assertSame(['density' => 'compact', 'motion' => 'reduced'], $merged);
    }

    public function testWritingNeedsAnAdmin(): void
    {
        $this->expectException(LocalizedException::class);

        $this->settings(null)->set('appearance', ['scheme' => 'dark']);
    }

    private function settings(?int $userId): UserSettings
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $registry = new CodeRegistry($this->createStub(LoggerInterface::class), [
            'appearance' => ['maxSize' => 32768, 'inline' => true, 'sanitiser' => new Appearance()],
            'shortcuts' => ['maxSize' => 64],
        ]);
        $user = null;
        if ($userId !== null) {
            $user = $this->createStub(User::class);
            $user->method('getId')->willReturn($userId);
        }
        $session = $this->createStub(Session::class);
        $session->method('__call')->willReturnCallback(static fn (string $method) => $method === 'getUser' ? $user : null);

        return new UserSettings($resource, $registry, $session);
    }
}
