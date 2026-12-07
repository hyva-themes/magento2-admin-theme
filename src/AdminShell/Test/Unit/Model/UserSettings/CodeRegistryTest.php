<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\UserSettings;

use Hyva\AdminShell\Api\UserSettingSanitiserInterface;
use Hyva\AdminShell\Model\UserSettings\CodeRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CodeRegistryTest extends TestCase
{
    public function testBuildsDefinitionsWithDefaults(): void
    {
        $sanitiser = $this->createStub(UserSettingSanitiserInterface::class);
        $registry = new CodeRegistry($this->createStub(LoggerInterface::class), [
            'appearance' => ['maxSize' => '32768', 'inline' => true, 'sanitiser' => $sanitiser],
            'grid_views' => [],
            'removed' => null,
        ]);

        $appearance = $registry->get('appearance');
        self::assertSame(32768, $appearance?->maxSize);
        self::assertTrue($appearance->inline);
        self::assertTrue($appearance->client);
        self::assertSame($sanitiser, $appearance->sanitiser);
        self::assertSame(CodeRegistry::DEFAULT_MAX_SIZE, $registry->get('grid_views')?->maxSize);
        self::assertFalse($registry->get('grid_views')->inline);
        self::assertNull($registry->get('removed'));
        self::assertSame(['appearance', 'grid_views'], array_keys($registry->getAll()));
    }

    public function testLeavesOutDefinitionsThatCantWork(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(3))->method('warning');
        $registry = new CodeRegistry($logger, [
            'Bad-Code' => [],
            'too_big' => ['maxSize' => CodeRegistry::MAX_SIZE + 1],
            'not_a_sanitiser' => ['sanitiser' => new \stdClass()],
        ]);

        self::assertSame([], $registry->getAll());
    }

    public function testLargeDocumentsAreNeverInline(): void
    {
        $registry = new CodeRegistry($this->createStub(LoggerInterface::class), [
            'big' => ['maxSize' => CodeRegistry::INLINE_MAX_SIZE + 1, 'inline' => true],
        ]);

        self::assertFalse($registry->get('big')?->inline);
    }
}
