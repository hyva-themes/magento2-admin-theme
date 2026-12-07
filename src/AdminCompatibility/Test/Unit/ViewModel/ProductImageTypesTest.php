<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\ViewModel\ProductImageTypes;
use Magento\Framework\Image\Adapter\AbstractAdapter;
use Magento\Framework\Image\Adapter\Gd2;
use Magento\Framework\Image\AdapterFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductImageTypesTest extends TestCase
{
    public static function adapters(): array
    {
        return [
            'Magento Open Source and Adobe Commerce' => [['gif', 'jpeg', 'jpg', 'png'], '.gif,.jpg,.jpeg,.png'],
            'Mage-OS' => [['gif', 'jpeg', 'jpg', 'png', 'webp', 'avif'], '.gif,.jpg,.jpeg,.png,.webp,.avif'],
            'WebP only' => [['gif', 'jpeg', 'jpg', 'png', 'WEBP'], '.gif,.jpg,.jpeg,.png,.webp'],
            'unknown formats are not offered' => [['gif', 'jpeg', 'jpg', 'png', 'svg'], '.gif,.jpg,.jpeg,.png'],
        ];
    }

    #[DataProvider('adapters')]
    public function testOffersTheFormatsTheImageAdapterSupports(array $formats, string $accept): void
    {
        $adapter = $this->createStub(AbstractAdapter::class);
        $adapter->method('getSupportedFormats')->willReturn($formats);
        $images = $this->createStub(AdapterFactory::class);
        $images->method('create')->willReturn($adapter);

        self::assertSame($accept, (new ProductImageTypes($images))->getAccept());
    }

    public function testKeepsTheCommonFormatsWhenNoAdapterCanBeCreated(): void
    {
        $images = $this->createStub(AdapterFactory::class);
        $images->method('create')->willThrowException(new \InvalidArgumentException('Image adapter is not set.'));

        self::assertSame(['gif', 'jpg', 'jpeg', 'png'], (new ProductImageTypes($images))->getExtensions());
    }

    public function testMatchesTheInstalledFramework(): void
    {
        // The installed edition's own GD adapter: Mage-OS lists WebP and AVIF, Magento 2.4 does not.
        $adapter = (new \ReflectionClass(Gd2::class))->newInstanceWithoutConstructor();
        $images = $this->createStub(AdapterFactory::class);
        $images->method('create')->willReturn($adapter);

        $extensions = (new ProductImageTypes($images))->getExtensions();

        self::assertSame(
            array_values(array_intersect(['gif', 'jpg', 'jpeg', 'png', 'webp', 'avif'], $adapter->getSupportedFormats())),
            array_values(array_intersect(['gif', 'jpg', 'jpeg', 'png', 'webp', 'avif'], $extensions))
        );
    }
}
