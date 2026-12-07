<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\Style;

use Hyva\AdminFoundation\Model\Style\Aggregate;
use Hyva\AdminFoundation\Model\Style\BuildInProgressException;
use Hyva\AdminFoundation\Model\Style\Builder;
use Hyva\AdminFoundation\Model\Style\BuildState;
use Hyva\AdminFoundation\Model\Style\Engine;
use Hyva\AdminFoundation\Model\Style\Entry;
use Hyva\AdminFoundation\Model\Style\Registry;
use Hyva\AdminFoundation\Model\Style\RemScale;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[AllowMockObjectsWithoutExpectations]
class BuilderTest extends TestCase
{
    private Registry&MockObject $registry;
    private Aggregate&MockObject $aggregate;
    private Engine&MockObject $engine;
    private BuildState&MockObject $state;
    private LockManagerInterface&MockObject $locks;

    protected function setUp(): void
    {
        $this->registry = $this->createMock(Registry::class);
        $this->registry->method('fingerprint')->willReturn('fp');
        $this->registry->method('sources')->willReturn([
            Registry::HOST => new Entry(Registry::HOST, '/shell', 'view/adminhtml/tailwind/host.css', [
                '/shell/view/adminhtml/layout' => ['xml'],
            ], []),
            'Vendor_Css' => new Entry('Vendor_Css', '/vendor', 'view/adminhtml/tailwind/module.css', [
                '/vendor/view/adminhtml/templates' => ['phtml', 'xml'],
                '/vendor/view/adminhtml/web/js' => [],
            ], []),
        ]);
        $this->aggregate = $this->createMock(Aggregate::class);
        $this->engine = $this->createMock(Engine::class);
        $this->state = $this->createMock(BuildState::class);
        $this->state->method('getCacheDirectory')->willReturn('/var/cache');
        $this->locks = $this->createMock(LockManagerInterface::class);
    }

    public function testBuildsOneStylesheetForBothSurfaces(): void
    {
        $this->locks->expects(self::once())->method('lock')->willReturn(true);
        $this->locks->expects(self::once())->method('unlock');
        $this->engine->expects(self::once())->method('compile')->with(
            self::callback(static fn (string $css): bool => str_contains($css, '@import "/shell/view/adminhtml/tailwind/host.css";')
                && str_contains($css, '@import "/vendor/view/adminhtml/tailwind/module.css";')
                && str_contains($css, '@source "/shell/view/adminhtml/layout/**/*.xml";')
                && str_contains($css, '@source "/vendor/view/adminhtml/templates/**/*.{phtml,xml}";')
                && str_contains($css, '@source "/vendor/view/adminhtml/web/js";')
                && strpos($css, 'host.css') < strpos($css, 'module.css')),
            '/shell/view/adminhtml/tailwind',
            '/var/cache'
        )->willReturn('.p{padding:1rem}');
        $this->aggregate->expects(self::once())->method('publish')
            ->with('fp', '.p{padding:1rem}', '.p{padding:1.6rem}', 'Hyva/admin')->willReturn('/static/native.css');
        $this->state->expects(self::once())->method('clear');

        self::assertSame('/static/native.css', $this->builder()->build());
    }

    public function testEnsureDoesNothingWhenTheStylesheetIsCurrent(): void
    {
        $this->aggregate->method('getValidPath')->willReturn('_cache/admin/x/native.css');
        $this->engine->expects(self::never())->method('compile');
        $this->locks->expects(self::never())->method('lock');

        $this->builder()->ensure();
    }

    public function testEnsureRepeatsARecentFailureWithoutCompiling(): void
    {
        $this->state->method('getFailure')->willReturn(['fingerprint' => 'fp', 'message' => 'Broken @apply', 'time' => time()]);
        $this->state->method('canRetry')->willReturn(false);
        $this->engine->expects(self::never())->method('compile');

        $this->expectExceptionMessage('Broken @apply');
        $this->builder()->ensure();
    }

    public function testEnsureSkipsTheBuildAnotherRequestFinished(): void
    {
        $this->aggregate->method('getValidPath')->willReturnOnConsecutiveCalls(null, '_cache/admin/x/native.css');
        $this->locks->method('lock')->willReturn(true);
        $this->engine->expects(self::never())->method('compile');

        $this->builder()->ensure();
    }

    public function testEnsureRepeatsAFailureRecordedWhileWaitingForTheLock(): void
    {
        $this->state->method('getFailure')->willReturnOnConsecutiveCalls(
            null,
            ['fingerprint' => 'fp', 'message' => 'Broken @apply', 'time' => time()]
        );
        $this->state->method('canRetry')->willReturn(false);
        $this->locks->method('lock')->willReturn(true);
        $this->locks->expects(self::once())->method('unlock');
        $this->engine->expects(self::never())->method('compile');

        $this->expectExceptionMessage('Broken @apply');
        $this->builder()->ensure();
    }

    public function testEnsureWaitsBrieflyAndReportsTheBuildInProgress(): void
    {
        $this->locks->expects(self::once())->method('lock')
            ->with(self::anything(), self::lessThanOrEqual(5))->willReturn(false);
        $this->engine->expects(self::never())->method('compile');

        $this->expectException(BuildInProgressException::class);
        $this->builder()->ensure();
    }

    public function testBuildWaitsForTheBuildInProgress(): void
    {
        $this->locks->expects(self::once())->method('lock')
            ->with(self::anything(), self::greaterThan(5))->willReturn(true);
        $this->engine->method('compile')->willReturn('.a{}');
        $this->aggregate->method('publish')->willReturn('/static/native.css');

        $this->builder()->build();
    }

    public function testFailsWithoutCompilingWhenTheResultCannotBePublished(): void
    {
        $this->locks->method('lock')->willReturn(true);
        $this->aggregate->method('assertPublishable')
            ->willThrowException(new FileSystemException(__('Deploy static content before publishing production admin styles.')));
        $this->engine->expects(self::never())->method('compile');
        $this->state->expects(self::once())->method('recordFailure')
            ->with('Hyva/admin', 'fp', 'Deploy static content before publishing production admin styles.');

        $this->expectException(FileSystemException::class);
        $this->builder()->build();
    }

    public function testRecordsFailuresAndReleasesTheLock(): void
    {
        $this->locks->method('lock')->willReturn(true);
        $this->locks->expects(self::once())->method('unlock');
        $this->engine->method('compile')->willThrowException(new LocalizedException(__('Broken @apply')));
        $this->state->expects(self::once())->method('recordFailure')->with('Hyva/admin', 'fp', 'Broken @apply');

        $this->expectExceptionMessage('Broken @apply');
        $this->builder()->build();
    }

    public function testBuildsWithoutALockBackend(): void
    {
        $this->locks->method('lock')->willThrowException(new RuntimeException('No database'));
        $this->engine->expects(self::once())->method('compile')->willReturn('.a{}');
        $this->aggregate->method('publish')->willReturn('/static/native.css');

        self::assertSame('/static/native.css', $this->builder()->build());
    }

    public function testRefusesWhileAnotherBuildHoldsTheLock(): void
    {
        $this->locks->method('lock')->willReturn(false);
        $this->engine->expects(self::never())->method('compile');

        $this->expectException(LocalizedException::class);
        $this->builder()->build();
    }

    private function builder(): Builder
    {
        return new Builder($this->registry, $this->aggregate, $this->engine, new RemScale(), $this->state, $this->locks, new \Magento\Framework\Filesystem\Driver\File());
    }
}
