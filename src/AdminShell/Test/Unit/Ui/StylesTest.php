<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Ui;

use Hyva\AdminFoundation\ViewModel\Styles as Stylesheet;
use Hyva\AdminShell\Model\Styles\Catalog;
use Hyva\AdminShell\Model\Styles\ConstantRecipes;
use Hyva\AdminShell\Model\Styles\LayoutStyles;
use Hyva\AdminShell\Test\Unit\Ui\Fixture\SampleClasses;
use Hyva\AdminShell\Ui\ControlClasses;
use Hyva\AdminShell\Ui\Styles;
use InvalidArgumentException;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\State;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\File\CollectorInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Model\Layout\Merge;
use Magento\Framework\App\Cache\Type\Layout as LayoutCache;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use SimpleXMLElement;

#[AllowMockObjectsWithoutExpectations]
class StylesTest extends TestCase
{
    /** @var list<string> */
    private array $warnings = [];

    public function testNamesEveryStringConstantOfEachHolder(): void
    {
        $catalog = $this->catalog();
        $entries = $catalog->entries();

        $this->assertSame(SampleClasses::CARD, $entries['sample.card']['default']);
        $this->assertTrue($entries['sample.card']['public']);
        $this->assertFalse($entries['sample.base']['public'], 'A private constant is a part.');
        $this->assertSame('grid gap-4', $entries['sample.b']['default']);
        $this->assertArrayNotHasKey('sample.sizes', $entries, 'Arrays are not styles.');
        $this->assertArrayNotHasKey('sample.icon', $entries, 'A constant tagged @not-a-style is not a style.');
        $this->assertSame('control.panel', $catalog->canonical('panel'));
        $this->assertNull($catalog->canonical('nope'));
        // A constant of another holder is a part by name; a literal stays text.
        $this->assertSame([['sample.base'], ' ', ['sample.part'], ' text-ink'], $entries['sample.card']['parts']);
        $this->assertSame([['control.help-error'], ' mt-1'], $entries['sample.error']['parts']);
        $this->assertSame([['control.help']], $entries['sample.hint']['parts']);
    }

    public function testWithoutOverridesEveryStyleIsItsConstant(): void
    {
        $styles = $this->styles([]);
        foreach ([ControlClasses::class => 'control', SampleClasses::class => 'sample'] as $class => $prefix) {
            foreach ((new ReflectionClass($class))->getReflectionConstants() as $constant) {
                if (is_string($constant->getValue())
                    && !str_contains((string) $constant->getDocComment(), Catalog::NOT_A_STYLE)
                ) {
                    $this->assertSame(
                        $constant->getValue(),
                        $styles->get($prefix . '.' . Catalog::kebab($constant->getName())),
                        $constant->getName()
                    );
                }
            }
        }
        foreach (['small', 'default', 'large', 'xl', 'unknown'] as $size) {
            foreach (['secondary', 'primary', 'quiet', 'menu', 'tinted', 'destructive', 'unknown'] as $variant) {
                foreach ([false, true] as $icon) {
                    $this->assertSame(
                        ControlClasses::button($size, $variant, $icon),
                        $styles->button($size, $variant, $icon),
                        "button($size, $variant, " . var_export($icon, true) . ')'
                    );
                }
            }
        }
    }

    public function testAStringReplacesAndAnArrayAddsOrRemoves(): void
    {
        $styles = $this->styles([
            ['name' => 'panel', 'set' => 'rounded-none border-2 p-6'],
            ['name' => 'sample.part', 'remove' => ['p-5'], 'add' => ['p-8', 'bg-subtle']],
            ['name' => 'sample.quoted', 'remove' => ['gap-*']],
        ]);

        $this->assertSame('rounded-none border-2 p-6', $styles->get('panel'));
        $this->assertSame('rounded-none border-2 p-6', $styles->get('control.panel'));
        $this->assertSame('bg-subtle p-8', $styles->get('sample.part'));
        $this->assertSame('flex', $styles->get('sample.quoted'));
    }

    public function testAnOverriddenPartReachesTheStylesBuiltFromIt(): void
    {
        $styles = $this->styles([
            ['name' => 'sample.base', 'set' => 'rounded-none'],
            ['name' => 'sample.card', 'add' => ['shadow-lg']],
            ['name' => 'button.primary', 'set' => 'bg-black text-white'],
            ['name' => 'control.help-error', 'set' => 'text-red-700'],
            ['name' => 'control.help', 'add' => ['italic']],
        ]);

        $this->assertSame('rounded-none bg-subtle p-5 text-ink shadow-lg', $styles->get('sample.card'));
        $this->assertSame('text-red-700 mt-1', $styles->get('sample.error'));
        $this->assertSame(ControlClasses::HELP . ' italic', $styles->get('sample.hint'), 'A lone reference follows.');
        $this->assertStringEndsWith(' px-4 bg-black text-white', $styles->get('control.primary-button'));
        $this->assertStringContainsString(' bg-black text-white', $styles->button('small', 'primary'));
        $this->assertSame(ControlClasses::button('small'), $styles->button('small'), 'Other variants keep theirs.');
        $this->assertSame(ControlClasses::BUTTON, $styles->get('control.button'));
    }

    public function testButtonSizeAndPaddingAreParts(): void
    {
        $styles = $this->styles([
            ['name' => 'button.size.small', 'set' => 'h-8 text-small'],
            ['name' => 'control.button-padding', 'set' => 'px-6'],
        ]);

        $this->assertStringContainsString(' h-8 text-small ', $styles->button('small', 'primary'));
        $this->assertStringEndsWith(' px-6', $styles->button());
        $this->assertStringContainsString(' px-6 ', $styles->get('control.primary-button'));
    }

    public function testLaterOperationsApplyInOrderAndNullResets(): void
    {
        $styles = $this->styles([
            ['name' => 'panel', 'set' => 'p-1'],
            ['name' => 'panel', 'add' => ['ring-2']],
            ['name' => 'sample.part', 'set' => 'p-0'],
            ['name' => 'sample.part', 'reset' => true],
            ['name' => 'nope', 'set' => 'p-2'],
        ]);

        $this->assertSame('p-1 ring-2', $styles->get('panel'));
        $this->assertSame(SampleClasses::PART, $styles->get('sample.part'));
        $this->assertSame(['nope'], $styles->unknownOverrides());
        $this->assertNotEmpty(array_filter($this->warnings, static fn ($message) => str_contains($message, 'nope')));
    }

    public function testAnUnknownNameThrowsInDeveloperModeOnly(): void
    {
        $this->assertSame('', $this->styles([], State::MODE_PRODUCTION)->get('section-frame.nope'));
        $this->assertNotEmpty($this->warnings);

        $this->expectException(InvalidArgumentException::class);
        $this->styles([], State::MODE_DEVELOPER)->get('section-frame.nope');
    }

    public function testAHolderRegisteredTwiceIsRefused(): void
    {
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturn(false);
        $catalog = new Catalog(
            $cache,
            $this->state(State::MODE_PRODUCTION),
            new ConstantRecipes(),
            ['control' => ControlClasses::class, 'controls' => ControlClasses::class]
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('registered twice, as "control" and "controls"');
        $catalog->entries();
    }

    public function testLayoutItemsBecomeOperationsInDocumentOrder(): void
    {
        $xml = simplexml_load_string(<<<'XML'
            <layout xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
                <body>
                    <block name="hyva.admin.styles"><arguments><argument name="styles" xsi:type="array"/></arguments></block>
                    <referenceBlock name="hyva.admin.other"><arguments><argument name="styles" xsi:type="array">
                        <item name="panel" xsi:type="string">ignored</item>
                    </argument></arguments></referenceBlock>
                    <referenceBlock name="hyva.admin.styles"><arguments><argument name="styles" xsi:type="array">
                        <item name="panel" xsi:type="string">
                            rounded-none   p-6
                        </item>
                        <item name="button.primary" xsi:type="array">
                            <item name="remove" xsi:type="string">bg-action</item>
                            <item name="add" xsi:type="string">bg-black text-white</item>
                        </item>
                    </argument></arguments></referenceBlock>
                    <referenceBlock name="hyva.admin.styles"><arguments><argument name="styles" xsi:type="array">
                        <item name="panel" xsi:type="null"/>
                    </argument></arguments></referenceBlock>
                </body>
            </layout>
            XML);
        $layoutStyles = new LayoutStyles(
            $this->createStub(ProcessorFactory::class),
            $this->createStub(LayoutCache::class),
            $this->logger()
        );

        $this->assertSame([
            ['name' => 'panel', 'set' => 'rounded-none p-6'],
            ['name' => 'button.primary', 'remove' => ['bg-action'], 'add' => ['bg-black', 'text-white']],
            ['name' => 'panel', 'reset' => true],
        ], $layoutStyles->parse($xml));
    }

    public function testTheStylesHandleIsMergedWithTheAdminLayoutResetInEveryArea(): void
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getArea')->willReturn('adminhtml');
        $theme->method('getId')->willReturn('8');
        $layoutFiles = $this->createStub(CollectorInterface::class);
        $pageLayoutFiles = $this->createStub(CollectorInterface::class);
        $processor = $this->createMock(Merge::class);
        $processor->method('load')->willReturnSelf();
        $processor->method('asSimplexml')->willReturn(new SimpleXMLElement('<layout/>'));
        $processors = $this->createMock(ProcessorFactory::class);
        // The console has no admin-area DI: without these sources the shared layout cache would miss the reset.
        $processors->expects($this->once())->method('create')->with([
            'theme' => $theme,
            'fileSource' => $layoutFiles,
            'pageLayoutFileSource' => $pageLayoutFiles,
        ])->willReturn($processor);
        $cache = $this->createStub(LayoutCache::class);
        $cache->method('load')->willReturn(false);

        $layoutStyles = new LayoutStyles($processors, $cache, $this->logger(), $layoutFiles, $pageLayoutFiles);

        $this->assertSame([], $layoutStyles->operations($theme));
    }

    private function styles(array $operations, string $mode = State::MODE_DEVELOPER): Styles
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getId')->willReturn('8');
        $themes = $this->createStub(ThemeProviderInterface::class);
        $themes->method('getThemeByFullPath')->willReturn($theme);
        $stylesheet = $this->createStub(Stylesheet::class);
        $stylesheet->method('getThemeCode')->willReturn('Hyva/admin');
        $layoutStyles = $this->createStub(LayoutStyles::class);
        $layoutStyles->method('operations')->willReturn($operations);

        return new Styles($this->catalog(), $layoutStyles, $themes, $stylesheet, $this->state($mode), $this->logger());
    }

    private function catalog(): Catalog
    {
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturn(false);

        return new Catalog(
            $cache,
            $this->state(State::MODE_PRODUCTION),
            new ConstantRecipes(),
            ['control' => ControlClasses::class, 'sample' => SampleClasses::class],
            [
                'panel' => 'control.panel',
                'button.primary' => 'control.primary',
                'button.size.small' => 'control.button-size-small'
            ]
        );
    }

    private function state(string $mode): State
    {
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn($mode);

        return $state;
    }

    private function logger(): LoggerInterface
    {
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function ($message): void {
            $this->warnings[] = (string) $message;
        });

        return $logger;
    }
}
