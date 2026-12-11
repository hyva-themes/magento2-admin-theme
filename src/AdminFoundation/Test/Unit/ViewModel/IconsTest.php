<?php

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\ViewModel;

use Hyva\AdminFoundation\ViewModel\Icons;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\View\Asset\File;
use Magento\Framework\View\Asset\File\FallbackContext;
use Magento\Framework\View\Asset\File\NotFoundException;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class IconsTest extends TestCase
{
    private const SVGS = [
        'Hyva_AdminFoundation::svg/plus.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
            . '<path d="M5 12h14"/></svg>',
        'Hyva_AdminFoundation::svg/fade.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
            . '<defs><linearGradient id="g"/></defs><use href="#g"/><path fill="url(#g)" d="M0 0h1"/></svg>',
        'Hyva_AdminFoundation::svg/indented.svg' => "<svg xmlns=\"http://www.w3.org/2000/svg\">\n    <path d=\"M0 0\"/>\n"
            . "    <path d=\"M1 1\"/>\n</svg>\n",
        'Hyva_AdminFoundation::svg/label.svg' => "<svg xmlns=\"http://www.w3.org/2000/svg\">\n    <text><tspan>A</tspan>"
            . " <tspan>B</tspan></text>\n</svg>",
    ];

    private Repository&MockObject $assets;
    private DesignInterface&Stub $design;
    private State&Stub $state;
    private LoggerInterface&MockObject $logger;
    private FileDriver&MockObject $files;
    private ThemeInterface $theme;

    protected function setUp(): void
    {
        $this->theme = $this->createStub(ThemeInterface::class);
        $this->design = $this->createStub(DesignInterface::class);
        $this->design->method('getDesignTheme')->willReturnCallback(fn () => $this->theme);
        $this->design->method('getArea')->willReturn('adminhtml');
        $this->design->method('getLocale')->willReturn('en_US');
        $this->state = $this->createStub(State::class);
        $this->state->method('getMode')->willReturn(State::MODE_PRODUCTION);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->files = $this->createMock(FileDriver::class);
        $this->files->method('fileGetContents')->willReturnCallback(static fn (string $id): string => self::SVGS[$id]);

        $this->assets = $this->createMock(Repository::class);
        $this->assets->method('createAsset')->willReturnCallback(function (string $id): File {
            $asset = $this->createStub(File::class);
            $asset->method('getPath')->willReturn('adminhtml/Magento/backend/en_US/' . $id);
            if (isset(self::SVGS[$id])) {
                $asset->method('getSourceFile')->willReturn($id);
            } else {
                $asset->method('getSourceFile')->willThrowException(new NotFoundException('missing'));
            }
            $asset->method('getContent')->willThrowException(new \LogicException('The retrying read must not run.'));

            return $asset;
        });
        $context = $this->createStub(FallbackContext::class);
        $context->method('getPath')->willReturn('adminhtml/Magento/backend/en_US');
        $this->assets->method('getStaticViewFileContext')->willReturn($context);
    }

    private function icons(): Icons
    {
        return new Icons($this->assets, $this->design, $this->state, $this->logger, $this->files);
    }

    public function testUnknownIconRendersNothingAndIsLoggedOnceOutsideDeveloperMode(): void
    {
        $this->logger->expects(self::once())->method('warning')->with(self::stringContains('"nope/typo"'));
        $this->assets->expects(self::once())->method('createAsset');
        $icons = $this->icons();

        self::assertSame('', $icons->renderHtml('nope/typo'));
        self::assertSame('', $icons->renderHtml('nope/typo', 'size-4'));
    }

    public function testUnknownIconThrowsInDeveloperModeNamingTheIconAndPath(): void
    {
        $this->state = $this->createStub(State::class);
        $this->state->method('getMode')->willReturn(State::MODE_DEVELOPER);
        $this->logger->expects(self::never())->method('warning');

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage(
            'Admin icon "Vendor_Module::nope" not found: no file resolves for '
            . '"adminhtml/Magento/backend/en_US/Vendor_Module::svg/nope.svg".'
        );
        $this->icons()->renderHtml('Vendor_Module::nope');
    }

    public function testIconFileIsReadOnceAndTheDesignContextResolvedOncePerTheme(): void
    {
        $this->files->expects(self::once())->method('fileGetContents');
        $this->assets->expects(self::exactly(2))->method('getStaticViewFileContext');
        $icons = $this->icons();

        $first = $icons->renderHtml('plus', 'size-4', ['aria-hidden' => true]);
        self::assertSame(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="size-4" aria-hidden="true">'
            . '<path d="M5 12h14"/></svg>',
            $first
        );
        self::assertSame($first, $icons->plusHtml('size-4', ['aria-hidden' => true]));
        self::assertStringContainsString('class="size-5"', $icons->renderHtml('plus', 'size-5'));

        $this->theme = $this->createStub(ThemeInterface::class);
        $icons->renderHtml('plus');
    }

    public function testIconsWithIdsGetUniqueIdsPerRender(): void
    {
        $icons = $this->icons();
        $ids = [];
        foreach ([1, 2] as $ignored) {
            $html = $icons->renderHtml('fade');
            self::assertSame(1, preg_match('/id="(g-[0-9a-f]{8})"/', $html, $match));
            self::assertStringContainsString('href="#' . $match[1] . '"', $html);
            self::assertStringContainsString('fill="url(#' . $match[1] . ')"', $html);
            $ids[] = $match[1];
        }
        self::assertNotSame($ids[0], $ids[1]);
    }

    public function testIndentationBetweenElementsIsDroppedUnlessTheIconHasText(): void
    {
        $icons = $this->icons();

        self::assertSame(
            '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/><path d="M1 1"/></svg>',
            $icons->renderHtml('indented')
        );
        self::assertStringContainsString('<tspan>A</tspan> <tspan>B</tspan>', $icons->renderHtml('label'));
    }

    public function testResetForgetsMissesSoTheNextRequestLooksAgain(): void
    {
        $this->logger->expects(self::exactly(2))->method('warning');
        $icons = $this->icons();
        $icons->renderHtml('nope/typo');
        $icons->_resetState();
        $icons->renderHtml('nope/typo');
    }
}
