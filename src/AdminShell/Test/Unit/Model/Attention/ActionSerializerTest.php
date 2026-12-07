<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\Attention;

use Hyva\AdminShell\Model\Attention\Action;
use Hyva\AdminShell\Model\Attention\Action\ClientEvent;
use Hyva\AdminShell\Model\Attention\Action\Link;
use Hyva\AdminShell\Model\Attention\Action\Post;
use Hyva\AdminShell\Model\Attention\Action\TargetInterface;
use Hyva\AdminShell\Model\Attention\ActionSerializer;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;

class ActionSerializerTest extends TestCase
{
    private ActionSerializer $serializer;

    protected function setUp(): void
    {
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route, ?array $params = []): string => 'https://shop.test/admin/' . $route . '/'
                . implode('/', array_map(static fn ($k, $v): string => $k . '/' . $v, array_keys($params ?? []), $params ?? []))
        );
        $this->serializer = new ActionSerializer($url, new Json());
    }

    public function testRouteLinkUsesTheBackendUrlBuilder(): void
    {
        $data = $this->serializer->serialize(new Action('review', 'Review', new Link('indexer/indexer/list', ['id' => 3])));

        self::assertSame('a', $data['tag']);
        self::assertSame('https://shop.test/admin/indexer/indexer/list/id/3', $data['attributes']['href']);
        self::assertFalse($data['newTab']);
        self::assertArrayNotHasKey('target', $data['attributes']);
    }

    public function testNewTabLinkCutsTheOpener(): void
    {
        $data = $this->serializer->serialize(
            new Action('fix', 'Fix', new Link(url: 'https://docs.example.com/cron', newTab: true), Action::STYLE_QUIET)
        );

        self::assertSame('https://docs.example.com/cron', $data['attributes']['href']);
        self::assertSame('_blank', $data['attributes']['target']);
        self::assertSame('noopener noreferrer', $data['attributes']['rel']);
        self::assertSame('quiet', $data['style']);
        self::assertTrue($data['newTab']);
    }

    public function testPostWithoutRouteGoesToTheDispatcherWithoutParams(): void
    {
        $data = $this->serializer->serialize(new Action(
            'refresh',
            'Refresh',
            new Post(confirm: 'Refresh now?', params: ['types' => 'full_page']),
            aclResource: 'Magento_Backend::cache'
        ));

        self::assertSame('button', $data['tag']);
        self::assertSame('button', $data['attributes']['type']);
        self::assertSame('https://shop.test/admin/' . ActionSerializer::RUN_ROUTE . '/', $data['attributes']['data-attention-post']);
        self::assertSame('Refresh now?', $data['attributes']['data-attention-confirm']);
        self::assertSame('refresh', $data['attributes']['data-attention-action']);
        // The dispatcher reads params from the item on the server, so the browser never sends them.
        self::assertArrayNotHasKey('data-attention-params', $data['attributes']);
    }

    public function testPostToARouteCarriesItsParams(): void
    {
        $data = $this->serializer->serialize(new Action(
            'renew',
            'Renew',
            new Post(route: 'acme/key/renew', params: ['store' => 1]),
            aclResource: 'Acme_Payments::config'
        ));

        self::assertSame('https://shop.test/admin/acme/key/renew/', $data['attributes']['data-attention-post']);
        self::assertSame('{"store":1}', $data['attributes']['data-attention-params']);
        self::assertArrayNotHasKey('data-attention-confirm', $data['attributes']);
    }

    public function testClientEventCarriesNameAndPayload(): void
    {
        $event = $this->serializer->serialize(new Action('open', 'Open', new ClientEvent('acme-payments:renew', ['store' => 'de'])));
        $empty = $this->serializer->serialize(new Action('open', 'Open', new ClientEvent('acme-payments:renew')));

        self::assertSame('acme-payments:renew', $event['attributes']['data-attention-event']);
        self::assertSame('{"store":"de"}', $event['attributes']['data-attention-payload']);
        self::assertSame('{}', $empty['attributes']['data-attention-payload']);
    }

    public function testUnknownTargetIsNotRendered(): void
    {
        $target = new class implements TargetInterface {
        };

        self::assertNull($this->serializer->serialize(new Action('x', 'X', $target)));
    }
}
