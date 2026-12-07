<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\Style;

use Hyva\AdminFoundation\Model\Style\Aggregate;
use Hyva\AdminFoundation\Model\Style\Registry;
use Magento\Framework\App\State;
use Magento\Framework\App\View\Deployment\Version\StorageInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class AggregateTest extends TestCase
{
    private string $root;
    private string $fingerprint;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hyva-aggregate-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/pub/static', 0777, true);
        $this->fingerprint = hash('sha256', 'inputs');
    }

    protected function tearDown(): void
    {
        (new \Magento\Framework\Filesystem\Io\File())->rmdir($this->root, true);
    }

    public function testDevelopmentUsesTheBuildOfTheCurrentInputs(): void
    {
        $aggregate = $this->aggregate(State::MODE_DEVELOPER, '', $this->fingerprint);
        $native = $aggregate->publish($this->fingerprint, '.n{}', '.c{}');

        self::assertStringEndsWith(
            '/pub/static/_cache/admin/' . substr($this->fingerprint, 0, 16) . '/native-' . substr(hash('sha256', '.n{}'), 0, 16) . '.css',
            $native
        );
        self::assertSame('.n{}', file_get_contents($native));
        $compat = $aggregate->getValidPath('Hyva/admin', Aggregate::COMPAT);
        self::assertSame('.c{}', file_get_contents($this->root . '/pub/static/' . $compat));
        self::assertNull($aggregate->getValidPath('Hyva/admin', 'other'));

        $changed = $this->aggregate(State::MODE_DEVELOPER, '', hash('sha256', 'edited'));
        self::assertNull($changed->getValidPath(), 'Inputs changed since the build');
        self::assertNotNull($changed->getLastPath(), 'The last build stays available');
        self::assertNull($changed->getLastPath('Vendor/child'), 'Per theme');
    }

    public function testProductionUsesTheReleasePointerAndChecksTheSize(): void
    {
        $aggregate = $this->aggregate(State::MODE_PRODUCTION, '1700000000', null);
        $path = $aggregate->publish($this->fingerprint, '.n{}', '.c{}');
        self::assertNotNull($aggregate->getValidPath());

        self::assertNull($this->aggregate(State::MODE_PRODUCTION, '1800000000', null)->getValidPath(), 'Another release');

        file_put_contents($path, '.tampered{}');
        self::assertNull($aggregate->getValidPath());
    }

    public function testProductionNeedsADeployedVersion(): void
    {
        $this->expectException(FileSystemException::class);
        $this->aggregate(State::MODE_PRODUCTION, '', null)->publish($this->fingerprint, '.n{}', '.c{}');
    }

    public function testPublishingRemovesTheFormerCacheDirectory(): void
    {
        mkdir($this->root . '/pub/static/_cache/hyva-admin/old', 0777, true);
        file_put_contents($this->root . '/pub/static/_cache/hyva-admin/old/native.css', '.old{}');

        $this->aggregate(State::MODE_DEVELOPER, '', $this->fingerprint)->publish($this->fingerprint, '.n{}', '.c{}');

        self::assertDirectoryDoesNotExist($this->root . '/pub/static/_cache/hyva-admin');
    }

    public function testLastPointerNameIsKeyedAndNamesNoTheme(): void
    {
        $this->aggregate(State::MODE_DEVELOPER, '', $this->fingerprint)->publish($this->fingerprint, '.n{}', '.c{}', 'Vendor/child');

        $pointers = glob($this->root . '/pub/static/_cache/admin/latest/*.json');
        self::assertSame(
            [$this->root . '/pub/static/_cache/admin/latest/' . hash_hmac('sha256', 'hyva-admin-styles-last:Vendor/child', 'secret') . '.json'],
            $pointers
        );
        self::assertDirectoryDoesNotExist($this->root . '/pub/static/_cache/admin/last');
        foreach (glob($this->root . '/pub/static/_cache/admin/*/*.json') as $manifest) {
            self::assertStringNotContainsString('Vendor', (string) file_get_contents($manifest), basename($manifest));
            self::assertStringNotContainsString(hash('sha256', 'Vendor/child'), $manifest);
        }

        $changed = $this->aggregate(State::MODE_DEVELOPER, '', hash('sha256', 'edited'));
        self::assertNotNull($changed->getLastPath('Vendor/child'));
        self::assertNull($this->aggregate(State::MODE_DEVELOPER, '', hash('sha256', 'edited'), 'other')->getLastPath('Vendor/child'), 'Another key');
    }

    public function testPublishingRemovesLastPointersWithThePredictableName(): void
    {
        $legacy = $this->root . '/pub/static/_cache/admin/last/' . hash('sha256', 'Hyva/admin') . '.json';
        mkdir(dirname($legacy), 0777, true);
        file_put_contents($legacy, json_encode(['source' => hash('sha256', 'old'), 'theme' => 'Hyva/admin']));
        $aggregate = $this->aggregate(State::MODE_DEVELOPER, '', $this->fingerprint);
        self::assertNull($aggregate->getLastPath(), 'The former pointer is ignored');

        $aggregate->publish($this->fingerprint, '.n{}', '.c{}');

        self::assertFileDoesNotExist($legacy);
        self::assertNotNull($aggregate->getLastPath());
    }

    public function testWithoutACryptKeyNoLastPointerIsWritten(): void
    {
        $aggregate = $this->aggregate(State::MODE_DEVELOPER, '', $this->fingerprint, null);
        $aggregate->publish($this->fingerprint, '.n{}', '.c{}');

        self::assertNotNull($aggregate->getValidPath());
        self::assertNull($aggregate->getLastPath());
        self::assertSame([], glob($this->root . '/pub/static/_cache/admin/l*/*.json'));
    }

    public function testPublishabilityIsCheckedBeforeCompiling(): void
    {
        $this->aggregate(State::MODE_DEVELOPER, '', $this->fingerprint)->assertPublishable();

        chmod($this->root . '/pub/static', 0555);
        try {
            if (is_writable($this->root . '/pub/static')) {
                self::markTestSkipped('The test user can write to read-only directories.');
            }
            $this->expectException(FileSystemException::class);
            $this->aggregate(State::MODE_DEVELOPER, '', $this->fingerprint)->assertPublishable();
        } finally {
            chmod($this->root . '/pub/static', 0777);
        }
    }

    public function testPublishabilityNeedsADeployedVersionInProduction(): void
    {
        $this->expectException(FileSystemException::class);
        $this->aggregate(State::MODE_PRODUCTION, '', null)->assertPublishable();
    }

    private function aggregate(string $mode, string $version, ?string $fingerprint, ?string $key = 'secret'): Aggregate
    {
        $registry = $this->createStub(Registry::class);
        $registry->method('fingerprint')->willReturn($fingerprint);
        $registry->method('releaseKey')->willReturnCallback(static fn (string $theme, string $v): string => hash('sha256', $theme . $v));
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn($mode);
        $storage = $this->createStub(StorageInterface::class);
        $storage->method('load')->willReturn($version);

        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(static fn (string $data): string => $key === null
            ? throw new RuntimeException('No key available')
            : hash_hmac('sha256', $data, $key));

        return new Aggregate(BuildStateTest::filesystem($this->root), $registry, new File(), $state, $storage, $encryptor);
    }
}
