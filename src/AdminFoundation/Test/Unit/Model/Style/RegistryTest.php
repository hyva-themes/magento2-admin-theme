<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\Style;

use Hyva\AdminFoundation\Model\Style\Registry;
use Hyva\AdminFoundation\Model\Style\ThemeSources;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\ModuleListInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class RegistryTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = (string) realpath(sys_get_temp_dir()) . '/hyva-registry-' . bin2hex(random_bytes(6));
        $this->manifest('Hyva_AdminShell', [
            'source' => 'view/adminhtml/tailwind/host.css',
            'scan' => ['view/adminhtml/layout' => ['xml'], 'view/adminhtml/web/js/shell.js' => []],
        ]);
        $this->write('Hyva_AdminShell/view/adminhtml/tailwind/host.css', '@import "tailwindcss";');
        $this->write('Hyva_AdminShell/view/adminhtml/tailwind/theme.css', '@theme {}');
        $this->write('Hyva_AdminShell/view/adminhtml/layout/default.xml', '<page/>');
        $this->write('Hyva_AdminShell/view/adminhtml/web/js/shell.js', '');
        $this->manifest('Vendor_Css', [
            'source' => 'view/adminhtml/tailwind/module.css',
            'scan' => [
                'view/adminhtml/templates' => ['phtml'],
                'Vendor_Other::view/adminhtml/templates/widget' => ['phtml', 'xml'],
                'Vendor_Disabled::view/adminhtml/templates' => ['phtml'],
                'view/adminhtml/missing' => ['phtml'],
            ],
        ]);
        $this->write('Vendor_Css/view/adminhtml/tailwind/module.css', '@layer components { .vendor-css { color: red; } }');
        $this->write('Vendor_Css/view/adminhtml/tailwind/part.css', '');
        $this->write('Vendor_Css/view/adminhtml/templates/a.phtml', '<p class="mt-2"></p>');
        $this->write('Vendor_Other/view/adminhtml/templates/widget/w.phtml', '<p class="mt-3"></p>');
        $this->write('Vendor_Disabled/view/adminhtml/templates/x.phtml', '');
        $this->write('Vendor_Handle/view/adminhtml/layout/hyva_vendor_index.xml', '<page/>');
        $this->manifest('Vendor_Legacy', [
            'schema' => 1, 'source' => 'view/adminhtml/tailwind/legacy.css', 'asset' => 'css/legacy.css',
            'scan' => ['custom', 'view/adminhtml/templates'], 'inputs' => [],
        ]);
        $this->write('Vendor_Legacy/view/adminhtml/tailwind/legacy.css', '');
        $this->write('Vendor_Legacy/view/adminhtml/templates/b.phtml', '');
        $this->write('Vendor_Legacy/custom/c.html', '');
        $this->manifest('Vendor_Escape', ['scan' => ['../Vendor_Css' => []]]);
    }

    protected function tearDown(): void
    {
        (new \Magento\Framework\Filesystem\Io\File())->rmdir($this->root, true);
    }

    public function testReadsModuleManifests(): void
    {
        $entries = $this->registry()->getEntries();

        self::assertSame(['Hyva_AdminShell', 'Vendor_Css', 'Vendor_Legacy'], array_keys($entries), 'Only modules with a manifest, host first');
        self::assertSame('view/adminhtml/tailwind/host.css', $entries['Hyva_AdminShell']->source);
        self::assertSame([
            $this->root . '/Hyva_AdminShell/view/adminhtml/layout' => ['xml'],
            $this->root . '/Hyva_AdminShell/view/adminhtml/web/js/shell.js' => [],
        ], $entries['Hyva_AdminShell']->scan);
        self::assertSame('view/adminhtml/tailwind/module.css', $entries['Vendor_Css']->source);
        self::assertSame([
            $this->root . '/Vendor_Css/view/adminhtml/templates' => ['phtml'],
            $this->root . '/Vendor_Other/view/adminhtml/templates/widget' => ['phtml', 'xml'],
        ], $entries['Vendor_Css']->scan, 'Another enabled module can be scanned; disabled or missing paths are skipped');
        self::assertSame(
            ['view/adminhtml/tailwind/module.css', 'view/adminhtml/tailwind/part.css'],
            $entries['Vendor_Css']->inputs
        );
        self::assertSame('view/adminhtml/tailwind/legacy.css', $entries['Vendor_Legacy']->source);
        self::assertSame([
            $this->root . '/Vendor_Legacy/custom' => [],
            $this->root . '/Vendor_Legacy/view/adminhtml/templates' => [],
        ], $entries['Vendor_Legacy']->scan, 'A legacy scan list reads every file');
    }

    public function testFingerprintFollowsScannedFiles(): void
    {
        $registry = $this->registry();
        $first = $registry->fingerprint();
        self::assertNotNull($first);
        self::assertSame($first, $registry->fingerprint(ThemeSources::BASE, true), 'Stable without changes');

        $this->write('Vendor_Css/view/adminhtml/templates/notes.txt', 'mt-9');
        self::assertSame($first, $registry->fingerprint(ThemeSources::BASE, true), 'Other file types are not inputs');

        $this->write('Vendor_Css/view/adminhtml/templates/new.phtml', '<p class="mb-2"></p>');
        $second = $registry->fingerprint(ThemeSources::BASE, true);
        self::assertNotSame($first, $second, 'A new template');

        $this->write('Vendor_Other/view/adminhtml/templates/widget/new.phtml', '<p class="mb-3"></p>');
        $third = $registry->fingerprint(ThemeSources::BASE, true);
        self::assertNotSame($second, $third, 'A new template in a scanned path of another module');

        touch($this->root . '/Vendor_Css/view/adminhtml/tailwind/part.css', time() + 10);
        self::assertNotSame($third, $registry->fingerprint(ThemeSources::BASE, true), 'An edited input');
    }

    public function testFingerprintSkipsExcludedFiles(): void
    {
        $this->manifest('Hyva_AdminShell', [
            'source' => 'view/adminhtml/tailwind/host.css',
            'scan' => ['view/adminhtml/web/js' => ['js'], 'view/adminhtml/web/js/alpine.min.js' => []],
            'exclude' => ['view/adminhtml/web/js/alpine.min.js', 'view/adminhtml/web/js/vendor'],
        ]);
        $this->manifest('Vendor_Css', ['scan' => ['Hyva_AdminShell::view/adminhtml/web/js/lib' => ['js']], 'exclude' => ['Hyva_AdminShell::view/adminhtml/web/js/*/{x,y}.js']]);
        $this->write('Hyva_AdminShell/view/adminhtml/web/js/alpine.min.js', 'a');
        $this->write('Hyva_AdminShell/view/adminhtml/web/js/vendor/lib.js', 'b');
        $this->write('Hyva_AdminShell/view/adminhtml/web/js/lib/y.js', 'c');
        $registry = $this->registry();
        $first = $registry->fingerprint();
        self::assertNotNull($first);

        foreach (['alpine.min.js', 'vendor/lib.js', 'lib/y.js', 'shell.js'] as $i => $file) {
            $this->write('Hyva_AdminShell/view/adminhtml/web/js/' . $file, 'edited');
            touch($this->root . '/Hyva_AdminShell/view/adminhtml/web/js/' . $file, time() + 10 + $i);
            $fingerprint = $registry->fingerprint(ThemeSources::BASE, true);
            if ($file !== 'shell.js') {
                self::assertSame($first, $fingerprint, 'An excluded file is not an input: ' . $file);
            }
        }
        self::assertNotSame($first, $fingerprint, 'A scanned file is');
    }

    public function testFingerprintFollowsASourceOutsideTheTailwindFolder(): void
    {
        $this->manifest('Vendor_Css', ['source' => 'view/adminhtml/css/module.css']);
        $this->write('Vendor_Css/view/adminhtml/css/module.css', '');
        $registry = $this->registry();
        $first = $registry->fingerprint();

        $this->write('Vendor_Css/view/adminhtml/css/module.css', '.a {}');
        self::assertNotSame($first, $registry->fingerprint(ThemeSources::BASE, true));
    }

    public function testNoFingerprintWithoutTheHost(): void
    {
        (new \Magento\Framework\Filesystem\Io\File())->rmdir($this->root . '/Hyva_AdminShell', true);
        self::assertNull($this->registry(['Vendor_Css'])->fingerprint());
    }

    /** @param string[]|null $modules */
    private function registry(?array $modules = null): Registry
    {
        $modules ??= ['Vendor_Css', 'Hyva_AdminShell', 'Vendor_Handle', 'Vendor_Legacy', 'Vendor_Escape', 'Vendor_Other', 'Vendor_Missing'];
        $list = $this->createStub(ModuleListInterface::class);
        $list->method('getNames')->willReturn($modules);
        $list->method('has')->willReturnCallback(static fn (string $name): bool => in_array($name, $modules, true));
        $registrar = $this->createStub(ComponentRegistrar::class);
        $registrar->method('getPath')->willReturnCallback(
            fn (string $type, string $name): ?string => is_dir($this->root . '/' . $name) ? $this->root . '/' . $name : null
        );
        $themes = $this->createStub(ThemeSources::class);
        $themes->method('getEntries')->willReturn([]);

        return new Registry($list, $registrar, new File(), $this->createStub(LoggerInterface::class), $themes);
    }

    private function manifest(string $module, array $manifest): void
    {
        $this->write($module . '/' . Registry::MANIFEST, json_encode($manifest, JSON_UNESCAPED_SLASHES));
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
