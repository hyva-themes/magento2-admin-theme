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
use Hyva\AdminShell\Model\Attention\ActionResult;
use Hyva\AdminShell\Model\Attention\Item;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValueObjectsTest extends TestCase
{
    public static function invalidDeclarations(): array
    {
        return [
            'post without ACL' => [static fn () => new Action('run', 'Run', new Post())],
            'action id with spaces' => [static fn () => new Action('run it', 'Run', new Link('a/b/c'))],
            'empty label' => [static fn () => new Action('run', ' ', new Link('a/b/c'))],
            'unknown style' => [static fn () => new Action('run', 'Run', new Link('a/b/c'), 'loud')],
            'link with both route and url' => [static fn () => new Link('a/b/c', url: 'https://example.com')],
            'link with neither' => [static fn () => new Link()],
            'javascript url' => [static fn () => new Link(url: 'javascript:alert(1)')],
            'protocol-relative url' => [static fn () => new Link(url: '//evil.example/x')],
            'url with credentials' => [static fn () => new Link(url: 'https://user:pass@example.com')],
            'event without vendor prefix' => [static fn () => new ClientEvent('renew')],
            'event with markup' => [static fn () => new ClientEvent('acme:<b>')],
            'item id with markup' => [static fn () => new Item('<b>', 'Title')],
            'item without title' => [static fn () => new Item('acme.x', '')],
            'severity out of range' => [static fn () => new Item('acme.x', 'Title', severity: 9)],
            'action that is not an Action' => [static fn () => new Item('acme.x', 'Title', actions: ['fix'])],
            'repeated action id' => [static fn () => new Item('acme.x', 'Title', actions: [
                new Action('fix', 'Fix', new Link('a/b/c')),
                new Action('fix', 'Fix again', new Link('a/b/d')),
            ])],
        ];
    }

    #[DataProvider('invalidDeclarations')]
    public function testRejectsInvalidDeclarations(callable $declare): void
    {
        $this->expectException(InvalidArgumentException::class);
        $declare();
    }

    public function testUrgencyFollowsSeverity(): void
    {
        self::assertTrue((new Item('a.b', 'T', severity: Item::SEVERITY_CRITICAL))->isUrgent());
        self::assertTrue((new Item('a.b', 'T', severity: Item::SEVERITY_MAJOR))->isUrgent());
        self::assertFalse((new Item('a.b', 'T', severity: Item::SEVERITY_MINOR))->isUrgent());
    }

    public function testWithActionsKeepsEverythingElse(): void
    {
        $item = new Item('a.b', 'Title', 'Text', Item::SEVERITY_CRITICAL, [new Action('x', 'X', new Link('a/b/c'))], 'Acme::x', true, 4);
        $copy = $item->withActions([]);

        self::assertSame([], $copy->actions);
        self::assertSame(['a.b', 'Title', 'Text', 1, 'Acme::x', true, 4], [
            $copy->id, $copy->title, $copy->description, $copy->severity, $copy->aclResource, $copy->dismissible, $copy->count,
        ]);
        self::assertNull($copy->getAction('x'));
        self::assertNotNull($item->getAction('x'));
    }

    public function testResultContract(): void
    {
        self::assertSame(
            ['ok' => true, 'message' => 'Done', 'resolved' => true, 'refresh' => false],
            ActionResult::success('Done')->toArray()
        );
        // A failure never removes the item, whatever the handler said.
        self::assertSame(
            ['ok' => false, 'message' => 'No', 'resolved' => false, 'refresh' => true],
            (new ActionResult(false, 'No', true, true))->toArray()
        );
    }
}
