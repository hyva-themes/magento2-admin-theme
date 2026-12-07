<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Ui;

use Hyva\AdminCompatibility\Model\Form\Compatibility;
use Hyva\AdminCompatibility\Model\Ui\JsOverrides;
use Hyva\AdminCompatibility\Model\Ui\RequireJsSource;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Filesystem\Driver\File as Driver;
use Magento\Framework\RequireJs\Config\File\Collector\Aggregated;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\File;
use Magento\Framework\View\FileSystem;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class JsOverridesTest extends TestCase
{
    private const ABSTRACT = 'Magento_Ui/js/form/element/abstract';
    private const RULES = "return {\n    'required-entry': [\n fn, ''],\n    'validate-number': [\n fn, '']\n};";

    public function testAnUnknownMixinOnAStockFieldKeepsTheFormOnMagento(): void
    {
        $conflicts = $this->conflicts(['Vendor_A' => [self::ABSTRACT => 'Vendor_A/js/trim-mixin']]);
        self::assertSame(
            [['code' => 'form-javascript-mixin', 'target' => self::ABSTRACT, 'source' => 'Vendor_A/js/trim-mixin']],
            $conflicts
        );
    }

    public function testACompanionCanDeclareAMixinCompatible(): void
    {
        self::assertSame([], $this->conflicts(
            ['Vendor_A' => [self::ABSTRACT => 'Vendor_A/js/trim-mixin']],
            ['Vendor_A/js/trim-mixin' => true]
        ));
    }

    public function testValidatorMixinsOnlyMatterWhenTheyChangeStockRules(): void
    {
        $sources = [
            'Vendor_A::js/new-rule.js' => "return function (v) { v.addRule('vendor-code', fn, ''); return v; };",
            'Vendor_B::js/override.js' => "return function (v) { v.addRule('required-entry', fn, ''); return v; };",
        ];
        self::assertSame([], $this->conflicts(['Vendor_A' => [JsOverrides::VALIDATOR => 'Vendor_A/js/new-rule']], [], $sources));
        self::assertSame(
            [['code' => 'form-javascript-mixin', 'target' => JsOverrides::VALIDATOR, 'source' => 'Vendor_B/js/override']],
            $this->conflicts(['Vendor_B' => [JsOverrides::VALIDATOR => 'Vendor_B/js/override']], [], $sources)
        );
    }

    public function testOnlyModulesTheFormUsesAreChecked(): void
    {
        $mixins = ['Vendor_A' => ['Vendor_Widget/js/picker' => 'Vendor_A/js/picker-mixin', 'Magento_Ui/js/grid/listing' => 'Vendor_A/js/grid-mixin']];
        self::assertSame([], $this->conflicts($mixins));
        self::assertSame(
            [['code' => 'form-javascript-mixin', 'target' => 'Vendor_Widget/js/picker', 'source' => 'Vendor_A/js/picker-mixin']],
            $this->conflicts($mixins, [], [], 'Vendor_Widget/js/picker')
        );
    }

    public function testModulesWithoutAFormAreCheckedOnTheirOwn(): void
    {
        $step = 'Magento_ConfigurableProduct/js/variations/steps/bulk';
        $mixins = ['Vendor_A' => [$step => 'Vendor_A/js/bulk-mixin']];
        self::assertSame(
            [['code' => 'form-javascript-mixin', 'target' => $step, 'source' => 'Vendor_A/js/bulk-mixin']],
            $this->conflicts($mixins, modules: [$step])
        );
        self::assertSame([], $this->conflicts($mixins, ['Vendor_A/js/bulk-mixin' => true], modules: [$step]));
        self::assertSame([], $this->conflicts($mixins, modules: ['Magento_ConfigurableProduct/js/variations/steps/summary']));
    }

    public function testAnAliasIsFollowedToTheModuleThatCanBeChanged(): void
    {
        $alias = "var config = {map: {'*': {uiElement: 'Magento_Ui/js/lib/core/element/element'}}};";
        self::assertSame([], $this->conflicts([], [], [], self::ABSTRACT, ['Magento_Ui' => $alias]));
        self::assertSame(
            [['code' => 'form-javascript-mixin', 'target' => 'Magento_Ui/js/lib/core/element/element', 'source' => 'Vendor_A/js/element-mixin']],
            $this->conflicts(
                ['Vendor_A' => ['Magento_Ui/js/lib/core/element/element' => 'Vendor_A/js/element-mixin']],
                [],
                [],
                self::ABSTRACT,
                ['Magento_Ui' => $alias]
            )
        );
    }

    public function testAReplacedModuleOrUnreadableConfigKeepsTheFormOnMagento(): void
    {
        self::assertSame(
            [['code' => 'form-javascript-replaced', 'target' => 'uiElement', 'source' => 'Vendor_A/js/element']],
            $this->conflicts([], [], [], self::ABSTRACT, ['Vendor_A' => "var config = {map: {'*': {uiElement: 'Vendor_A/js/element'}}};"])
        );
        self::assertSame(
            [['code' => 'form-javascript-replaced', 'target' => self::ABSTRACT, 'source' => 'Vendor_A/js/abstract']],
            $this->conflicts([], [], [], self::ABSTRACT, ['Vendor_A' => "var config = {map: {'*': {'" . self::ABSTRACT . "': 'Vendor_A/js/abstract'}}};"])
        );
        self::assertSame(
            [['code' => 'form-javascript-config-unreadable', 'source' => 'Vendor_A']],
            $this->conflicts([], [], [], self::ABSTRACT, ['Vendor_A' => 'var config = {config: {mixins: load()}};'])
        );
    }

    private function conflicts(
        array $mixins,
        array $compatible = [],
        array $sources = [],
        string $component = self::ABSTRACT,
        array $configs = [],
        ?array $modules = null
    ): array {
        foreach ($mixins as $module => $targets) {
            $entries = [];
            foreach ($targets as $target => $mixin) {
                $entries[] = "'$target': {'$mixin': true}";
            }
            $configs[$module] = 'var config = {config: {mixins: {' . implode(',', $entries) . '}}};';
        }
        $files = [];
        foreach (array_keys($configs) as $module) {
            $file = $this->createStub(File::class);
            $file->method('getFilename')->willReturn($module);
            $file->method('getModule')->willReturn($module);
            $files[] = $file;
        }
        $collector = $this->createStub(Aggregated::class);
        $collector->method('getFiles')->willReturn($files);
        $sources += ['Magento_Ui::js/lib/validation/rules.js' => self::RULES];
        $view = $this->createStub(FileSystem::class);
        $view->method('getStaticFileName')->willReturnCallback(static fn (string $id) => isset($sources[$id]) ? $id : false);
        $driver = $this->createStub(Driver::class);
        $driver->method('fileGetContents')->willReturnCallback(static fn (string $path) => $configs[$path] ?? $sources[$path]);
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getFullPath')->willReturn('adminhtml/Hyva/admin');

        $context = $this->createStub(ContextInterface::class);
        $field = new Field($context, $this->createStub(UiComponentFactory::class), [], [
            'name' => 'reference', 'config' => ['component' => $component, 'formElement' => 'input'],
        ]);
        $form = new Fieldset($context, ['general' => new Fieldset($context, ['reference' => $field], ['name' => 'general'])]);

        $overrides = new JsOverrides(
            $collector,
            new RequireJsSource(),
            new Compatibility([], $compatible),
            $this->createStub(CacheInterface::class),
            new Json(),
            $this->createStub(DesignInterface::class),
            $view,
            $driver
        );

        return $modules === null ? $overrides->conflicts($form, $theme) : $overrides->moduleConflicts($modules, $theme);
    }
}
