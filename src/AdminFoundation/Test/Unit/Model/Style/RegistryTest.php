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
        $this->write('Hyva_AdminShell/view/adminhtml/tailwind/host.css', '@import "tailwindcss";');
        $this->write('Hyva_AdminShell/view/adminhtml/tailwind/theme.css', '@theme {}');
        $this->write('Hyva_AdminShell/view/adminhtml/layout/default.xml', '<page/>');
        $this->write('Hyva_AdminShell/view/adminhtml/web/js/alpine-csp.min.js', '');
        $this->write('Vendor_Css/view/adminhtml/tailwind/module.css', '@layer components { .vendor-css { color: red; } }');
        $this->write('Vendor_Css/view/adminhtml/tailwind/part.css', '');
        $this->write('Vendor_Css/view/adminhtml/templates/a.phtml', '<p class="mt-2"></p>');
        $this->write('Vendor_Handle/view/adminhtml/layout/hyva_vendor_index.xml', '<page/>');
        $this->write('Vendor_Handle/Block/Thing.php', '<?php');
        $this->write('Vendor_Handle/Test/Unit/ThingTest.php', '<?php');
        $this->write('Vendor_Legacy/view/adminhtml/tailwind/hyva-admin.json', json_encode([
            'schema' => 1, 'source' => 'view/adminhtml/tailwind/legacy.css', 'asset' => 'css/legacy.css',
            'scan' => ['custom', 'view/adminhtml/templates/nested'], 'inputs' => [],
        ]));
        $this->write('Vendor_Legacy/view/adminhtml/tailwind/legacy.css', '');
        $this->write('Vendor_Legacy/view/adminhtml/templates/nested/b.phtml', '');
        $this->write('Vendor_Legacy/custom/c.html', '');
        $this->write('Vendor_Plain/view/adminhtml/templates/d.phtml', '<div class="grid hidden"></div>');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testDiscoversModulesByConvention(): void
    {
        $entries = $this->registry()->getEntries();

        self::assertSame(['Hyva_AdminShell', 'Vendor_Css', 'Vendor_Handle', 'Vendor_Legacy'], array_keys($entries));
        self::assertSame(Registry::HOST_SOURCE, $entries['Hyva_AdminShell']->source);
        self::assertSame(['view/adminhtml/layout'], $entries['Hyva_AdminShell']->scan, 'The host scans its own list');
        self::assertSame(Registry::MODULE_SOURCE, $entries['Vendor_Css']->source);
        self::assertSame(['view/adminhtml/templates'], $entries['Vendor_Css']->scan);
        self::assertSame(
            ['view/adminhtml/tailwind/module.css', 'view/adminhtml/tailwind/part.css'],
            $entries['Vendor_Css']->inputs
        );
        self::assertNull($entries['Vendor_Handle']->source);
        self::assertSame(['view/adminhtml/layout', 'Block'], $entries['Vendor_Handle']->scan);
        self::assertSame('view/adminhtml/tailwind/legacy.css', $entries['Vendor_Legacy']->source);
        self::assertSame(['view/adminhtml/templates', 'custom'], $entries['Vendor_Legacy']->scan);
    }

    public function testFingerprintFollowsInputChanges(): void
    {
        $registry = $this->registry();
        $first = $registry->fingerprint();
        self::assertNotNull($first);
        self::assertSame($first, $registry->fingerprint(ThemeSources::BASE, true), 'Stable without changes');

        $this->write('Vendor_Css/view/adminhtml/templates/new.phtml', '<p class="mb-2"></p>');
        $second = $registry->fingerprint(ThemeSources::BASE, true);
        self::assertNotSame($first, $second, 'A new template');

        touch($this->root . '/Vendor_Css/view/adminhtml/tailwind/part.css', time() + 10);
        self::assertNotSame($second, $registry->fingerprint(ThemeSources::BASE, true), 'An edited input');
    }

    public function testNoFingerprintWithoutTheHost(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root . '/Hyva_AdminShell'));
        self::assertNull($this->registry(['Vendor_Css'])->fingerprint());
    }

    /** @param string[]|null $modules */
    private function registry(?array $modules = null): Registry
    {
        $modules ??= ['Vendor_Css', 'Hyva_AdminShell', 'Vendor_Handle', 'Vendor_Legacy', 'Vendor_Plain', 'Vendor_Missing'];
        $list = $this->createStub(ModuleListInterface::class);
        $list->method('getNames')->willReturn($modules);
        $registrar = $this->createStub(ComponentRegistrar::class);
        $registrar->method('getPath')->willReturnCallback(
            fn (string $type, string $name): ?string => is_dir($this->root . '/' . $name) ? $this->root . '/' . $name : null
        );
        $themes = $this->createStub(ThemeSources::class);
        $themes->method('getEntries')->willReturn([]);

        return new Registry($list, $registrar, new File(), $this->createStub(LoggerInterface::class), $themes);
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
