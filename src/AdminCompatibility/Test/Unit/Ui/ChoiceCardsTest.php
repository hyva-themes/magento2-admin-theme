<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Ui;

use Hyva\AdminCompatibility\Ui\ChoiceCards;
use PHPUnit\Framework\TestCase;

class ChoiceCardsTest extends TestCase
{
    public function testOptionsAcceptMagentoOptionArraysAndMarkTheChosenValue(): void
    {
        $cards = ChoiceCards::options([
            ['value' => 0, 'label' => 'Together', 'description' => 'In one parcel', 'icon' => 'catalog/package'],
            ['value' => 1, 'label' => 'Separately'],
            ['value' => [['value' => 2, 'label' => 'Nested']], 'label' => 'A group'],
        ], '1');

        self::assertSame(['0', '1'], array_column($cards, 'value'));
        self::assertSame([false, true], array_column($cards, 'checked'));
        self::assertSame('In one parcel', $cards[0]['description']);
        self::assertSame('catalog/package', $cards[0]['icon']);
        self::assertSame('', $cards[1]['description']);
    }

    public function testWithoutAMatchingValueTheFirstAvailableOptionIsChosenLikeASelect(): void
    {
        $cards = ChoiceCards::options(['a' => 'Off', 'b' => 'On', 'c' => 'Auto'], null);
        self::assertSame([true, false, false], array_column($cards, 'checked'));

        $cards = ChoiceCards::options([
            ['value' => 'a', 'label' => 'Off', 'disabled' => true],
            ['value' => 'b', 'label' => 'On'],
        ], 'missing');
        self::assertSame([false, true], array_column($cards, 'checked'));
        self::assertSame([true, false], array_column($cards, 'disabled'));
    }
}
