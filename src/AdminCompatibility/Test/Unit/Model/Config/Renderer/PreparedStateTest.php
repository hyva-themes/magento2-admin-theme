<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Config\Renderer\FieldRendererInterface;
use Hyva\AdminCompatibility\Model\Config\Renderer\PreparedState;
use Hyva\AdminCompatibility\Model\Config\RendererRegistry;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Renderer\RendererInterface;
use Magento\Framework\Data\Form\Element\Text;
use PHPUnit\Framework\TestCase;

class PreparedStateTest extends TestCase
{
    public function testHidesAFieldWhoseFrontendModelRendersNothing(): void
    {
        $registry = $this->createMock(RendererRegistry::class);
        $registry->expects(self::never())->method('resolve');

        $field = (new PreparedState($registry))->translate($this->element(''), $this->createStub(PreparedForm::class), $this->field());

        self::assertFalse($field['visible']);
    }

    public function testAppliesThePreparedCommentAndReadOnlyStateToTheStandardField(): void
    {
        $element = $this->element('<tr></tr>', static function (AbstractElement $element): void {
            $element->setComment('Updated hourly');
            $element->setData('readonly', true);
            $element->setData('readonly_disabled', true);
        });
        $registry = $this->createMock(RendererRegistry::class);
        $registry->expects(self::once())->method('resolve')
            ->with(['id' => 'status', 'type' => 'text'])
            ->willReturn($this->passThrough());

        $field = (new PreparedState($registry))->translate($element, $this->createStub(PreparedForm::class), $this->field());

        self::assertSame('Updated hourly', $field['comment']);
        self::assertTrue($field['readonly']);
        self::assertTrue($field['disabled']);
        self::assertSame('', (string) $element->getComment(), 'The original element is not changed.');
    }

    public function testFallsBackWhenTheStrippedFieldHasNoStandardRenderer(): void
    {
        $registry = $this->createStub(RendererRegistry::class);
        $registry->method('resolve')->willReturn(null);

        self::assertNull((new PreparedState($registry))->translate(
            $this->element('<tr></tr>'),
            $this->createStub(PreparedForm::class),
            $this->field()
        ));
    }

    public function testFallsBackForARendererThatIsNotAConfigurationField(): void
    {
        $element = (new \ReflectionClass(Text::class))->newInstanceWithoutConstructor();
        $element->setRenderer($this->createStub(RendererInterface::class));
        $element->setData('field_config', ['id' => 'status', 'frontend_model' => 'Vendor\\Module\\Block\\Status']);

        self::assertNull((new PreparedState($this->createStub(RendererRegistry::class)))->translate(
            $element,
            $this->createStub(PreparedForm::class),
            $this->field()
        ));
    }

    private function element(string $output, ?callable $prepare = null): AbstractElement
    {
        $renderer = $this->createStub(Field::class);
        $renderer->method('render')->willReturnCallback(static function (AbstractElement $element) use ($output, $prepare): string {
            if ($prepare) {
                $prepare($element);
            }

            return $output;
        });
        $element = (new \ReflectionClass(Text::class))->newInstanceWithoutConstructor();
        $element->setRenderer($renderer);
        $element->setData('field_config', ['id' => 'status', 'type' => 'text', 'frontend_model' => 'Vendor\\Module\\Block\\Status']);

        return $element;
    }

    private function passThrough(): FieldRendererInterface
    {
        $standard = $this->createStub(FieldRendererInterface::class);
        $standard->method('translate')->willReturnCallback(static fn ($element, $form, array $field): array => $field);

        return $standard;
    }

    private function field(): array
    {
        return ['id' => 'section_group_status', 'type' => 'text', 'comment' => '', 'readonly' => false, 'disabled' => false];
    }
}
