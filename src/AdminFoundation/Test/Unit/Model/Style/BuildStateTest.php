<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\Style;

use Hyva\AdminFoundation\Model\Style\BuildState;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadFactory;
use Magento\Framework\Filesystem\Directory\WriteFactory;
use Magento\Framework\Filesystem\DriverPool;
use PHPUnit\Framework\TestCase;

class BuildStateTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hyva-build-state-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/var', 0777, true);
    }

    protected function tearDown(): void
    {
        (new \Magento\Framework\Filesystem\Io\File())->rmdir($this->root, true);
    }

    public function testRetriesAfterAChangeOrTheDelayOnly(): void
    {
        $state = new BuildState(self::filesystem($this->root));
        self::assertNull($state->getFailure('Hyva/admin'));
        self::assertTrue($state->canRetry('Hyva/admin', 'a'));

        $state->recordFailure('Hyva/admin', 'a', 'Broken @apply');
        self::assertSame('Broken @apply', $state->getFailure('Hyva/admin')['message']);
        self::assertFalse($state->canRetry('Hyva/admin', 'a'), 'Same inputs within the delay');
        self::assertTrue($state->canRetry('Hyva/admin', 'b'), 'Inputs changed');
        self::assertTrue($state->canRetry('Vendor/child', 'a'), 'Another theme');

        $path = glob($this->root . '/var/hyva-admin/styles/*.json')[0];
        $failure = json_decode((string) file_get_contents($path), true);
        $failure['time'] -= BuildState::RETRY_SECONDS;
        file_put_contents($path, json_encode($failure));
        self::assertTrue($state->canRetry('Hyva/admin', 'a'), 'Delay passed');

        $state->clear('Hyva/admin');
        self::assertNull($state->getFailure('Hyva/admin'));
    }

    public static function filesystem(string $root): Filesystem
    {
        $pool = new DriverPool();
        return new Filesystem(
            new DirectoryList($root, [DirectoryList::STATIC_VIEW => [DirectoryList::PATH => $root . '/pub/static']]),
            new ReadFactory($pool),
            new WriteFactory($pool)
        );
    }
}
