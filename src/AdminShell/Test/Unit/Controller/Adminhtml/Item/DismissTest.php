<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Controller\Adminhtml\Item;

use Hyva\AdminShell\Controller\Adminhtml\Item\Dismiss;
use Hyva\AdminShell\Model\Attention\Dismissals;
use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\ItemPool;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class DismissTest extends TestCase
{
    private Dismissals&MockObject $dismissals;
    private int $status = 200;
    private array $data = [];

    protected function setUp(): void
    {
        $this->dismissals = $this->createMock(Dismissals::class);
    }

    public function testNeedsAValidFormKey(): void
    {
        $this->dismissals->expects(self::never())->method('dismiss');

        $this->execute(new Item('acme.tip', 'Tip', dismissible: true), false);

        self::assertSame(403, $this->status);
    }

    public function testOnlyDismissibleItemsCanBeDismissed(): void
    {
        $this->dismissals->expects(self::never())->method('dismiss');

        $this->execute(new Item('acme.tip', 'Tip'));

        self::assertSame(400, $this->status);
    }

    public function testRemembersTheDismissal(): void
    {
        $this->dismissals->expects(self::once())->method('dismiss')->with('acme.tip');

        $this->execute(new Item('acme.tip', 'Tip', dismissible: true));

        self::assertSame(200, $this->status);
        self::assertTrue($this->data['ok']);
        self::assertTrue($this->data['resolved']);
    }

    private function execute(Item $item, bool $formKey = true): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getPostValue')->willReturnCallback(static fn (?string $name = null): mixed => $name === 'item' ? $item->id : null);
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $validator = $this->createStub(Validator::class);
        $validator->method('validate')->willReturn($formKey);
        $pool = $this->createStub(ItemPool::class);
        $pool->method('getItem')->willReturn($item);
        $json = $this->createStub(Json::class);
        $json->method('setHeader')->willReturnSelf();
        $json->method('setHttpResponseCode')->willReturnCallback(function (int $code) use ($json): Json {
            $this->status = $code;
            return $json;
        });
        $json->method('setData')->willReturnCallback(function (array $data) use ($json): Json {
            $this->data = $data;
            return $json;
        });
        $factory = $this->createStub(JsonFactory::class);
        $factory->method('create')->willReturn($json);

        (new Dismiss($context, $factory, $validator, $pool, $this->dismissals))->execute();
    }
}
