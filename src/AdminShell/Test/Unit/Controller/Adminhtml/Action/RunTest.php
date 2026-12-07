<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Controller\Adminhtml\Action;

use Hyva\AdminShell\Controller\Adminhtml\Action\Run;
use Hyva\AdminShell\Model\Attention\Action;
use Hyva\AdminShell\Model\Attention\Action\Link;
use Hyva\AdminShell\Model\Attention\Action\Post;
use Hyva\AdminShell\Model\Attention\ActionHandlerInterface;
use Hyva\AdminShell\Model\Attention\ActionResult;
use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\ItemPool;
use Hyva\AdminShell\Model\Attention\ProviderInterface;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class RunTest extends TestCase
{
    private const ACL = 'Magento_Backend::refresh_cache_type';

    private ItemPool&MockObject $pool;
    private LoggerInterface&MockObject $logger;
    private bool $formKeyValid = true;
    private bool $allowed = true;
    private int $status = 200;
    private array $data = [];

    protected function setUp(): void
    {
        $this->pool = $this->createMock(ItemPool::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testRejectsAMissingOrWrongFormKeyBeforeLookingAnythingUp(): void
    {
        $this->formKeyValid = false;
        $this->pool->expects(self::never())->method('getItem');

        $this->execute(['item' => 'cache', 'action' => 'refresh']);

        self::assertSame(403, $this->status);
        self::assertFalse($this->data['ok']);
    }

    public function testAnItemThatIsGoneAsksThePanelToRefresh(): void
    {
        $this->pool->method('getItem')->willReturn(null);

        $this->execute(['item' => 'cache', 'action' => 'refresh']);

        self::assertSame(404, $this->status);
        self::assertSame(['ok' => false, 'resolved' => false, 'refresh' => true], array_diff_key($this->data, ['message' => 1]));
    }

    public function testOnlyRoutelessPostActionsRun(): void
    {
        $handler = $this->handler();
        $handler->expects(self::never())->method('handle');
        $this->offer(new Item('cache', 'Cache', actions: [
            new Action('manage', 'Manage', new Link('adminhtml/cache')),
            new Action('own', 'Own route', new Post(route: 'acme/x/y'), aclResource: self::ACL),
        ]), $handler);

        foreach (['manage', 'own', 'missing'] as $action) {
            $this->execute(['item' => 'cache', 'action' => $action]);
            self::assertSame(400, $this->status, $action);
        }
    }

    public function testChecksTheActionsAclResourceAgain(): void
    {
        $this->allowed = false;
        $handler = $this->handler();
        $handler->expects(self::never())->method('handle');
        $this->offer($this->cacheItem(), $handler);

        $this->execute(['item' => 'cache', 'action' => 'refresh']);

        self::assertSame(403, $this->status);
    }

    public function testRefusesWhenTheProviderCannotHandleActions(): void
    {
        $this->offer($this->cacheItem(), $this->createStub(ProviderInterface::class));

        $this->execute(['item' => 'cache', 'action' => 'refresh']);

        self::assertSame(400, $this->status);
    }

    public function testRunsTheHandlerWithTheServerSideParams(): void
    {
        $item = new Item('cache', 'Cache', actions: [
            new Action('refresh', 'Refresh', new Post(params: ['types' => 'all']), aclResource: self::ACL),
        ]);
        $handler = $this->handler();
        $handler->expects(self::once())->method('handle')
            ->with($item, $item->getAction('refresh'), ['types' => 'all'])
            ->willReturn(ActionResult::success('Refreshed.'));
        $this->offer($item, $handler);

        $this->execute(['item' => 'cache', 'action' => 'refresh', 'types' => 'forged']);

        self::assertSame(200, $this->status);
        self::assertSame(['ok' => true, 'message' => 'Refreshed.', 'resolved' => true, 'refresh' => false], $this->data);
    }

    public function testShowsALocalizedFailure(): void
    {
        $handler = $this->handler();
        $handler->method('handle')->willThrowException(new LocalizedException(__('The cache backend is read-only.')));
        $this->offer($this->cacheItem(), $handler);

        $this->execute(['item' => 'cache', 'action' => 'refresh']);

        self::assertSame(422, $this->status);
        self::assertSame('The cache backend is read-only.', $this->data['message']);
        self::assertFalse($this->data['resolved']);
    }

    public function testLogsAnUnexpectedFailureWithoutShowingIt(): void
    {
        $handler = $this->handler();
        $handler->method('handle')->willThrowException(new \RuntimeException('SQLSTATE secret detail'));
        $this->offer($this->cacheItem(), $handler);
        $this->logger->expects(self::once())->method('error');

        $this->execute(['item' => 'cache', 'action' => 'refresh']);

        self::assertSame(500, $this->status);
        self::assertStringNotContainsString('SQLSTATE', $this->data['message']);
    }

    private function cacheItem(): Item
    {
        return new Item('cache', 'Cache', actions: [new Action('refresh', 'Refresh', new Post(), aclResource: self::ACL)]);
    }

    private function handler(): ProviderInterface&ActionHandlerInterface&MockObject
    {
        return $this->createMockForIntersectionOfInterfaces([ProviderInterface::class, ActionHandlerInterface::class]);
    }

    private function offer(Item $item, ProviderInterface $provider): void
    {
        $this->pool->method('getItem')->willReturnCallback(static fn (string $id): ?Item => $id === $item->id ? $item : null);
        $this->pool->method('getProvider')->willReturn($provider);
    }

    private function execute(array $post): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getPostValue')->willReturnCallback(
            static fn (?string $name = null, mixed $default = null): mixed => $name === null ? $post : ($post[$name] ?? $default)
        );
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(fn (string $resource): bool => $resource === self::ACL && $this->allowed);
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getAuthorization')->willReturn($authorization);
        $validator = $this->createStub(Validator::class);
        $validator->method('validate')->willReturnCallback(fn (): bool => $this->formKeyValid);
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

        $this->status = 200;
        $this->data = [];
        (new Run($context, $factory, $validator, $this->pool, $this->logger))->execute();
    }
}
