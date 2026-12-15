<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\DocumentCreatePage;
use Hyva\AdminCompatibility\Model\Sales\OrderActionDialogs;
use Magento\Framework\App\Request\Http;
use PHPUnit\Framework\TestCase;

class OrderActionDialogsTest extends TestCase
{
    public function testOnlyPlainDocumentLinksOpenTheirFormInADialog(): void
    {
        $dialogs = new OrderActionDialogs();

        self::assertSame('invoice', $dialogs->document(['key' => 'order_invoice', 'url' => '/invoice/start']));
        self::assertSame('shipment', $dialogs->document(['key' => 'order_ship', 'url' => '/shipment/start']));
        self::assertSame('creditmemo', $dialogs->document(['key' => 'order_creditmemo', 'url' => '/creditmemo/start']));
        // Magento asks first, posts, or the link goes somewhere else: the link stays as it is.
        self::assertNull($dialogs->document(['key' => 'order_invoice', 'url' => '/x', 'message' => 'Sure?']));
        self::assertNull($dialogs->document(['key' => 'order_ship', 'url' => '/x', 'post' => true]));
        self::assertNull($dialogs->document(['key' => 'order_creditmemo', 'url' => '']));
        self::assertNull($dialogs->document(['key' => 'order_edit', 'url' => '/edit']));
    }

    public function testChangesWithoutAFormAskFirstAndSendWhatMagentoSends(): void
    {
        $dialogs = new OrderActionDialogs();
        $order = ['number' => '000000013', 'email' => 'jo@example.com', 'tabs' => [['kind' => 'invoice', 'count' => 1]]];

        $hold = $dialogs->confirmation(['key' => 'order-view-hold-button', 'url' => '/hold?proof=1', 'post' => true], $order);
        self::assertSame(['Put order 000000013 on hold?', 'Hold', 'post', '/hold?proof=1', false], [
            $hold['title'], $hold['confirm'], $hold['method'], $hold['url'], $hold['destructive'],
        ]);

        $cancel = $dialogs->confirmation(
            ['key' => 'order-view-cancel-button', 'url' => '/cancel', 'post' => true, 'message' => 'Are you sure?'],
            $order
        );
        self::assertSame('Cancel order 000000013?', $cancel['title']);
        self::assertSame('Keep the order', $cancel['keep']);
        self::assertTrue($cancel['destructive']);
        self::assertCount(2, $cancel['notes']);
        self::assertStringContainsString('credit memo', $cancel['notes'][1]);

        $email = $dialogs->confirmation(['key' => 'send_notification', 'url' => '/email', 'post' => true, 'message' => 'Send?'], $order);
        self::assertStringContainsString('jo@example.com', $email['description']);
        self::assertFalse($email['destructive']);

        // Magento's payment review asks with a GET.
        self::assertSame('get', $dialogs->confirmation(
            ['key' => 'accept_payment', 'url' => '/accept', 'message' => 'Accept?', 'neutral' => true],
            $order
        )['method']);

        // Another module's confirmed post keeps its own words.
        $module = $dialogs->confirmation(
            ['key' => 'vendor_release', 'label' => 'Release funds', 'url' => '/release', 'post' => true, 'message' => 'Release them?'],
            $order
        );
        self::assertSame(['Release funds', 'Release them?', true], [$module['title'], $module['description'], $module['destructive']]);
    }

    public function testLinksAndCustomerAssistanceKeepTheirOwnWay(): void
    {
        $dialogs = new OrderActionDialogs();

        self::assertNull($dialogs->confirmation(['key' => 'order_reorder', 'url' => '/reorder'], []));
        self::assertNull($dialogs->confirmation(['key' => 'order_edit', 'url' => '/edit', 'message' => 'Sure?'], []));
        self::assertNull($dialogs->confirmation(
            ['key' => 'send_notification', 'url' => '/x', 'post' => true, 'message' => 'Send?', 'assistance' => true],
            []
        ));
        self::assertNull($dialogs->confirmation(['key' => 'order-view-hold-button', 'url' => ''], []));
    }

    public function testFormsTheDialogCannotCarryOpenTheirFullPage(): void
    {
        $dialogs = new OrderActionDialogs(['vendor.payment.warning' => 'vendor_']);
        $draft = ['submitBlocks' => ['submit_before' => ['plain' => '<p>Note</p>', 'empty' => '  ']]];

        self::assertSame([], $dialogs->fallback($draft));
        self::assertSame(['packaging'], $dialogs->fallback(['packaging' => ['label' => true]] + $draft));
        self::assertSame(['controls', 'before-totals', 'refund-fields'], $dialogs->fallback(['controls' => ['a' => '<b>']], '<i>', '<u>'));

        $scripted = ['submitBlocks' => ['submit_after' => ['vendor.payment.warning' => '<div></div><script>run()</script>']]];
        // For an order paid with another provider the provider's block is left out; for its own orders the full page.
        self::assertSame([], $dialogs->fallback($scripted + ['paymentMethod' => 'checkmo']));
        self::assertSame(['submit-block-script'], $dialogs->fallback($scripted + ['paymentMethod' => 'vendor_card']));
        self::assertSame(['submit-block-script'], (new OrderActionDialogs())->fallback($scripted + ['paymentMethod' => 'checkmo']));
        self::assertSame(['submit_before' => ['plain' => '<p>Note</p>']], $dialogs->submitBlockGroups($draft));
    }

    public function testTheDialogAsksForTheFormWithAHeaderThatSurvivesRedirects(): void
    {
        $dialog = $this->createStub(Http::class);
        $dialog->method('getHeader')->willReturnMap([[DocumentCreatePage::DIALOG_HEADER, false, '1']]);
        $plain = $this->createStub(Http::class);
        $plain->method('getHeader')->willReturn(false);

        self::assertTrue($this->createPage($dialog)->isDialog());
        self::assertFalse($this->createPage($plain)->isDialog());
    }

    private function createPage(Http $request): DocumentCreatePage
    {
        $page = (new \ReflectionClass(DocumentCreatePage::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(DocumentCreatePage::class, 'request'))->setValue($page, $request);

        return $page;
    }
}
