<?php
declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\ViewModel;

use Hyva\AdminFoundation\ViewModel\Icons;
use InvalidArgumentException;
use Magento\Framework\View\Asset\File;
use Magento\Framework\View\Asset\File\FallbackContext;
use Magento\Framework\View\Asset\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IconsTest extends TestCase
{
    public function testAModuleQualifiedIconComesFromThatModulesSvgFolder(): void
    {
        $requested = [];
        $icons = new Icons($this->assets($requested));

        $icons->renderHtml('shell/clock');
        $icons->renderHtml('Vendor_Module::orders/total');

        self::assertSame(['Hyva_AdminFoundation::svg/shell/clock.svg', 'Vendor_Module::svg/orders/total.svg'], $requested);
    }

    #[DataProvider('invalidNames')]
    public function testNamesOutsideAnSvgFolderAreRejected(string $name): void
    {
        $requested = [];
        self::assertFalse(Icons::isValidName($name));
        $this->expectException(InvalidArgumentException::class);
        (new Icons($this->assets($requested)))->renderHtml($name);
    }

    public static function invalidNames(): array
    {
        return [['../etc/passwd'], ['Vendor_Module::../x'], ['vendor_module::x'], ['Vendor_Module::'], ['Shell/Clock'], ['']];
    }

    private function assets(array &$requested): Repository
    {
        $context = $this->createStub(FallbackContext::class);
        $context->method('getPath')->willReturn('adminhtml/Hyva/admin/en_US');
        $assets = $this->createStub(Repository::class);
        $assets->method('getStaticViewFileContext')->willReturn($context);
        $assets->method('createAsset')->willReturnCallback(function (string $id) use (&$requested): File {
            $requested[] = $id;
            $file = $this->createStub(File::class);
            $file->method('getContent')->willReturn('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M0 0h1"/></svg>');

            return $file;
        });

        return $assets;
    }
}
