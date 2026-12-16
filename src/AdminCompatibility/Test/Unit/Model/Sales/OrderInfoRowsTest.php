<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Sales\OrderInfoRows;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Block\Adminhtml\Order\View\Info;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;

class OrderInfoRowsTest extends TestCase
{
    private const URL = '/admin/vendor/record/save/id/42/key/signed/';
    private const FORM = '<tr><th><label for="ref">Reference</label></th><td>'
        . '<form method="post" action="' . self::URL . '" class="vendor-form">'
        . '<input type="hidden" name="form_key" value="token">'
        . '<input id="ref" type="text" name="reference" maxlength="32" value="A &amp; B">'
        . '<button type="submit"><span>Save</span></button></form></td></tr>';

    public function testKeepsTheOriginalPostAndFieldValues(): void
    {
        $rows = $this->prepare(self::FORM);
        self::assertCount(1, $rows);
        self::assertSame('Reference', $rows[0]['label']);
        self::assertSame('ref', $rows[0]['for']);
        $form = $rows[0]['form'];
        self::assertSame(self::URL, $form['action']);
        self::assertSame(['form_key', 'reference'], array_column($form['fields'], 'name'));
        self::assertSame(['token', 'A & B'], array_column($form['fields'], 'value'));
        self::assertSame('32', $form['fields'][1]['maxlength']);
        self::assertSame('Save', $form['fields'][2]['label']);
    }

    public function testKeepsReadOnlyRowsAndEmptyOutput(): void
    {
        self::assertSame([], $this->prepare(''));
        $rows = $this->prepare('<tr><th>Référence</th><td>A &amp; B</td></tr><tr><th>Count</th><td>0</td></tr>');
        self::assertSame(['Référence', 'Count'], array_column($rows, 'label'));
        self::assertSame(['A & B', '0'], array_column($rows, 'value'));
        self::assertArrayNotHasKey('form', $rows[0]);
    }

    public function testRejectsUnverifiedPostsAndControlsThatNeedTheOriginalPage(): void
    {
        self::assertNull($this->prepare(self::FORM, false));
        foreach ([
            self::URL => 'https://elsewhere.test/save/',
            'method="post"' => 'method="get"',
            '<form ' => '<form data-mage-init="{}" ',
            '<button ' => '<button formaction="/other" ',
            '<span>' => '<span onclick="save()">',
            'type="text"' => 'type="file"',
            '</td>' => '<script>save()</script></td>',
            '</tr>' => '</tr><tr><td>Another layout</td></tr>',
        ] as $original => $replacement) {
            self::assertNull($this->prepare(str_replace($original, $replacement, self::FORM)), $replacement);
        }
    }

    private function prepare(string $html, bool $allowed = true): ?array
    {
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('getChildNames')->with('order_info')->willReturn(['vendor']);
        $layout->expects(self::once())->method('renderElement')->with('vendor')->willReturn($html);
        $info = $this->createStub(Info::class);
        $info->method('getNameInLayout')->willReturn('order_info');
        $info->method('getLayout')->willReturn($layout);
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('adminTarget')->willReturnMap([
            [self::URL, 'POST', null, ['url' => self::URL, 'resource' => 'Vendor_Record::edit']],
        ]);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);
        $reader = new OrderInfoRows($actions, $authorization, $this->createStub(FallbackDiagnostics::class));
        return $reader->prepare($info, $this->createStub(Order::class));
    }
}
