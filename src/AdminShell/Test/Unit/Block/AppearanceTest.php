<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Block;

use Hyva\AdminFoundation\ViewModel\Icons;
use Hyva\AdminShell\Block\Appearance;
use Hyva\AdminShell\Block\Appearance\Setting;
use Hyva\AdminShell\Block\Appearance\Tab;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Context as BlockContext;
use Magento\Framework\View\Element\Template\Context;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AppearanceTest extends TestCase
{
    private ?ObjectManagerInterface $previousObjects = null;

    protected function setUp(): void
    {
        try {
            $this->previousObjects = ObjectManager::getInstance();
        } catch (\RuntimeException) {
            $this->previousObjects = null;
        }
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnCallback(fn (string $type) => $this->createStub($type));
        ObjectManager::setInstance($objects);
    }

    protected function tearDown(): void
    {
        if ($this->previousObjects !== null) {
            ObjectManager::setInstance($this->previousObjects);
        }
    }

    public function testTheFirstDeclarationOfASettingIsKeptAndTheRestAreLoggedOnce(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))->method('warning');
        $settings = [
            'first' => $this->setting(['setting' => 'vendorTotals', 'default' => true]),
            'again' => $this->setting(['setting' => 'vendorTotals']),
            'reserved' => $this->setting(['setting' => 'palette']),
            'builtin' => $this->setting(['setting' => 'composer']),
        ];
        $dialog = $this->dialog($logger, $settings);

        self::assertSame([['name' => 'vendorTotals', 'type' => 'switch', 'default' => true]], $dialog->getSettingDefinitions());
        self::assertTrue($dialog->isAcceptedSetting($settings['first']));
        self::assertFalse($dialog->isAcceptedSetting($settings['again']));
        self::assertFalse($dialog->isAcceptedSetting($settings['reserved']));
        self::assertTrue($dialog->isAcceptedSetting($settings['builtin']));
        $dialog->getSettingDefinitions();
    }

    public function testAMissingTabIconLeavesTheTabWithoutOne(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(self::stringContains('Vendor_Module::missing'));
        $dialog = $this->dialog($logger, []);
        $icons = $this->createStub(Icons::class);
        $icons->method('renderHtml')->willThrowException(new \RuntimeException('Unable to resolve the source file'));
        $tab = new Tab($this->createStub(BlockContext::class), ['icon' => 'Vendor_Module::missing']);

        self::assertSame('', $dialog->getTabIconHtml($tab, $icons, 'size-4'));
        self::assertSame('', $dialog->getTabIconHtml(new Tab($this->createStub(BlockContext::class), []), $icons, 'size-4'));
    }

    /**
     * @param array<string, Setting> $settings
     */
    private function dialog(LoggerInterface $logger, array $settings): Appearance
    {
        $context = $this->createStub(Context::class);
        $context->method('getLogger')->willReturn($logger);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getChildNames')->willReturnCallback(
            static fn (string $name): array => $name === 'hyva.admin.appearance' ? array_keys($settings) : []
        );
        $layout->method('getBlock')->willReturnCallback(static fn (string $name) => $settings[$name] ?? false);
        $dialog = new Appearance($context, $this->createStub(Session::class));
        $dialog->setNameInLayout('hyva.admin.appearance');
        $dialog->setLayout($layout);
        foreach ($settings as $name => $setting) {
            $setting->setNameInLayout($name);
        }

        return $dialog;
    }

    private function setting(array $data): Setting
    {
        return new Setting($this->createStub(Context::class), $data);
    }
}
