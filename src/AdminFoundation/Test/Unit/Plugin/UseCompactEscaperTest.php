<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Plugin;

use Hyva\AdminFoundation\Model\View\CompactEscaper;
use Hyva\AdminFoundation\Plugin\UseCompactEscaper;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\View\Element\BlockInterface;
use Magento\Framework\View\TemplateEngine\Php;
use PHPUnit\Framework\TestCase;

class UseCompactEscaperTest extends TestCase
{
    public function testOnlyTemplatesOfOptedInModulesOnHyvaPagesGetTheCompactEscaper(): void
    {
        $escaper = $this->createStub(CompactEscaper::class);
        $block = $this->createStub(BlockInterface::class);
        $engine = $this->createStub(Php::class);
        $hyva = true;
        $theme = $this->createStub(CurrentTheme::class);
        $theme->method('isHyva')->willReturnCallback(static function () use (&$hyva): bool {
            return $hyva;
        });
        $components = $this->createStub(ComponentRegistrarInterface::class);
        $components->method('getPath')->willReturnMap([
            ['module', 'Vendor_In', '/app/code/Vendor/In'],
            ['module', 'Vendor_Missing', null],
        ]);
        $plugin = new UseCompactEscaper($escaper, $theme, $components, ['Vendor_In', 'Vendor_Missing', 'off' => null]);
        $own = '/app/code/Vendor/In/view/adminhtml/templates/a.phtml';

        self::assertSame(
            [$block, $own, ['x' => 1, 'escaper' => $escaper]],
            $plugin->beforeRender($engine, $block, $own, ['x' => 1])
        );
        self::assertNull($plugin->beforeRender($engine, $block, '/app/code/Vendor/Inner/view/a.phtml'));
        self::assertNull($plugin->beforeRender($engine, $block, $own, ['escaper' => 'assigned']));
        $hyva = false;
        self::assertNull($plugin->beforeRender($engine, $block, $own));
    }
}
