<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Rma;

use Hyva\AdminCompatibility\Model\Rma\ReturnButtons;
use Hyva\AdminCompatibility\Model\Rma\ReturnRejected;
use Magento\Backend\Block\Widget\Button\Item;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReturnButtonsTest extends TestCase
{
    private function action(string $id, array $data): array
    {
        $method = new \ReflectionMethod(ReturnButtons::class, 'action');

        return $method->invoke(new ReturnButtons(), $id, new Item($data), 'edit_form', 'https://admin.test/rma/edit/id/2/');
    }

    public function testLocationsAndConfirmedClose(): void
    {
        self::assertSame(
            ['kind' => 'back', 'label' => 'Back', 'url' => 'https://admin.test/rma/'],
            $this->action('back', ['label' => 'Back', 'onclick' => "setLocation('https://admin.test/rma/')"])
        );
        self::assertSame(
            ['kind' => 'link', 'label' => 'Reset', 'url' => 'https://admin.test/rma/edit/id/2/'],
            $this->action('reset', ['label' => 'Reset', 'onclick' => 'setLocation(window.location.href)'])
        );
        self::assertSame(
            [
                'kind' => 'confirm', 'label' => 'Close', 'url' => 'https://admin.test/rma/close/entity_id/2/',
                'message' => "Are you sure you want to close this returns request?",
            ],
            $this->action('close', [
                'label' => 'Close',
                'onclick' => "confirmSetLocation('Are\\u0020you\\u0020sure\\u0020you\\u0020want\\u0020to\\u0020close"
                    . "\\u0020this\\u0020returns\\u0020request\\u003F', 'https://admin.test/rma/close/entity_id/2/')",
            ])
        );
    }

    public function testFormSubmits(): void
    {
        $save = ['mage-init' => ['button' => ['event' => 'save', 'target' => '#edit_form']]];
        $continue = ['mage-init' => ['button' => ['event' => 'saveAndContinueEdit', 'target' => '#edit_form']]];

        self::assertSame(
            ['kind' => 'submit', 'label' => 'Save', 'primary' => true],
            $this->action('save', ['label' => 'Save', 'data_attribute' => $save])
        );
        self::assertSame(
            ['kind' => 'continue', 'label' => 'Save and Continue Edit', 'primary' => false],
            $this->action('save_and_edit', ['label' => 'Save and Continue Edit', 'data_attribute' => $continue])
        );
    }

    #[DataProvider('unknownButtons')]
    public function testRejectsOtherButtons(array $data): void
    {
        $this->expectException(ReturnRejected::class);

        $this->action('other', $data);
    }

    public static function unknownButtons(): array
    {
        return [
            'script' => [['label' => 'Print', 'onclick' => 'window.print()']],
            'other form' => [['label' => 'Save', 'data_attribute' => [
                'mage-init' => ['button' => ['event' => 'save', 'target' => '#other_form']],
            ]]],
            'other event' => [['label' => 'Save', 'data_attribute' => [
                'mage-init' => ['button' => ['event' => 'preview', 'target' => '#edit_form']],
            ]]],
            'split button' => [['label' => 'Add', 'onclick' => "setLocation('https://admin.test/')", 'options' => ['a' => []]]],
            'disabled' => [['label' => 'Save', 'onclick' => "setLocation('https://admin.test/')", 'disabled' => true]],
            'no label' => [['onclick' => "setLocation('https://admin.test/')"]],
        ];
    }
}
