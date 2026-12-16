<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Observer;

use Hyva\AdminCompatibility\Model\Routing\ConfigurationPage;
use Hyva\AdminCompatibility\Model\Routing\LegacyFrame;
use Hyva\AdminCompatibility\Observer\AddConfigurationLayout;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Model\Layout\Merge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AddConfigurationLayoutTest extends TestCase
{
    public static function pages(): array
    {
        $action = ConfigurationPage::EDIT_ACTION;
        return [
            'native section' => [true, false, ['default', $action], ['default', $action, 'hyva_admin_configuration']],
            'framed section' => [false, true, ['default', $action], ['default', $action, 'hyva_admin_configuration_frame']],
            'denied on the native theme' => [true, false, ['default', 'adminhtml_denied'], ['default', 'adminhtml_denied']],
            'denied in a frame' => [false, true, ['default', 'adminhtml_denied'], ['default', 'adminhtml_denied']],
        ];
    }

    /** @dataProvider pages */
    #[DataProvider('pages')]
    public function testConfigurationHandles(bool $native, bool $frame, array $handles, array $expected): void
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getFullPath')->willReturn($native ? SelectTheme::SHELL_THEME : 'adminhtml/Magento/backend');
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name) => $frame && $name === LegacyFrame::PARAM ? '1' : null
        );
        $currentTheme = $this->createStub(CurrentTheme::class);
        $currentTheme->method('isSwitchedOn')->willReturn(true);
        $update = $this->getMockBuilder(Merge::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $update->addHandle($handles);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);

        (new AddConfigurationLayout($design, new ResetTheme(), $request, $currentTheme))
            ->execute(new Observer(['full_action_name' => ConfigurationPage::EDIT_ACTION, 'layout' => $layout]));

        self::assertSame($expected, $update->getHandles());
    }
}
