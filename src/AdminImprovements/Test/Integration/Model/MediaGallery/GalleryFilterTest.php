<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Test\Integration\Model\MediaGallery;

use Hyva\AdminImprovements\Api\MediaGalleryCollectionInterface;
use Hyva\AdminImprovements\Model\MediaGallery\Gallery;
use Magento\Framework\App\Area;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\MediaContentApi\Model\Config;
use Magento\MediaGalleryUi\Model\Directories\GetDirectoryTree;
use Magento\TestFramework\Fixture\AppArea;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AppArea(Area::AREA_ADMINHTML)]
class GalleryFilterTest extends TestCase
{
    public static function filters(): array
    {
        return [
            'folder only' => [['filters' => ['path' => 'wysiwyg']]],
            'saved collection only' => [['library' => 'saved']],
            'folder and saved collection' => [['filters' => ['path' => 'wysiwyg'], 'library' => 'saved']],
        ];
    }

    #[DataProvider('filters')]
    public function testFiltersApplyToTheListing(array $params): void
    {
        $objects = ObjectManager::getInstance();
        $folders = $this->createStub(GetDirectoryTree::class);
        $folders->method('execute')->willReturn([['text' => 'wysiwyg', 'path' => 'wysiwyg', 'children' => false]]);
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $libraries = [];
        if (isset($params['library'])) {
            $saved = $this->createMock(MediaGalleryCollectionInterface::class);
            $saved->expects(self::once())->method('getAssetIds')->with('saved')->willReturn([]);
            $libraries['saved'] = $saved;
        }

        $gallery = $objects->create(Gallery::class, [
            'directories' => $folders, 'config' => $config, 'authorization' => $authorization, 'libraries' => $libraries,
        ]);
        $request = $objects->create(Http::class);
        $request->setMethod('GET')->setParams($params);
        self::assertTrue($gallery->prepare($request));
        $result = $gallery->getGallery();
        self::assertSame($params['filters']['path'] ?? '', $result['folder']);
        if ($libraries) {
            self::assertSame(0, $result['total']);
            self::assertSame([], $result['items']);
        } else {
            foreach ($result['items'] as $item) {
                self::assertStringStartsWith('wysiwyg/', $item['path']);
            }
        }
    }
}
