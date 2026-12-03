<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Cms;

use Hyva\AdminCompatibility\Model\Cms\PageRevision;
use Hyva\AdminCompatibility\Model\Form\EditRevisionToken;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;

class PageRevisionTest extends TestCase
{
    public function testKeepsIndependentEditsAndReportsOnlyOverlappingChanges(): void
    {
        $prefix = '0:' . Encryptor::CIPHER_AEAD_CHACHA20POLY1305 . ':';
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('encrypt')->willReturnCallback(fn ($data) => $prefix . base64_encode($data));
        $encryptor->method('decrypt')->willReturnCallback(fn ($data) => base64_decode(substr($data, strlen($prefix))));
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('formatDateTime')->willReturn('7/29/2027');
        $revision = new PageRevision(new EditRevisionToken($encryptor), $timezone);
        $fields = fn (array $record) => [['fields' => array_map(
            fn ($name, $value) => [
                'name' => $name, 'label' => ucfirst($name), 'value' => $value,
                'type' => ['date' => 'date', 'active' => 'checkbox'][$name] ?? 'input',
                'valueMap' => ['false' => '0', 'true' => '1'],
            ],
            array_keys($record),
            $record
        )]];
        $before = [
            'title' => 'Original', 'heading' => '', 'content' => "One\nTwo", 'store_id' => ['1', '2'],
            'date' => '', 'active' => false,
        ];
        $token = $revision->issue('first-flow', $fields($before));
        self::assertNull($revision->read('different-flow', $token));
        $baseline = $revision->read('first-flow', $token);

        $now = [
            'title' => 'First editor', 'heading' => '', 'content' => 'New content',
            'store_id' => ['2', '3'], 'date' => '2027-07-29', 'active' => true,
        ];
        $post = [
            'title' => 'Second editor', 'heading' => 'My heading', 'content' => "One\r\nTwo",
            'store_id' => ['2', '1'], 'date' => '', 'active' => '0',
        ];
        self::assertSame(['Title'], $revision->merge($baseline, $fields($now), $post, $post));
        self::assertSame([
            'title' => 'Second editor', 'heading' => 'My heading', 'content' => 'New content', 'store_id' => ['2', '3'],
            'date' => '7/29/2027', 'active' => '1',
        ], $post);

        $post = ['title' => 'First editor', 'heading' => 'My heading'];
        self::assertSame([], $revision->merge($baseline, $fields($now), $post, $post));
        self::assertSame(['title' => 'First editor', 'heading' => 'My heading'], $post);
    }
}
