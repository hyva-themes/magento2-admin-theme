<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\ListingActionAdapterInterface;
use Hyva\AdminCompatibility\Model\Grid\ListingExtensions;
use Hyva\AdminCompatibility\Model\Grid\ListingFilterAdapterInterface;
use Hyva\AdminCompatibility\Model\Grid\RowActions;
use Hyva\AdminCompatibility\Model\Grid\UiBulkActions;
use PHPUnit\Framework\TestCase;

class ListingExtensionsTest extends TestCase
{
    public function testOneFilterAndActionRegistrationCanServeTwoListings(): void
    {
        $validator = $this->createStub(RowActions::class);
        $filter = $this->createStub(ListingFilterAdapterInterface::class);
        $action = $this->createMock(ListingActionAdapterInterface::class);
        $action->method('supports')->willReturnCallback(
            static fn (string $listing, string $name): bool => in_array($listing, ['first', 'second']) && $name === 'flag'
        );
        $action->expects(self::exactly(4))->method('translate')->willReturnCallback(static function (array $action, array $row): array {
            $action['label'] = $row ? $row['reference'] : 'Selected items';
            return $action;
        });
        $registry = new ListingExtensions([
            ['field' => 'reference', 'listings' => ['first', 'second'], 'adapter' => $filter],
        ], [$action], [$action]);
        $owner = $this->createStub(UiBulkActions::class);
        $owner->method('ownsAction')->willReturnCallback(static fn (string $listing, string $name): bool => $name === 'delete');
        $flag = ['type' => 'flag', 'url' => '/flag', 'confirm' => ['message' => 'Apply?']];
        $delete = ['type' => 'delete'];
        $other = ['type' => 'another_standard_action'];
        $row = ['reference' => 'A10', 'actions' => ['flag' => $flag, 'other' => ['hidden' => true]]];

        foreach (['first', 'second'] as $listing) {
            self::assertSame(['reference' => $filter], $registry->filters($listing));
            $rows = $registry->rows($listing, ['actions' => ['cell' => 'actions']], [$row], $validator);
            self::assertSame($flag + ['label' => 'A10'], $rows[0]['actions']['flag']);
            [$owned, $additional] = $registry->bulk($listing, [$flag, $delete, $other], $owner, []);
            self::assertSame([1 => $delete], $owned);
            self::assertSame([0 => $flag + ['label' => 'Selected items'], 2 => $other], $additional);
        }
        self::assertSame([], $registry->filters('elsewhere'));
    }

    public function testXmlActionOverridesThePreparedRowAndUnsupportedTemplateRejectsAnEmptyListing(): void
    {
        $validator = $this->createMock(RowActions::class);
        $validator->expects(self::once())->method('prepare')->willReturn(['items' => []]);
        $registry = new ListingExtensions();
        $literal = ['href' => '/example', 'label' => 'Open'];
        $columns = ['actions' => ['cell' => 'actions', 'actionTemplates' => ['open' => $literal]]];
        $row = ['actions' => ['open' => ['label' => 'Previous label']]];
        self::assertSame([['actions' => ['open' => $literal]]], $registry->rows('test', $columns, [$row], $validator));
        $columns['actions']['actionTemplates']['open']['href'] = '${ $.row.url }';
        self::assertNull($registry->rows('test', $columns, [], $validator));
    }

    public function testUnsupportedVisibleActionRequestsOriginalAndHiddenActionsAreSkipped(): void
    {
        $action = $this->createStub(ListingActionAdapterInterface::class);
        $action->method('supports')->willReturn(true);
        $action->method('translate')->willReturn(null);
        $registry = new ListingExtensions([], [$action], [$action]);
        $columns = ['actions' => ['cell' => 'actions']];
        $row = ['actions' => [['label' => 'Custom']]];
        self::assertNull($registry->rows('test', $columns, [$row], $this->createStub(RowActions::class)));
        self::assertNull($registry->bulk('test', [['type' => 'custom']], null, []));
        $hidden = ['actions' => [['hidden' => true]]];
        self::assertSame([$hidden], $registry->rows('test', $columns, [$hidden], $this->createStub(RowActions::class)));
        self::assertSame([[], []], $registry->bulk('test', [['type' => 'custom', 'visible' => false]], null, []));
    }
}
