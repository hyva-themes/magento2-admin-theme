<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\CellTemplates;
use Hyva\AdminCompatibility\Model\Grid\ListingColumns;
use Hyva\AdminCompatibility\Model\Grid\PreparedHtml;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\Phrase;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\Listing\Columns\Column;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ListingColumnLabelsTest extends TestCase
{
    public function testOptionLabelsAreMappedOncePerColumn(): void
    {
        $context = $this->createStub(ContextInterface::class);
        $objects = new ObjectManager($this);
        $options = [
            ['value' => '1', 'label' => 'Enabled'],
            ['value' => 2, 'label' => new Phrase('Disabled')],
            ['value' => [['value' => '3', 'label' => 'Nested']], 'label' => 'Group'],
            ['value' => '1', 'label' => 'Enabled again'],
        ];
        $column = $objects->getObject(Column::class, ['context' => $context, 'data' => ['name' => 'status', 'config' => [
            'component' => 'Magento_Ui/js/grid/columns/column', 'label' => 'Status', 'options' => $options,
        ]]]);
        $columns = $objects->getObject(Columns::class, ['context' => $context, 'components' => ['status' => $column]]);
        $templates = $this->createStub(CellTemplates::class);
        $templates->method('resolve')->willReturn(null);
        $translator = new ListingColumns($this->createStub(PreparedHtml::class), $this->createStub(FallbackDiagnostics::class), $templates);

        $translated = $translator->translate($columns)['status'];

        self::assertSame($options, $translated['choices']);
        self::assertSame(['1' => 'Enabled again', '2' => 'Disabled'], $translated['labels']);
    }
}
