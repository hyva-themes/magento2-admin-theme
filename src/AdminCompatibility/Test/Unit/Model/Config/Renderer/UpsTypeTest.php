<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Config\Renderer\UpsType;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Select;
use Magento\Framework\ObjectManagerInterface;
use Magento\Ups\Helper\Config;
use PHPUnit\Framework\TestCase;

class UpsTypeTest extends TestCase
{
    public function testUpsMethodsAreResolvedOnlyWhenTheModuleIsAvailable(): void
    {
        $objects = $this->createMock(ObjectManagerInterface::class);
        $renderer = new UpsType($objects);
        $element = $this->createStub(Select::class);
        $form = $this->createStub(PreparedForm::class);
        $field = ['type' => 'select'];

        if (!class_exists(Config::class)) {
            $objects->expects(self::never())->method('get');
            self::assertNull($renderer->translate($element, $form, $field));
            return;
        }

        $objects->expects(self::once())->method('get')->with(Config::class)->willReturn(new Config());
        $form->method('getForm')->willReturn($this->createStub(Form::class));
        $widget = $renderer->translate($element, $form, $field)['widget'];
        self::assertSame('upsType', $widget['kind']);
        self::assertNotEmpty($widget['methods']['default']);
        self::assertGreaterThan(1, count($widget['methods']));
    }
}
