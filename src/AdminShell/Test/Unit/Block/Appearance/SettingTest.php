<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Block\Appearance;

use Hyva\AdminShell\Block\Appearance\Setting;
use Hyva\AdminShell\Block\Appearance\Tab;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Context as BlockContext;
use Magento\Framework\View\Element\Template\Context;
use PHPUnit\Framework\TestCase;

class SettingTest extends TestCase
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

    public function testSwitchDefinitionCarriesItsDefaultAndAttribute(): void
    {
        $setting = $this->setting([
            'setting' => 'vendorOrderTotals',
            'default' => 'true',
            'attribute' => 'Vendor-Order-Totals',
            'depends' => 'composer',
        ]);

        self::assertSame(
            ['name' => 'vendorOrderTotals', 'type' => 'switch', 'default' => true, 'attribute' => 'vendor-order-totals'],
            $setting->getDefinition()
        );
        self::assertSame('composer', $setting->getDepends());
        self::assertSame('hyva-admin-appearance-setting-vendor-order-totals', $setting->getControlId());
    }

    public function testChoiceDefinitionListsItsValuesAndFallsBackToTheFirst(): void
    {
        $setting = $this->setting([
            'setting' => 'rowHeight',
            'control' => 'choice',
            'default' => 'huge',
            'options' => ['short' => ['label' => 'Short', 'description' => 'More rows'], 'tall' => 'Tall'],
        ]);

        self::assertSame(
            ['name' => 'rowHeight', 'type' => 'choice', 'values' => ['short', 'tall'], 'default' => 'short'],
            $setting->getDefinition()
        );
        self::assertSame(['label' => 'Tall', 'description' => ''], $setting->getOptions()['tall']);
    }

    public function testMagentosTypeDataIsNotTheControl(): void
    {
        $setting = $this->setting(['setting' => 'vendorTotals', 'type' => Setting::class]);

        self::assertSame('', $setting->getProblem());
        self::assertSame('switch', $setting->getType());
    }

    public function testUnsafeNamesAreRejected(): void
    {
        $setting = $this->setting(['setting' => 'bad name"', 'attribute' => 'x" onclick', 'depends' => '1x', 'control' => 'other']);

        self::assertNull($setting->getDefinition());
        self::assertSame('', $setting->getAttribute());
        self::assertSame('', $setting->getDepends());
        self::assertSame('switch', $setting->getType());
        self::assertSame('', (new \ReflectionMethod($setting, '_toHtml'))->invoke($setting));
    }

    public function testReservedNamesAndMisusedBuiltInsAreProblems(): void
    {
        self::assertNotSame('', $this->setting(['setting' => 'stock'])->getProblem());
        self::assertNotSame('', $this->setting(['setting' => 'navigation'])->getProblem());
        self::assertNotSame('', $this->setting([
            'setting' => 'contrast', 'control' => 'choice', 'options' => ['a' => 'A', 'b' => 'B'],
        ])->getProblem());
        self::assertNotSame('', $this->setting(['setting' => 'vendorRows', 'control' => 'choice'])->getProblem());
        self::assertNotSame('', $this->setting(['setting' => 'vendorRows', 'control' => 'toggle'])->getProblem());
        self::assertNull($this->setting(['setting' => 'stock'])->getDefinition());
    }

    public function testBuiltInSwitchRendersButIsDefinedInAppearanceJs(): void
    {
        $setting = $this->setting(['setting' => 'switchIcons']);

        self::assertSame('', $setting->getProblem());
        self::assertTrue($setting->isBuiltIn());
        self::assertNull($setting->getDefinition());
    }

    public function testTabIdAndIconAreSafe(): void
    {
        $tab = new Tab($this->createStub(BlockContext::class), ['id' => 'Older Pages!', 'icon' => '../etc/passwd']);
        self::assertSame('older-pages', $tab->getTabId());
        self::assertSame('', $tab->getIcon());

        $tab = new Tab($this->createStub(BlockContext::class), ['icon' => 'appearance/palette']);
        self::assertSame('appearance/palette', $tab->getIcon());

        $tab = new Tab($this->createStub(BlockContext::class), ['icon' => 'Vendor_Module::orders/total']);
        self::assertSame('Vendor_Module::orders/total', $tab->getIcon());
    }

    private function setting(array $data): Setting
    {
        return new Setting($this->createStub(Context::class), $data);
    }
}
