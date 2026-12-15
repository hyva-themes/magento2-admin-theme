<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\Presentation\SortByDefaultChoice;
use Hyva\AdminCompatibility\Model\Form\Presentation\VisibilityToggles;
use PHPUnit\Framework\TestCase;

class SelectionPresentationTest extends TestCase
{
    private function visibility(array $values): array
    {
        return [
            'dataScope' => 'visibility',
            'formElement' => 'select',
            'options' => array_map(
                static fn ($value): array => ['value' => $value, 'label' => 'Label ' . $value],
                $values
            ),
        ];
    }

    public function testVisibilityWithMagentosFourValuesBecomesTwoToggles(): void
    {
        $hints = (new VisibilityToggles())->present($this->visibility([1, 2, 3, 4]));

        self::assertNotNull($hints);
        $toggles = $hints['toggles'];
        self::assertSame(['catalog', 'search'], array_column($toggles['rows'], 'key'));
        self::assertSame(
            ['1' => [], '2' => ['catalog'], '3' => ['search'], '4' => ['catalog', 'search']],
            $toggles['values']
        );
        self::assertSame('Not visible individually', $toggles['none']);
    }

    public function testAnUnusualVisibilityListOrAnotherFieldKeepsTheSelect(): void
    {
        $presentation = new VisibilityToggles();

        self::assertNull($presentation->present($this->visibility([1, 2, 3, 4, 5])));
        self::assertNull($presentation->present($this->visibility([1, 2, 4])));
        self::assertNull($presentation->present(['dataScope' => 'status'] + $this->visibility([1, 2, 3, 4])));
        self::assertNull($presentation->present(['dataScope' => 'status', 'formElement' => 'select', 'options' => []]));
        self::assertNull($presentation->present(['formElement' => 'multiselect'] + $this->visibility([1, 2, 3, 4])));
    }

    public function testSortOptionsTakeTheDefaultFromTheDefaultSortField(): void
    {
        $presentation = new SortByDefaultChoice();
        $hints = $presentation->present(['dataScope' => 'available_sort_by', 'formElement' => 'multiselect']);

        self::assertSame('default_sort_by', $hints['toggles']['default'] ?? null);
        self::assertSame('A to Z', $hints['toggles']['descriptions']['name']);
        self::assertNull($presentation->present(['dataScope' => 'available_sort_by', 'formElement' => 'select']));
        self::assertNull($presentation->present(['dataScope' => 'default_sort_by', 'formElement' => 'select']));
    }
}
