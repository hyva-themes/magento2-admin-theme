<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model;

use Hyva\AdminFoundation\Model\Value;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValueTest extends TestCase
{
    public static function ids(): array
    {
        return [
            'digits' => ['12', false, 12],
            'integer' => [7, false, 7],
            'zero' => ['0', false, null],
            'zero allowed' => ['0', true, 0],
            'integer zero allowed' => [0, true, 0],
            'negative' => ['-3', false, null],
            'negative integer' => [-3, true, null],
            'empty' => ['', false, null],
            'decimal' => ['1.5', false, null],
            'float' => [1.0, false, null],
            'boolean' => [true, false, null],
            'padded' => [' 4', false, null],
            'null' => [null, true, null],
            'array' => [['1'], false, null],
        ];
    }

    #[DataProvider('ids')]
    public function testId(mixed $value, bool $allowZero, ?int $expected): void
    {
        self::assertSame($expected, Value::id($value, $allowZero));
    }

    public function testIsText(): void
    {
        self::assertTrue(Value::isText(''));
        self::assertTrue(Value::isText(new Phrase('Label')));
        self::assertFalse(Value::isText(null));
        self::assertFalse(Value::isText(3));
    }
}
