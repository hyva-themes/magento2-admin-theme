<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\Model\DeclarationCheck;
use Hyva\AdminCompatibility\ViewModel\GridPresentation;
use InvalidArgumentException;
use Magento\Framework\App\State;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\AbstractBlock;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class GridPresentationTest extends TestCase
{
    public function testABlockArgumentWinsOverTheListingsPresentation(): void
    {
        $options = $this->presentation()->options(
            $this->block(['record_noun' => 'items', 'unrelated' => 'block data']),
            ['listingLabel' => 'Products', 'presentation' => [
                'record_noun' => 'products',
                'compact_columns' => ['sku' => 'sku'],
            ]]
        );

        $this->assertSame(['compact_columns' => ['sku' => 'sku'], 'record_noun' => 'items'], $options);
    }

    public function testATypoThrowsInDeveloperModeWithTheNearestName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown grid option "icon_column" in the options of the "Products" grid.'
            . ' Did you mean "icon_columns"?');

        $this->presentation()->options($this->block(), ['listingLabel' => 'Products', 'presentation' => [
            'icon_column' => ['type_id' => ['simple' => 'catalog/package']],
        ]]);
    }

    public function testARowMenuItemThatCouldNeverShowThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('row_menu.actions.email in the options of the "Orders" grid needs resource');

        $this->presentation()->options($this->block(['row_menu' => ['actions' => [
            'email' => ['label' => 'Resend confirmation', 'route' => 'sales/order/email'],
        ]]]), ['listingLabel' => 'Orders']);
    }

    public function testARowMenuLinkTakesAListOfResourcesButNotAnEmptyOne(): void
    {
        $email = ['label' => 'Resend confirmation', 'route' => 'sales/order/email'];
        $both = $email + ['resource' => ['Magento_Sales::email', 'Magento_Sales::emails']];
        $this->assertIsArray($this->presentation()->options(
            $this->block(['row_menu' => ['actions' => ['email' => $both]]]),
            ['listingLabel' => 'Orders']
        ));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('row_menu.actions.email in the options of the "Orders" grid needs resource');
        $this->presentation()->options(
            $this->block(['row_menu' => ['actions' => ['email' => $email + ['resource' => ['', 'x']]]]]),
            ['listingLabel' => 'Orders']
        );
    }

    public function testAnIconColumnValueMustNameAnIcon(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('icon_columns.visibility in the options of the "Products" grid');

        $this->presentation()->options($this->block(), ['listingLabel' => 'Products', 'presentation' => [
            'icon_columns' => ['visibility' => ['1' => ['muted' => true]]],
        ]]);
    }

    public function testInProductionAProblemIsLoggedOnceAndTheRestStillApplies(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')
            ->with($this->stringContains('Unknown grid option "colum_order"'));
        $presentation = new GridPresentation(new DeclarationCheck($this->state(State::MODE_PRODUCTION), $logger));
        $grid = ['listingLabel' => 'Products',
            'presentation' => ['colum_order' => ['sku'], 'record_noun' => 'products']];

        $this->assertSame(['record_noun' => 'products'], $presentation->options($this->block(), $grid));
        $presentation->options($this->block(), $grid);
    }

    public function testTheShippedDeclarationsAreValid(): void
    {
        $presentation = $this->presentation();
        $di = simplexml_load_file(__DIR__ . '/../../../etc/adminhtml/di.xml');
        $declared = $di->xpath('//type[@name="Hyva\AdminCompatibility\Model\Grid\DiscoveredListing"]'
            . '/arguments/argument[@name="presentation"]/item');
        $this->assertNotEmpty($declared);
        foreach ($declared as $listing) {
            $options = [];
            foreach ($listing->item as $option) {
                $options[(string) $option['name']] = $this->value($option);
            }
            // A guard is an object in di.xml; the test only checks names and shapes.
            foreach ($options['row_menu']['actions'] ?? [] as $key => $action) {
                unset($options['row_menu']['actions'][$key]['guard']);
            }
            $this->assertIsArray($presentation->options($this->block(), ['presentation' => $options]));
        }
    }

    private function value(\SimpleXMLElement $item): mixed
    {
        $type = (string) $item->attributes('xsi', true)->type;
        if ($type !== 'array') {
            return $type === 'boolean' ? (string) $item === 'true' : (string) $item;
        }
        $value = [];
        foreach ($item->item as $child) {
            $value[(string) $child['name']] = $this->value($child);
        }

        return $value;
    }

    private function presentation(): GridPresentation
    {
        return new GridPresentation(
            new DeclarationCheck($this->state(State::MODE_DEVELOPER), $this->createStub(LoggerInterface::class))
        );
    }

    private function state(string $mode): State
    {
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn($mode);

        return $state;
    }

    private function block(array $data = []): AbstractBlock
    {
        $block = $this->getMockBuilder(AbstractBlock::class)->disableOriginalConstructor()
            ->onlyMethods(['getData', 'getNameInLayout'])->getMock();
        $object = new DataObject($data);
        $block->method('getData')->willReturnCallback(
            static fn (string $key = '') => $key === '' ? $object->getData() : $object->getData($key)
        );
        $block->method('getNameInLayout')->willReturn('hyva.admin.grid');

        return $block;
    }
}
