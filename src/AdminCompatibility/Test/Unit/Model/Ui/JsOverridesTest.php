<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Ui;

use Hyva\AdminCompatibility\Model\Form\Compatibility;
use Hyva\AdminCompatibility\Model\Ui\JsOverrides;
use Hyva\AdminCompatibility\Model\Ui\RequireJsSource;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\RequireJs\Config\File\Collector\Aggregated;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\File as ViewFile;
use Magento\Framework\View\FileSystem;
use PHPUnit\Framework\TestCase;

/**
 * Page Builder's mixins (its view/adminhtml/requirejs-config.js since Magento 2.4.8) do not keep a form on Magento once
 * the module's admin DI declares them compatible; an undeclared one still does.
 */
class JsOverridesTest extends TestCase
{
    private const PAGE_BUILDER_CONFIG = <<<'JS'
        var config = {
            config: {
                mixins: {
                    'Magento_Ui/js/form/element/abstract': {
                        'Magento_PageBuilder/js/form/element/conditional-disable-mixin': true,
                        'Magento_PageBuilder/js/form/element/dependent-value-mixin': true
                    },
                    'Magento_Ui/js/lib/validation/validator': {
                        'Magento_PageBuilder/js/form/element/validator-rules-mixin': true
                    },
                    'Magento_Ui/js/form/form': {
                        'Magento_PageBuilder/js/form/form-mixin': true
                    },
                    'Magento_Ui/js/form/element/file-uploader': {
                        'Magento_PageBuilder/js/form/element/file-uploader': true
                    }
                }
            }
        };
        JS;

    private const FORM_WITH_IMAGE = [
        'Magento_Ui/js/form/form', 'Magento_Ui/js/form/element/abstract', JsOverrides::VALIDATOR,
        'Magento_Ui/js/form/element/image-uploader',
    ];

    public function testDeclaredPageBuilderMixinsLeaveAnUploaderFormToTheFieldTranslator(): void
    {
        $javascript = $this->overrides(new Compatibility([], $this->declaredMixins()));

        self::assertSame([], $javascript->moduleConflicts(self::FORM_WITH_IMAGE, $this->theme()));
    }

    public function testUndeclaredUploaderMixinIsFoundThroughTheImageUploader(): void
    {
        $declared = $this->declaredMixins();
        unset($declared['Magento_PageBuilder/js/form/element/file-uploader']);
        $javascript = $this->overrides(new Compatibility([], $declared));

        self::assertSame([[
            'code' => 'form-javascript-mixin',
            'target' => 'Magento_Ui/js/form/element/file-uploader',
            'source' => 'Magento_PageBuilder/js/form/element/file-uploader',
        ]], $javascript->moduleConflicts(self::FORM_WITH_IMAGE, $this->theme()));
    }

    /**
     * The compatibleMixins argument as etc/adminhtml/di.xml declares it.
     *
     * @return array<string, bool>
     */
    private function declaredMixins(): array
    {
        $xml = simplexml_load_file(dirname(__DIR__, 4) . '/etc/adminhtml/di.xml');
        $mixins = [];
        foreach ($xml->xpath('//type[@name="Hyva\AdminCompatibility\Model\Form\Compatibility"]'
            . '/arguments/argument[@name="compatibleMixins"]/item') as $item) {
            $mixins[(string) $item['name']] = (string) $item === 'true';
        }
        self::assertNotEmpty($mixins);
        return $mixins;
    }

    private function overrides(Compatibility $compatibility): JsOverrides
    {
        $file = $this->createStub(ViewFile::class);
        $file->method('getFilename')->willReturn('Magento_PageBuilder/requirejs-config.js');
        $file->method('getModule')->willReturn('Magento_PageBuilder');
        $files = $this->createStub(Aggregated::class);
        $files->method('getFiles')->willReturn([$file]);
        $driver = $this->createStub(File::class);
        $driver->method('fileGetContents')->willReturn(self::PAGE_BUILDER_CONFIG);
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturn(false);
        $serializer = $this->createStub(SerializerInterface::class);
        $serializer->method('serialize')->willReturn('');
        $viewFiles = $this->createStub(FileSystem::class);
        $viewFiles->method('getStaticFileName')->willReturn(false);

        return new JsOverrides(
            $files,
            new RequireJsSource(),
            $compatibility,
            $cache,
            $serializer,
            $this->createStub(DesignInterface::class),
            $viewFiles,
            $driver
        );
    }

    private function theme(): ThemeInterface
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getFullPath')->willReturn('adminhtml/Magento/backend');
        return $theme;
    }
}
