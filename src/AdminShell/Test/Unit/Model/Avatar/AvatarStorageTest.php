<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\Avatar;

use Hyva\AdminShell\Api\UserSettingsInterface;
use Hyva\AdminShell\Model\Avatar\AvatarStorage;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Image\Adapter\AbstractAdapter;
use Magento\Framework\Image\AdapterFactory;
use Magento\MediaStorage\Model\File\UploaderFactory;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AvatarStorageTest extends TestCase
{
    public static function adapters(): array
    {
        return [
            'Magento Open Source and Adobe Commerce GD' => [['gif', 'jpeg', 'jpg', 'png'], false],
            'Mage-OS' => [['gif', 'jpeg', 'jpg', 'png', 'webp', 'avif'], true],
        ];
    }

    #[DataProvider('adapters')]
    public function testAcceptsWebpOnlyWhereTheImageAdapterReadsIt(array $formats, bool $webp): void
    {
        $adapter = $this->createStub(AbstractAdapter::class);
        $adapter->method('getSupportedFormats')->willReturn($formats);
        $images = $this->createMock(AdapterFactory::class);
        $images->expects(self::once())->method('create')->willReturn($adapter);
        $storage = $this->storage($images);

        self::assertSame($webp, $storage->acceptsWebp());
        self::assertSame($webp, $storage->acceptsWebp());
    }

    public function testRefusesWebpWhenNoAdapterCanBeCreated(): void
    {
        $images = $this->createStub(AdapterFactory::class);
        $images->method('create')->willThrowException(new \InvalidArgumentException('Image adapter is not set.'));

        self::assertFalse($this->storage($images)->acceptsWebp());
    }

    private function storage(AdapterFactory $images): AvatarStorage
    {
        return new AvatarStorage(
            $this->createStub(UserSettingsInterface::class),
            $this->createStub(UploaderFactory::class),
            $images,
            $this->createStub(Filesystem::class),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(LoggerInterface::class),
            $this->createStub(File::class)
        );
    }
}
