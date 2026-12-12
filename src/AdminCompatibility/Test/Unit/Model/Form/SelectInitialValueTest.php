<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\SelectInitialValue;
use PHPUnit\Framework\TestCase;

class SelectInitialValueTest extends TestCase
{
    private const YES_NO = [['value' => 1, 'label' => 'Yes'], ['value' => 0, 'label' => 'No']];

    public function testAMissingValueWithoutACaptionTakesTheFirstOption(): void
    {
        $this->assertSame('1', SelectInitialValue::resolve('', [], self::YES_NO));
        $this->assertSame('1', SelectInitialValue::resolve(null, [], self::YES_NO));
    }

    public function testAStoredValueIsKept(): void
    {
        $this->assertSame('0', SelectInitialValue::resolve('0', [], self::YES_NO));
        $this->assertSame(0, SelectInitialValue::resolve(0, [], self::YES_NO));
    }

    public function testACaptionSettingKeepsTheSelectEmpty(): void
    {
        $this->assertSame('', SelectInitialValue::resolve('', ['caption' => 'Choose'], self::YES_NO));
    }

    public function testAnEmptyOrNullOptionIsTheCaption(): void
    {
        $this->assertSame('', SelectInitialValue::resolve('', [], [['value' => '', 'label' => ' '], ...self::YES_NO]));
        $this->assertSame('', SelectInitialValue::resolve('', [], [['value' => null, 'label' => '-'], ...self::YES_NO]));
        $this->assertSame('', SelectInitialValue::resolve('', [], [['label' => 'No value'], ...self::YES_NO]));
    }

    public function testAnOptionMatchingTheCaptionValueIsTheCaption(): void
    {
        $options = [['value' => 'none', 'label' => 'None'], ['value' => 'a', 'label' => 'A']];

        $this->assertSame('', SelectInitialValue::resolve('', ['captionValue' => 'none'], $options));
        $this->assertSame('none', SelectInitialValue::resolve('', [], $options));
    }

    public function testTheFirstOptionOfANestedGroupIsFound(): void
    {
        $options = [['label' => 'Group', 'value' => [['value' => 'g1', 'label' => 'One']]], ['value' => 'b', 'label' => 'B']];

        $this->assertSame('g1', SelectInitialValue::resolve('', [], $options));
    }

    public function testNoOptionsLeaveTheValueEmpty(): void
    {
        $this->assertSame('', SelectInitialValue::resolve('', [], []));
    }
}
