<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Rma;

use Hyva\AdminCompatibility\Model\Rma\ReturnItemCells;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReturnItemCellsTest extends TestCase
{
    public function testReadsTextAndQuantityInput(): void
    {
        $parts = (new ReturnItemCells())->parse(
            ' 1 <input type="text" name="items[2][qty_returned]" value="" class="input-text required-entry validate-greater-than-zero" id="qty_2">'
        );

        self::assertSame([
            ['type' => 'text', 'text' => '1'],
            [
                'type' => 'input', 'name' => 'items[2][qty_returned]', 'value' => '', 'id' => 'qty_2',
                'disabled' => false, 'concealed' => false, 'maxlength' => null, 'rules' => ['required', 'positive'],
            ],
        ], $parts);
    }

    public function testReadsStatusSelectAndHiddenOtherReason(): void
    {
        $parts = (new ReturnItemCells())->parse(
            '<select name="items[2][status]" class="admin__control-select required-entry">'
            . '<option value=""></option><option value="authorized" selected="selected">Authorized</option></select>'
            . '<input type="text" name="items[2][reason_other]" value="" maxlength="255" style="display: none;" disabled="disabled">'
        );

        self::assertSame('select', $parts[0]['type']);
        self::assertSame('authorized', $parts[0]['value']);
        self::assertSame([['value' => '', 'label' => ''], ['value' => 'authorized', 'label' => 'Authorized']], $parts[0]['options']);
        self::assertSame(['required'], $parts[0]['rules']);
        self::assertTrue($parts[1]['concealed']);
        self::assertTrue($parts[1]['disabled']);
        self::assertSame(255, $parts[1]['maxlength']);
    }

    public function testSelectWithoutSelectionPostsItsFirstOption(): void
    {
        $parts = (new ReturnItemCells())->parse('<select name="items[2][resolution]"><option value="4">Exchange</option></select>');

        self::assertSame('4', $parts[0]['value']);
    }

    public function testReadsActionLinks(): void
    {
        $parts = (new ReturnItemCells())->parse(
            '<input type="hidden" id="h2" name="h2" value="2" class="rowId">'
            . '<a class="action action-item-details disabled _disabled" disabled="disabled" id="a1">Details</a>'
            . '<a class="action action-item-split-line" status_depended="1" id="a2">Split</a>'
        );

        self::assertSame('hidden', $parts[0]['type']);
        self::assertSame(['type' => 'link', 'action' => 'details', 'label' => 'Details', 'disabled' => true], $parts[1]);
        self::assertSame(['type' => 'link', 'action' => 'split', 'label' => 'Split', 'disabled' => false], $parts[2]);
    }

    #[DataProvider('unknownMarkup')]
    public function testRejectsMarkupItDoesNotKnow(string $html): void
    {
        self::assertNull((new ReturnItemCells())->parse($html));
    }

    public static function unknownMarkup(): array
    {
        return [
            'other element' => ['<div>1</div>'],
            'checkbox' => ['<input type="checkbox" name="items[2][x]">'],
            'event handler' => ['<input type="text" name="items[2][qty]" onchange="go()">'],
            'unknown validation' => ['<input type="text" name="items[2][qty]" class="validate-number">'],
            'visible style' => ['<input type="text" name="items[2][qty]" style="width: 4em">'],
            'multiple select' => ['<select name="items[2][x]" multiple><option value="1">A</option></select>'],
            'empty select' => ['<select name="items[2][x]"></select>'],
            'link with address' => ['<a class="action-item-split-line" href="/split">Split</a>'],
            'unknown link' => ['<a class="action-item-print">Print</a>'],
        ];
    }

    public function testClassRules(): void
    {
        $cells = new ReturnItemCells();

        self::assertSame([], $cells->classRules('input-text admin__control-text'));
        self::assertSame(['required', 'positive'], $cells->classRules('required-entry validate-greater-than-zero'));
        self::assertNull($cells->classRules('required-entry validate-digits'));
    }
}
