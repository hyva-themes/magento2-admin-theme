<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\VariationMediaStage;
use Magento\Backend\Model\Auth\Session;
use Magento\Catalog\Model\Product\Media\Config;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\DataObject;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Filesystem\File\ReadInterface as FileRead;
use PHPUnit\Framework\TestCase;

class VariationMediaStageTest extends TestCase
{
    public function testLimitsTheFilesOfOneStage(): void
    {
        $session = $this->session();
        $stage = $this->stage($session);
        $reference = $this->reference('a');

        for ($i = 0; $i < 201; $i++) {
            $stage->record($reference, '/a/b/image-' . $i . '.jpg.tmp');
        }
        $stage->record($reference, '/a/b/image-0.jpg.tmp');

        $files = $session->getData(VariationMediaStage::FIELD)[$reference];
        $this->assertCount(200, $files);
        $this->assertArrayNotHasKey('/a/b/image-200.jpg.tmp', $files);
    }

    public function testKeepsTheMostRecentStages(): void
    {
        $session = $this->session();
        $stage = $this->stage($session);
        $references = array_map(fn (int $i): string => $this->reference('s' . $i), range(1, 13));

        foreach ($references as $reference) {
            $stage->record($reference, '/a/b/image.jpg.tmp');
        }
        $stage->record($references[1], '/a/b/other.jpg.tmp');

        $stages = $session->getData(VariationMediaStage::FIELD);
        $this->assertCount(12, $stages);
        $this->assertArrayNotHasKey($references[0], $stages);
        $this->assertSame($references[1], array_key_last($stages));
    }

    private function stage(Session $session): VariationMediaStage
    {
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturnCallback(
            static fn (string $value): string => base64_decode(explode(':', $value)[2])
        );
        $formKey = $this->createStub(FormKey::class);
        $formKey->method('getFormKey')->willReturn('key');
        $directory = $this->createStub(ReadInterface::class);
        $directory->method('isFile')->willReturn(true);
        $directory->method('openFile')->willReturnCallback(function (): FileRead {
            $file = $this->createStub(FileRead::class);
            $file->method('eof')->willReturnOnConsecutiveCalls(false, true);
            $file->method('read')->willReturn('image');
            return $file;
        });
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($directory);
        $media = $this->createStub(Config::class);
        $media->method('getTmpMediaPath')->willReturnArgument(0);

        return new VariationMediaStage($session, $filesystem, $media, $encryptor, $formKey);
    }

    private function reference(string $nonce): string
    {
        return '0:3:' . base64_encode(implode(':', [VariationMediaStage::FIELD, 4, 7, 'key', $nonce]));
    }

    private function session(): Session
    {
        return new class extends Session {
            private array $values = [];

            public function __construct()
            {
            }

            public function getData($key = '', $clear = false)
            {
                return $this->values[$key] ?? null;
            }

            public function __call($method, $args)
            {
                return match ($method) {
                    'setData' => $this->values[$args[0]] = $args[1],
                    'getUser' => new DataObject(['id' => 7]),
                    default => null,
                };
            }
        };
    }
}
