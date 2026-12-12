<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Config\Renderer\CommentRow;
use Hyva\AdminCompatibility\Model\Config\Renderer\Control;
use Hyva\AdminCompatibility\Model\Config\Renderer\ScriptedDependency;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Text;
use PHPUnit\Framework\TestCase;

class ScriptedDependencyTest extends TestCase
{
    private const RULES = [
        'catalog/permissions/grant_view_groups' => [['field' => 'grant_view', 'values' => [2]]],
        'catalog/permissions/landing_page' => [['field' => 'grant_view', 'values' => ['1'], 'negative' => true]],
    ];

    public function testAddsTheScriptedDependencyAndKeepsTheHiddenValueSubmitted(): void
    {
        $field = $this->renderer()->translate(
            $this->element('grant_view_groups'),
            $this->form(['catalog_permissions_grant_view']),
            $this->field('grant_view_groups')
        );

        self::assertSame([['id' => 'catalog_permissions_grant_view', 'values' => ['2'], 'negative' => false]], $field['depends']);
        self::assertTrue($field['postWhenHidden']);
    }

    public function testKeepsANegativeRule(): void
    {
        $field = $this->renderer()->translate(
            $this->element('landing_page'),
            $this->form(['catalog_permissions_grant_view']),
            $this->field('landing_page')
        );

        self::assertTrue($field['depends'][0]['negative']);
    }

    public function testSkipsARuleWhoseFieldIsNotOfferedAtTheScope(): void
    {
        $field = $this->renderer()->translate(
            $this->element('grant_view_groups'),
            $this->form([]),
            $this->field('grant_view_groups')
        );

        self::assertSame([], $field['depends']);
    }

    public function testAFieldThatSystemXmlAlsoHidesIsNotSubmittedWhileHidden(): void
    {
        $existing = ['id' => 'catalog_permissions_enabled', 'values' => ['1'], 'negative' => false];
        $field = $this->renderer()->translate(
            $this->element('grant_view_groups'),
            $this->form(['catalog_permissions_grant_view']),
            ['depends' => [$existing]] + $this->field('grant_view_groups')
        );

        self::assertCount(2, $field['depends']);
        self::assertFalse($field['postWhenHidden']);
    }

    public function testFallsBackForAFieldWithoutARule(): void
    {
        self::assertNull($this->renderer()->translate($this->element('other'), $this->form([]), $this->field('other')));
    }

    public function testACommentRowShowsOnlyItsTitleAndComment(): void
    {
        $field = (new CommentRow())->translate(
            $this->element('note'),
            $this->createStub(PreparedForm::class),
            ['type' => 'label', 'validation' => '', 'label' => '<span>Rates &amp; Taxes</span>', 'value' => 'x',
                'bold' => true, 'scopeLabel' => '[GLOBAL]', 'canInherit' => true, 'inherit' => true]
        );

        self::assertSame('Rates & Taxes', $field['label']);
        self::assertSame('', $field['value']);
        self::assertSame('', $field['scopeLabel']);
        self::assertFalse($field['canInherit']);
        self::assertFalse($field['inherit']);
    }

    private function renderer(): ScriptedDependency
    {
        $control = $this->createStub(Control::class);
        $control->method('translate')->willReturnCallback(static fn ($element, $form, array $field): array => $field);

        return new ScriptedDependency($control, self::RULES);
    }

    private function element(string $id): AbstractElement
    {
        $element = (new \ReflectionClass(Text::class))->newInstanceWithoutConstructor();
        $element->setData('field_config', ['id' => $id, 'path' => 'catalog/permissions']);

        return $element;
    }

    private function form(array $elements): PreparedForm
    {
        $data = $this->createStub(Form::class);
        $data->method('getElement')->willReturnCallback(
            fn (string $id) => in_array($id, $elements, true) ? $this->element($id) : null
        );
        $form = $this->createStub(PreparedForm::class);
        $form->method('getForm')->willReturn($data);

        return $form;
    }

    private function field(string $id): array
    {
        return ['id' => 'catalog_permissions_' . $id, 'type' => 'multiselect', 'depends' => []];
    }
}
