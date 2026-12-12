<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Draft;

use Hyva\AdminCompatibility\Model\Sales\DocumentFormDraft;
use Hyva\AdminCompatibility\Model\Sales\OrderReviewDraft;
use Magento\Backend\Model\Session\Quote;
use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Sales document drafts (invoice, credit memo, shipment) and the order create review draft.
 */
class SalesDraftTest extends DraftTestCase
{
    public function testADocumentDraftNeedsItsRetryTokenAndBelongsToOneOrder(): void
    {
        $drafts = $this->build(DocumentFormDraft::class, ['config' => $this->createStub(ScopeConfigInterface::class)]);
        $token = $drafts->remember('invoice', ['order_id' => 12], ['items' => ['5' => '1', 'x' => '2'], 'comment_text' => 'Hi']);

        $draft = $drafts->get('invoice', ['order_id' => 12], $token);
        self::assertSame(['5' => '1'], $draft['items']);
        self::assertSame('Hi', $draft['comment']);
        self::assertNull($drafts->get('invoice', ['order_id' => 12], str_repeat('a', 32)), 'wrong token');
        self::assertNull($drafts->get('invoice', ['order_id' => 12], 'not-a-token'));
        self::assertNull($drafts->get('invoice', ['order_id' => 13], $token), 'another order');
        self::assertNull($drafts->get('creditmemo', ['order_id' => 12], $token), 'another document type');

        $drafts->clear('invoice', ['order_id' => 12]);
        self::assertNull($drafts->get('invoice', ['order_id' => 12], $token));
    }

    public function testTheOrderReviewDraftComesBackOnlyForTheSameQuote(): void
    {
        $scope = ['getQuoteId' => 30, 'getStoreId' => 1, 'getOrderId' => 0, 'getReordered' => 0, 'getCustomerId' => 8];
        $data = [];
        $session = $this->createStub(Quote::class);
        $session->method('getData')->willReturnCallback(static function (string $key = '') use (&$data): mixed {
            return $data[$key] ?? null;
        });
        $session->method('__call')->willReturnCallback(static function (string $method, array $arguments) use (&$scope, &$data): mixed {
            if ($method === 'setData') {
                $data[$arguments[0]] = $arguments[1];
            }

            return $scope[$method] ?? null;
        });
        $drafts = new OrderReviewDraft($session);
        $drafts->remember(['order' => ['comment' => ['customer_note' => 'Leave at door']]]);
        $review = ['comment' => '', 'notify' => false, 'sendConfirmation' => true, 'gifts' => []];

        self::assertSame('Leave at door', $drafts->restore($review)['comment']);
        $scope['getQuoteId'] = 31;
        self::assertSame('', $drafts->restore($review)['comment']);
    }
}
