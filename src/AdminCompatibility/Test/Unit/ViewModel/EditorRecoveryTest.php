<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\ViewModel\EditorRecovery;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;

class EditorRecoveryTest extends TestCase
{
    public function testDraftKeyIsBoundToTheSignedInUserRecordAndStore(): void
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(7);
        $otherUser = $this->createStub(User::class);
        $otherUser->method('getId')->willReturn(8);
        $session = $this->createStub(Session::class);
        $session->method('__call')->willReturnCallback(static function () use (&$user) {
            return $user;
        });
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(static fn (string $input) => hash_hmac('sha256', $input, 'test'));
        $recovery = new EditorRecovery($session, $encryptor);

        $key = $recovery->key('product', 12, 0);
        self::assertNotNull($key);
        self::assertSame($key, $recovery->key('product', 12, 0));
        self::assertNotSame($key, $recovery->key('product', 12, 1));
        self::assertNotSame($key, $recovery->key('product', 11, 0));
        self::assertNotSame($key, $recovery->key('page', 12, 0));
        $user = $otherUser;
        self::assertNotSame($key, $recovery->key('product', 12, 0));
        self::assertNull($recovery->key('product', 0, 0));
        self::assertNull((new EditorRecovery($this->createStub(Session::class), $encryptor))->key('product', 12, 0));
    }
}
