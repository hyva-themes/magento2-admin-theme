<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Controller\Adminhtml\Build;

use Hyva\AdminFoundation\Controller\Adminhtml\Build\Index;
use Hyva\AdminFoundation\Model\Style\Aggregate;
use Hyva\AdminFoundation\Model\Style\BuildInProgressException;
use Hyva\AdminFoundation\Model\Style\Builder;
use Hyva\AdminFoundation\Model\Style\ThemeSources;
use Hyva\AdminFoundation\ViewModel\Styles;
use InvalidArgumentException;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class IndexTest extends TestCase
{
    private const DETAIL = 'Admin styles could not be built: mkdir(): Permission denied /var/www/pub/static/_cache/admin';

    private Builder&MockObject $builder;
    private ThemeSources&MockObject $themeSources;
    private Styles&MockObject $styles;
    private LoggerInterface&MockObject $logger;
    private int $status = 200;
    private array $data = [];

    protected function setUp(): void
    {
        $this->builder = $this->createMock(Builder::class);
        $this->themeSources = $this->createMock(ThemeSources::class);
        $this->styles = $this->createMock(Styles::class);
        $this->styles->method('getUrlForPath')->willReturnCallback(static fn (string $path): string => 'https://example.test/static/' . $path);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public static function invalidThemes(): array
    {
        return [
            'array' => [['x']],
            'line break' => ["Vendor/theme\n[2026-01-01] main.CRITICAL: forged"],
            'no vendor' => ['theme'],
            'path segments' => ['Vendor/../theme'],
            'too long' => [str_repeat('a', 65) . '/theme'],
        ];
    }

    #[DataProvider('invalidThemes')]
    public function testRejectsAnInvalidThemeWithoutLogging(mixed $theme): void
    {
        $this->builder->expects(self::never())->method('ensure');
        $this->themeSources->expects(self::never())->method('getEntries');
        $this->logger->expects(self::never())->method(self::anything());

        $this->execute(['theme' => $theme]);

        self::assertSame(400, $this->status);
        self::assertArrayHasKey('error', $this->data);
    }

    public function testRejectsAThemeThatIsNotAChildOfTheBaseTheme(): void
    {
        $this->themeSources->method('getEntries')->willThrowException(new InvalidArgumentException('Expected a child'));
        $this->builder->expects(self::never())->method('ensure');
        $this->logger->expects(self::never())->method(self::anything());

        $this->execute(['theme' => 'Magento/backend']);

        self::assertSame(400, $this->status);
    }

    public function testReturnsTheStylesheetUrl(): void
    {
        $this->builder->expects(self::once())->method('ensure')->with('Vendor/child');

        $this->execute(['theme' => 'Vendor/child', 'surface' => 'compat'], '_cache/admin/a/compat-b.css');

        self::assertSame(200, $this->status);
        self::assertSame(['url' => 'https://example.test/static/_cache/admin/a/compat-b.css'], $this->data);
    }

    public function testAnswersPendingWhileAnotherRequestBuilds(): void
    {
        $this->builder->method('ensure')->willThrowException(new BuildInProgressException(__('Another request is building.')));
        $this->logger->expects(self::never())->method('error');

        $this->execute([]);

        self::assertSame(202, $this->status);
        self::assertTrue($this->data['pending']);
    }

    public static function readers(): array
    {
        return ['allowed details' => [true], 'restricted role' => [false]];
    }

    #[DataProvider('readers')]
    public function testReturnsBuildDetailsOnlyToAdminsAllowedToSeeThem(bool $details): void
    {
        $this->builder->method('ensure')->willThrowException(new LocalizedException(__('%1', self::DETAIL)));
        $this->styles->method('canSeeBuildDetails')->willReturn($details);
        $this->logger->expects(self::once())->method('error')->with(
            self::logicalNot(self::stringContains('Hyva/admin')),
            self::callback(static fn (array $context): bool => $context['theme'] === 'Hyva/admin'
                && $context['exception'] instanceof LocalizedException)
        );

        $this->execute([]);

        self::assertSame(500, $this->status);
        if ($details) {
            self::assertSame(self::DETAIL, $this->data['error']);
        } else {
            self::assertStringNotContainsString('/var/www', $this->data['error']);
            self::assertStringContainsString('hyva:admin:build', $this->data['error']);
        }
    }

    private function execute(array $params, ?string $path = null): void
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name, mixed $default = null): mixed => array_key_exists($name, $params) ? $params[$name] : $default
        );
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $aggregate = $this->createStub(Aggregate::class);
        $aggregate->method('getValidPath')->willReturn($path);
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

        (new Index($context, $this->builder, $aggregate, $this->themeSources, $this->styles, $factory, $this->logger))->execute();
    }
}
