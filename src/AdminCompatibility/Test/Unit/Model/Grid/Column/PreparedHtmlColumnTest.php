<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid\Column;

use Hyva\AdminCompatibility\Model\Grid\Column\PreparedHtmlColumn;
use Hyva\AdminCompatibility\Model\Grid\PreparedHtml;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\AbstractRenderer;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\Checkbox;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class PreparedHtmlColumnTest extends TestCase
{
    public function testShowsAModuleRenderersTextAndLinks(): void
    {
        $column = $this->column(new MarkupRenderer('<a href="https://admin.test/admin/customer/index/edit/id/4/">Ann &amp; Co</a>'));
        $model = new PreparedHtmlColumn(new PreparedHtml());

        self::assertTrue($model->supports($column));
        self::assertSame('html', $model->getCell());
        self::assertSame('Ann & Co', $model->value($column, new DataObject())['label']);
    }

    public function testRejectsACellWithAFormControl(): void
    {
        $column = $this->column(new MarkupRenderer('<input type="checkbox" name="in_products[]" value="4">'));

        self::assertNull((new PreparedHtmlColumn(new PreparedHtml()))->value($column, new DataObject()));
    }

    public function testDoesNotOfferRenderersThatDrawControls(): void
    {
        $checkbox = (new \ReflectionClass(Checkbox::class))->newInstanceWithoutConstructor();

        self::assertFalse((new PreparedHtmlColumn(new PreparedHtml()))->supports($this->column($checkbox)));
    }

    private function column(AbstractRenderer $renderer): Column
    {
        $column = (new \ReflectionClass(Column::class))->newInstanceWithoutConstructor();
        $column->setRenderer($renderer);

        return $column;
    }
}

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- Renderer fixture for the test above.
class MarkupRenderer extends AbstractRenderer
{
    public function __construct(private readonly string $markup)
    {
    }

    public function render(DataObject $row)
    {
        return $this->markup;
    }
}
