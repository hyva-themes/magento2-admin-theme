<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\Attention\Provider;

use Hyva\AdminShell\Model\Attention\Action;
use Hyva\AdminShell\Model\Attention\Action\Link;
use Hyva\AdminShell\Model\Attention\ActionableMessageInterface;
use Hyva\AdminShell\Model\Attention\HtmlSanitizer;
use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\Provider\SystemMessages;
use Magento\AdminNotification\Model\ResourceModel\System\Message\Collection;
use Magento\AdminNotification\Model\ResourceModel\System\Message\Collection\SynchronizedFactory;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\Notification\MessageList;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SystemMessagesTest extends TestCase
{
    public function testTurnsAnAdminLinkAndADocsLinkIntoButtons(): void
    {
        $item = $this->provider()->toItem(
            'abc',
            'One or more <a href="https://shop.test/admin/indexer/indexer/list/">indexers are invalid</a>. Make sure your'
            . ' <a href="https://docs.example.com/cron" target="_blank">Magento cron job</a> is running.',
            Item::SEVERITY_MAJOR
        );

        self::assertSame('system_message.abc', $item->id);
        self::assertSame('One or more indexers are invalid.', (string) $item->title);
        self::assertSame('Make sure your Magento cron job is running.', (string) $item->description);
        self::assertNull($item->descriptionHtml);
        self::assertSame(['open', 'learn_more'], array_map(static fn (Action $a): string => $a->id, $item->actions));
        // Prose link text is not a button label; the docs link opens in a new tab.
        self::assertSame('Review', (string) $item->actions[0]->label);
        self::assertSame('https://shop.test/admin/indexer/indexer/list/', $item->actions[0]->target->url);
        self::assertTrue($item->actions[1]->target->newTab);
        self::assertSame(Action::STYLE_QUIET, $item->actions[1]->style);
    }

    public function testUsesShortLinkTextThatNamesThePlace(): void
    {
        $item = $this->provider()->toItem('x', 'Types are invalid. Please go to <a href="/admin/cache/">Cache Management</a> now.', 1);

        self::assertSame('Cache Management', (string) $item->actions[0]->label);
        self::assertSame(Item::SEVERITY_CRITICAL, $item->severity);
    }

    public function testLeadingStrongIsTheTitleAndStructureIsKept(): void
    {
        $item = $this->provider()->toItem(
            'seo',
            '<strong>Some SEO files are out of date.</strong><ul><li>Site Map</li></ul><p>Run <code>seo:rebuild</code>.</p>'
            . '<script>alert(1)</script><a href="javascript:alert(1)" onclick="x()">bad</a>',
            Item::SEVERITY_MAJOR
        );

        self::assertSame('Some SEO files are out of date.', (string) $item->title);
        self::assertSame([], $item->actions);
        self::assertStringContainsString('<ul><li>Site Map</li></ul>', $item->descriptionHtml);
        self::assertStringNotContainsString('script', $item->descriptionHtml);
        self::assertStringNotContainsString('javascript', $item->descriptionHtml);
        self::assertStringNotContainsString('onclick', $item->descriptionHtml);
    }

    public function testLeavesOutReplacedMessagesAndHidesEverythingWithoutPermission(): void
    {
        $replaced = $this->createStub(MessageInterface::class);
        $kept = new class implements MessageInterface {
            public function getIdentity()
            {
                return 'kept';
            }
            public function isDisplayed()
            {
                return true;
            }
            public function getText()
            {
                return 'Kept.';
            }
            public function getSeverity()
            {
                return 2;
            }
        };
        $list = $this->createStub(MessageList::class);
        $list->method('getMessageByIdentity')->willReturnCallback(
            static fn (string $id): ?MessageInterface => ['replaced' => $replaced, 'kept' => $kept][$id] ?? null
        );
        $collection = $this->createStub(Collection::class);
        $collection->method('getItems')->willReturn([
            new DataObject(['identity' => 'replaced', 'text' => 'Replaced.', 'severity' => 1]),
            new DataObject(['identity' => 'kept', 'text' => 'Kept message here.', 'severity' => 2]),
        ]);
        $factory = $this->createStub(SynchronizedFactory::class);
        $factory->method('create')->willReturn($collection);

        $items = $this->provider($factory, $list, [$replaced::class => 'magento_backend.cache_invalidated'])->getItems();
        // The replaced message stays as a fallback; the pool drops it while its replacement shows.
        self::assertSame(['system_message.replaced', 'system_message.kept'], array_map(static fn (Item $i): string => $i->id, $items));
        self::assertSame('magento_backend.cache_invalidated', $items[0]->supersededBy);
        self::assertNull($items[1]->supersededBy);

        self::assertSame([], $this->provider($factory, $list, [], false)->getItems());
    }

    public function testOneBadMessageDoesNotHideTheOthers(): void
    {
        $bad = new class implements ActionableMessageInterface {
            public function getIdentity()
            {
                return 'bad';
            }
            public function isDisplayed()
            {
                return true;
            }
            public function getText()
            {
                return 'Bad.';
            }
            public function getSeverity()
            {
                return 1;
            }
            public function getAttentionActions(): array
            {
                throw new \RuntimeException('Broken module');
            }
        };
        $sloppy = new class implements ActionableMessageInterface {
            public function getIdentity()
            {
                return 'sloppy';
            }
            public function isDisplayed()
            {
                return true;
            }
            public function getText()
            {
                return 'Sloppy message here.';
            }
            public function getSeverity()
            {
                return 2;
            }
            public function getAttentionActions(): array
            {
                return ['not an action'];
            }
        };
        $long = str_repeat('x', 200);
        $list = $this->createStub(MessageList::class);
        $list->method('getMessageByIdentity')->willReturnCallback(
            static fn (string $id): ?MessageInterface => ['bad' => $bad, 'sloppy' => $sloppy][$id] ?? null
        );
        $collection = $this->createStub(Collection::class);
        $collection->method('getItems')->willReturn([
            new DataObject(['identity' => 'bad', 'text' => 'Bad.', 'severity' => 1]),
            new DataObject(['identity' => 'sloppy', 'text' => 'Sloppy message here.', 'severity' => 2]),
            new DataObject(['identity' => $long, 'text' => 'Security warning here.', 'severity' => 1]),
        ]);
        $factory = $this->createStub(SynchronizedFactory::class);
        $factory->method('create')->willReturn($collection);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))->method('warning');

        $items = $this->provider($factory, $list, [], true, $logger)->getItems();

        self::assertSame(
            ['system_message.sloppy', 'system_message.' . hash('sha256', $long)],
            array_map(static fn (Item $i): string => $i->id, $items)
        );
        self::assertSame([], $items[0]->actions);
    }

    private function provider(
        ?SynchronizedFactory $factory = null,
        ?MessageList $list = null,
        array $replaces = [],
        bool $allowed = true,
        ?LoggerInterface $logger = null
    ): SystemMessages {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getBaseUrl')->willReturn('https://shop.test/');
        return new SystemMessages(
            $factory ?? $this->createStub(SynchronizedFactory::class),
            $list ?? $this->createStub(MessageList::class),
            $authorization,
            new HtmlSanitizer(),
            $url,
            $logger ?? $this->createStub(LoggerInterface::class),
            $replaces
        );
    }
}
