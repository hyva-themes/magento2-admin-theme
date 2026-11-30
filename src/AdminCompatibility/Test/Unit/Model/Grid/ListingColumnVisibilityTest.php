<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\CellTemplates;
use Hyva\AdminCompatibility\Model\Grid\ListingColumns;
use Hyva\AdminCompatibility\Model\Grid\PreparedHtml;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\Listing\Columns\Column;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class ListingColumnVisibilityTest extends TestCase
{
    public function testCustomReadOnlyTemplateNeedsAnExclusiveEscapedLabelBinding(): void
    {
        $source = $this->createStub(\Hyva\AdminCompatibility\Model\Ui\StaticTemplate::class);
        $source->method('emptyElement')->willReturnCallback(static function (string $body): \DOMElement {
            $xml = new \DOMDocument();
            $xml->loadXML($body === 'text' ? '<span class="quantity" data-bind="text: $col.getLabel($row())"/>'
                : '<span class="quantity" text="$col.getLabel($row())" click="configure"/>');
            return $xml->documentElement;
        });
        $templates = (new ObjectManager($this))->getObject(CellTemplates::class, ['source' => $source]);
        self::assertSame('quantity', $templates->textClasses('text'));
        self::assertNull($templates->textClasses('interactive'));
    }

    public function testHiddenUnsupportedColumnFollowsTheEffectiveView(): void
    {
        $context = $this->createStub(ContextInterface::class);
        $objects = new ObjectManager($this);
        $children = [];
        foreach (['title' => [], 'widget' => ['visible' => false, 'bodyTmpl' => 'Vendor_Items/cells/widget']] as $name => $config) {
            $config += ['component' => 'Magento_Ui/js/grid/columns/column', 'label' => $name];
            $children[$name] = $objects->getObject(Column::class, [
                'context' => $context, 'data' => ['name' => $name, 'config' => $config],
            ]);
        }
        $columns = $objects->getObject(Columns::class, ['context' => $context, 'components' => $children]);
        $templates = $this->createStub(CellTemplates::class);
        $templates->method('resolve')->willReturn(null);
        $translator = new ListingColumns($this->createStub(PreparedHtml::class), $this->createStub(FallbackDiagnostics::class), $templates);

        $default = $translator->translate($columns, true);
        self::assertSame('unavailable', $default['widget']['cell']);
        self::assertFalse($default['widget']['visible']);
        self::assertTrue($default['widget']['controllable']);
        $saved = ['widget' => ['visible' => true]];
        self::assertNull($translator->translate($columns, true, $saved));
        self::assertNull($translator->translate($columns, false, $saved));
        self::assertNull($translator->translate($columns, true, [], ['title' => true, 'widget' => true]));
        self::assertFalse($translator->translate($columns, true, $saved, ['title' => true])['widget']['visible']);
        self::assertArrayNotHasKey('widget', $translator->translate($columns));
    }
}
