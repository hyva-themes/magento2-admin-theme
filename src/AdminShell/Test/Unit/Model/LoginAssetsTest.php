<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model;

use Hyva\AdminShell\Model\LoginAssets;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadFactory;
use Magento\Framework\Filesystem\Directory\WriteFactory;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\View\Asset\File as Asset;
use Magento\Framework\View\Asset\Repository;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class LoginAssetsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = (string) realpath(sys_get_temp_dir()) . '/hyva-login-assets-' . bin2hex(random_bytes(6));
        $this->write('module/view/adminhtml/login/styles.css', "/**\n * Licence\n */\n\n/*\n * Notes\n */\n\n.page { color: red; }\n");
        $this->write('module/view/adminhtml/login/scripts.js', "/**\n * Licence\n */\n\n/* Notes */\n// Keep\n(() => {})();\n");
        $this->write('module/view/adminhtml/web/fonts/inter-hum-latin.woff2', 'font');
        $this->write('module/view/adminhtml/web/fonts/inter-hum-latin-ext.woff2', 'font-ext');
        mkdir($this->root . '/pub/static', 0777, true);
    }

    protected function tearDown(): void
    {
        (new \Magento\Framework\Filesystem\Io\File())->rmdir($this->root, true);
    }

    public function testPublishesPlainFilesToTheStaticRoot(): void
    {
        $url = $this->assets(State::MODE_DEVELOPER)->getUrl(LoginAssets::STYLESHEET);

        self::assertSame('https://example.test/static/version1/styles.css', $url);
        self::assertSame(".page { color: red; }\n", $this->published('styles.css'), 'Without the comments at the top');
        self::assertSame("// Keep\n(() => {})();\n", $this->published('scripts.js'));
        self::assertSame('font', $this->published('inter-latin.woff2'));
        self::assertSame('font-ext', $this->published('inter-latin-ext.woff2'));
    }

    public function testDevelopmentRepublishesChangedFiles(): void
    {
        $this->assets(State::MODE_DEVELOPER)->publish();
        $this->write('module/view/adminhtml/login/styles.css', '.page { color: blue; }');

        $this->assets(State::MODE_DEVELOPER)->getUrl(LoginAssets::SCRIPT);

        self::assertSame('.page { color: blue; }', $this->published('styles.css'));
    }

    public function testProductionOnlyPublishesMissingFiles(): void
    {
        $this->write('pub/static/styles.css', '.deployed{}');

        $this->assets(State::MODE_PRODUCTION)->getUrl(LoginAssets::STYLESHEET);

        self::assertSame('.deployed{}', $this->published('styles.css'), 'Deployment owns existing files');
        self::assertSame('font', $this->published('inter-latin.woff2'), 'A missing file is published');
    }

    public function testRejectsUnknownFiles(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->assets(State::MODE_DEVELOPER)->getUrl('../env.php');
    }

    private function assets(string $mode): LoginAssets
    {
        $modules = $this->createStub(Reader::class);
        $modules->method('getModuleDir')->willReturn($this->root . '/module/view');
        $pool = new DriverPool();
        $filesystem = new Filesystem(
            new DirectoryList($this->root, [DirectoryList::STATIC_VIEW => [DirectoryList::PATH => $this->root . '/pub/static']]),
            new ReadFactory($pool),
            new WriteFactory($pool)
        );
        $repository = $this->createStub(Repository::class);
        $repository->method('createArbitrary')->willReturnCallback(function (string $file): Asset {
            $asset = $this->createStub(Asset::class);
            $asset->method('getUrl')->willReturn('https://example.test/static/version1/' . $file);
            return $asset;
        });
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn($mode);

        return new LoginAssets($modules, $filesystem, new File(), $repository, $state, $this->createStub(LoggerInterface::class), new \Magento\Framework\Filesystem\Io\File());
    }

    private function published(string $name): string
    {
        return (string) file_get_contents($this->root . '/pub/static/' . $name);
    }

    private function write(string $path, string $contents): void
    {
        $path = $this->root . '/' . $path;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $contents);
    }
}
