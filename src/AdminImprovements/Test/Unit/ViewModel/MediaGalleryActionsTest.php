<?php
declare(strict_types=1);

namespace Hyva\AdminImprovements\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\Model\MediaGallery\EnhancedFolderDeletion;
use Hyva\AdminImprovements\ViewModel\MediaGalleryActions;
use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\File\Size;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MediaGalleryActionsTest extends TestCase
{
    public static function editions(): array
    {
        return [
            'Magento Open Source and Adobe Commerce' => [
                ['jpg', 'jpeg', 'png', 'gif'], ['jpg', 'jpeg', 'png', 'gif'], 'JPG, PNG, GIF',
            ],
            'Mage-OS' => [
                ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'],
                ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'],
                'JPG, PNG, GIF, WebP, AVIF',
            ],
            'configured in upper case' => [['JPG', 'Png', 'png'], ['jpg', 'png'], 'JPG, PNG'],
        ];
    }

    #[DataProvider('editions')]
    public function testOffersTheExtensionsMagentoAcceptsForImages(array $allowed, array $extensions, string $label): void
    {
        $storage = $this->createMock(Storage::class);
        $storage->method('getAllowedExtensions')->with('image')->willReturn($allowed);
        $actions = new MediaGalleryActions(
            $this->createStub(AuthorizationInterface::class),
            $this->createStub(UrlInterface::class),
            $this->createStub(Size::class),
            $this->createStub(EnhancedFolderDeletion::class),
            $storage
        );

        self::assertSame($extensions, $actions->getUploadExtensions());
        self::assertSame($label, $actions->getUploadTypesLabel());
    }
}
