<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config;

use Hyva\AdminCompatibility\Model\Config\PlainValue;
use Magento\Config\Model\Config\Backend\Admin\Robots;
use Magento\Config\Model\Config\Backend\Baseurl;
use Magento\Config\Model\Config\Backend\Currency\Base;
use Magento\Config\Model\Config\Backend\Email\Address;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Config\Model\Config\Backend\Serialized\ArraySerialized;
use Magento\Config\Model\Config\TypePool;
use Magento\Framework\App\Config\Value;
use PHPUnit\Framework\TestCase;

class PlainValueTest extends TestCase
{
    private const TYPES = ['text', 'select'];

    public function testBackendModelsThatKeepTheStoredValueOnLoadAreReadable(): void
    {
        $plain = $this->plain();
        foreach ([Baseurl::class, Address::class, Base::class, Value::class] as $backend) {
            $this->assertTrue($plain->isReadable('text', '', $backend, 'web/unsecure/base_url', self::TYPES), $backend);
        }
        $this->assertTrue($plain->isReadable('select', '', '', 'catalog/frontend/list_mode', self::TYPES));
    }

    public function testBackendModelsThatChangeTheValueOnLoadAreNot(): void
    {
        $plain = $this->plain();
        // Decrypts, unserializes, reads robots.txt from disk, or a third party's own decoding on load.
        foreach ([Encrypted::class, ArraySerialized::class, Robots::class, DecodesOnLoad::class, InheritsDecoding::class] as $backend) {
            $this->assertFalse($plain->isReadable('text', '', $backend, 'vendor/group/field', self::TYPES), $backend);
        }
        $this->assertFalse($plain->isReadable('text', '', 'Vendor\Missing\Backend', 'vendor/group/field', self::TYPES));
    }

    public function testRenderersSensitivePathsAndOtherTypesAreNot(): void
    {
        $plain = $this->plain(['payment/gateway/api_key']);
        $this->assertFalse($plain->isReadable('text', 'Vendor\Block\Field', '', 'vendor/group/field', self::TYPES));
        $this->assertFalse($plain->isReadable('text', '', '', 'payment/gateway/api_key', self::TYPES));
        $this->assertFalse($plain->isReadable('obscure', '', '', 'vendor/group/field', self::TYPES));
        $this->assertFalse($plain->isReadable('textarea', '', '', 'vendor/group/field', self::TYPES));
    }

    private function plain(array $sensitive = []): PlainValue
    {
        $types = $this->createStub(TypePool::class);
        $types->method('isPresent')->willReturnCallback(static fn (string $path): bool => in_array($path, $sensitive, true));

        return new PlainValue($types);
    }
}

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- Backend models for the test only.
class DecodesOnLoad extends Value
{
    protected function _afterLoad()
    {
        $this->setValue(base64_decode((string) $this->getValue()));
        return parent::_afterLoad();
    }
}

class InheritsDecoding extends DecodesOnLoad
{
}
