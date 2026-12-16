<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Config\Renderer\FieldRendererInterface;
use Hyva\AdminCompatibility\Model\Config\Renderer\JsonRows;
use Hyva\AdminCompatibility\Model\Config\Renderer\PrivateFile;
use Hyva\AdminCompatibility\Model\Config\Renderer\Rows;
use Hyva\AdminCompatibility\Model\Config\RendererRegistry;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Config\Block\System\Config\Form\Field\File;
use Magento\Config\Block\System\Config\Form\Field\Image;
use Magento\Paypal\Model\System\Config\Backend\Cert;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Renderers registered by class name are built only for a field that needs them, so a renderer of a removed optional
 * module (such as UPS) cannot break the editor; renderer objects passed by third-party DI keep working.
 */
class RendererRegistryTest extends TestCase
{
    private const MISSING = 'Vendor\\Removed\\Model\\Config\\Renderer\\CarrierType';
    private const CONTROL = 'Vendor\\Module\\Model\\Config\\Renderer\\Control';

    /** @var list<string> */
    private array $built = [];

    public function testARendererThatCannotBeBuiltDoesNotBreakOtherFields(): void
    {
        $control = $this->createStub(FieldRendererInterface::class);
        $registry = $this->registry(
            [self::CONTROL => $control],
            types: ['text' => self::CONTROL, 'select' => self::CONTROL],
            paths: ['carriers/removed/type' => self::MISSING]
        );

        self::assertSame($control, $registry->resolve(['id' => 'name', 'path' => 'general/store_information']));
        self::assertSame($control, $registry->resolve(['id' => 'mode', 'path' => 'carriers/flatrate', 'type' => 'select']));
        self::assertSame([self::CONTROL, self::CONTROL], $this->built);

        // The field of the removed module is never declared on such a store; if it were, the error would not be hidden.
        $this->expectException(\ReflectionException::class);
        $registry->resolve(['id' => 'type', 'path' => 'carriers/removed', 'type' => 'select']);
    }

    public function testRendererObjectsFromThirdPartyDiStillResolve(): void
    {
        $text = $this->createStub(FieldRendererInterface::class);
        $model = $this->createStub(FieldRendererInterface::class);
        $class = $this->createStub(FieldRendererInterface::class);
        $path = $this->createStub(FieldRendererInterface::class);
        $parent = $this->createStub(FieldRendererInterface::class);
        $registry = $this->registry(
            [],
            types: ['text' => $text],
            frontendModels: ['Vendor\\Module\\Block\\Button' => $model],
            frontendClasses: ['vendor-class' => $class],
            paths: ['vendor/group/path' => $path],
            frontendModelParents: [AbstractFieldArray::class => $parent]
        );

        self::assertSame($text, $registry->resolve(['id' => 'a', 'path' => 'vendor/group']));
        self::assertSame($model, $registry->resolve(['id' => 'b', 'frontend_model' => 'Vendor\\Module\\Block\\Button']));
        self::assertSame($class, $registry->resolve(['id' => 'c', 'path' => 'vendor/group', 'frontend_class' => 'vendor-class']));
        self::assertSame($path, $registry->resolve(['id' => 'path', 'path' => 'vendor/group']));
        self::assertSame($parent, $registry->resolve(['id' => 'e', 'frontend_model' => TestFieldArray::class]));
        self::assertSame([], $this->built);
    }

    public function testEveryMapAcceptsAClassName(): void
    {
        $renderer = $this->createStub(FieldRendererInterface::class);
        $registry = $this->registry(
            [self::CONTROL => $renderer],
            frontendModels: ['Vendor\\Module\\Block\\Button' => self::CONTROL],
            frontendClasses: ['vendor-class' => self::CONTROL],
            frontendModelParents: [AbstractFieldArray::class => self::CONTROL]
        );

        self::assertSame($renderer, $registry->resolve(['id' => 'b', 'frontend_model' => 'Vendor\\Module\\Block\\Button']));
        self::assertSame($renderer, $registry->resolve(['id' => 'c', 'path' => 'vendor/group', 'frontend_class' => 'vendor-class']));
        self::assertSame($renderer, $registry->resolve(['id' => 'e', 'frontend_model' => TestFieldArray::class]));
        self::assertCount(3, $this->built);
    }

    public function testValidationRulesDoNotBuildTheFrontendClassRenderer(): void
    {
        $registry = $this->registry([], frontendClasses: ['vendor-class' => self::MISSING]);

        self::assertSame(['required-entry'], $registry->getValidationRules([
            'id' => 'c', 'path' => 'vendor/group', 'frontend_class' => 'vendor-class', 'validate' => 'required-entry',
        ]));
        self::assertSame([], $this->built);
    }

    public function testFalseEmptyAndMissingEntriesKeepTheOriginalForm(): void
    {
        $registry = $this->registry([], types: ['text' => ''], frontendModels: [
            'Vendor\\Module\\Block\\Kept' => false,
            // As before class names were accepted: an object that is not a renderer keeps the original form.
            'Vendor\\Module\\Block\\NotARenderer' => new \stdClass(),
        ]);

        self::assertNull($registry->resolve(['id' => 'a', 'frontend_model' => 'Vendor\\Module\\Block\\Kept']));
        self::assertNull($registry->resolve(['id' => 'b', 'frontend_model' => 'Vendor\\Module\\Block\\NotARenderer']));
        self::assertNull($registry->resolve(['id' => 'c', 'path' => 'vendor/group']));
        self::assertNull($registry->resolve(['id' => 'd', 'path' => 'vendor/group', 'type' => 'unknown']));
        self::assertSame([], $this->built);
    }

    public function testAClassNameThatIsNotARendererFailsLoudly(): void
    {
        $registry = $this->registry([self::CONTROL => new \stdClass()], frontendModels: [
            'Vendor\\Module\\Block\\Button' => self::CONTROL,
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('frontendModels entry "Vendor\\Module\\Block\\Button" names ' . self::CONTROL);
        $registry->resolve(['id' => 'b', 'frontend_model' => 'Vendor\\Module\\Block\\Button']);
    }

    public function testAPathClassNameThatIsNotARendererFailsLoudly(): void
    {
        $registry = $this->registry([self::CONTROL => new \stdClass()], paths: ['vendor/group/path' => self::CONTROL]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('paths entry "vendor/group/path"');
        $registry->resolve(['id' => 'path', 'path' => 'vendor/group']);
    }

    public function testAnObjectEntryThatIsNotARendererStillFailsOnTheReturnType(): void
    {
        $registry = $this->registry([], paths: ['vendor/group/path' => new \stdClass()]);

        $this->expectException(\TypeError::class);
        $registry->resolve(['id' => 'path', 'path' => 'vendor/group']);
    }

    public function testThePlainFileTypeUsesTheFileControl(): void
    {
        $di = simplexml_load_file(__DIR__ . '/../../../../etc/adminhtml/di.xml');
        $types = [];
        foreach ($di->xpath('//type[@name="Hyva\\AdminCompatibility\\Model\\Config\\RendererRegistry"]'
            . '/arguments/argument[@name="types"]/item') as $item) {
            $types[(string) $item['name']] = (string) $item;
        }

        self::assertSame(PrivateFile::class, $types['file'] ?? null);
        self::assertSame(PrivateFile::class, $types['paypal_certificate'] ?? null);
    }

    public function testAFileFieldMayNameItsUploadFolderAndBaseUrl(): void
    {
        $file = $this->createStub(FieldRendererInterface::class);
        $image = $this->createStub(FieldRendererInterface::class);
        $text = $this->createStub(FieldRendererInterface::class);
        $field = ['id' => 'allcustomfont', 'path' => 'sales_pdf/all', 'type' => 'file',
            'backend_model' => \Magento\Config\Model\Config\Backend\File::class];
        $registry = $this->registry([], types: ['file' => $file, 'image' => $image, 'text' => $text]);

        self::assertSame($file, $registry->resolve($field));
        self::assertSame($file, $registry->resolve($field + ['upload_dir' => ['value' => 'fonts', 'config' => 'var']]));
        self::assertSame($file, $registry->resolve($field + [
            'upload_dir' => ['value' => 'fonts'], 'base_url' => ['value' => 'fonts', 'type' => 'media'],
        ]));
        self::assertSame($image, $registry->resolve(['id' => 'logo', 'path' => 'design/header', 'type' => 'image',
            'upload_dir' => ['value' => 'logo'], 'base_url' => ['value' => 'logo', 'type' => 'media']]));
    }

    public function testOtherMetadataOnAFileFieldIsStillRejected(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::exactly(2))->method('record')->willReturnCallback(
            function (string $code, array $context): void {
                self::assertSame('config-unsupported-field-metadata', $code);
                self::assertContains($context['metadata'], ['vendor_option', 'upload_dir']);
            }
        );
        $file = $this->createStub(FieldRendererInterface::class);
        $registry = $this->registry([], $diagnostics, types: ['file' => $file, 'text' => $file]);

        self::assertNull($registry->resolve([
            'id' => 'font', 'path' => 'vendor/group', 'type' => 'file', 'upload_dir' => 'fonts', 'vendor_option' => '1',
        ]));
        // The upload keys stay limited to file and image fields.
        self::assertNull($registry->resolve(['id' => 'name', 'path' => 'vendor/group', 'upload_dir' => 'fonts']));
    }

    public function testPaypalsSharedCertificateKeepsItsOwnType(): void
    {
        $file = $this->createStub(FieldRendererInterface::class);
        $certificate = $this->createStub(FieldRendererInterface::class);
        $registry = $this->registry([], types: ['file' => $file, 'paypal_certificate' => $certificate]);
        $field = [
            'id' => 'api_cert',
            'path' => 'paypal_group_all_in_one/express_checkout/express_checkout_required_express_checkout',
            'type' => 'file', 'config_path' => 'paypal/wpp/api_cert', 'backend_model' => Cert::class, 'shared' => '1',
        ];

        self::assertSame($certificate, $registry->resolve($field));
        // Outside the shared credentials, `shared` is still metadata the translator does not read.
        self::assertNull($registry->resolve(['path' => 'vendor/group'] + $field));
    }

    public function testTheFileControlKeepsItsGuards(): void
    {
        $renderer = new PrivateFile();
        $form = $this->createStub(PreparedForm::class);
        $file = $this->createStub(File::class);
        $field = ['name' => 'groups[all][fields][allcustomfont][value]', 'value' => 'font.ttf', 'validation' => []];

        self::assertSame('privateFile', $renderer->translate($file, $form, $field)['controlBlock']);
        self::assertSame('privateFile', $renderer->translate($file, $form, ['value' => null] + $field)['controlBlock']);
        self::assertNull($renderer->translate($file, $form, ['validation' => ['required-entry']] + $field));
        self::assertNull($renderer->translate($file, $form, ['value' => ['font.ttf']] + $field));
        self::assertNull($renderer->translate($this->createStub(Image::class), $form, $field));
    }

    public function testMagentosSelectIdentifierAndIpv4RulesAreSupported(): void
    {
        foreach (['validate-select', 'validate-identifier', 'ipv4'] as $rule) {
            self::assertTrue(RendererRegistry::isSupportedRule($rule), $rule);
        }
        self::assertFalse(RendererRegistry::isSupportedRule('ipv6'));
        self::assertFalse(RendererRegistry::isSupportedRule('validate-vendor-rule'));

        $control = $this->createStub(FieldRendererInterface::class);
        $registry = $this->registry([], types: ['text' => $control, 'select' => $control, 'multiselect' => $control]);
        self::assertSame($control, $registry->resolve([
            'id' => 'mode', 'path' => 'vendor/group', 'type' => 'select', 'frontend_class' => 'validate-select',
        ]));
        self::assertSame($control, $registry->resolve([
            'id' => 'modes', 'path' => 'vendor/group', 'type' => 'multiselect', 'validate' => 'validate-select',
        ]));
        self::assertSame($control, $registry->resolve([
            'id' => 'url_key', 'path' => 'vendor/group', 'validate' => 'required-entry validate-identifier',
        ]));
        self::assertSame($control, $registry->resolve(['id' => 'ip', 'path' => 'vendor/group', 'validate' => 'ipv4']));
    }

    public function testAnUnknownValidatorStillKeepsTheOriginalForm(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::once())->method('record')->with(
            'config-unsupported-validator',
            ['path' => 'vendor/group/host', 'validator' => 'ipv6']
        );
        $control = $this->createStub(FieldRendererInterface::class);
        $registry = $this->registry([], $diagnostics, types: ['text' => $control]);

        self::assertNull($registry->resolve(['id' => 'host', 'path' => 'vendor/group', 'validate' => 'ipv4 ipv6']));
    }

    public function testSortableRowsAreAcceptedOnEveryPathThatRendersRows(): void
    {
        $rows = new Rows();
        $json = $this->createStub(JsonRows::class);
        $registry = $this->registry(
            [Rows::class => $rows],
            frontendModels: ['Vendor\\Menu\\Block\\Links' => $json],
            frontendModelParents: [AbstractFieldArray::class => $rows]
        );
        $sortable = ['id' => 'links', 'path' => 'vendor/menu', 'hyva_admin_sortable' => '1'];

        // A field array found by its parent class, a frontendModels entry, and hyva_admin_renderer.
        self::assertSame($rows, $registry->resolve($sortable + ['frontend_model' => TestFieldArray::class]));
        self::assertSame($json, $registry->resolve($sortable + ['frontend_model' => 'Vendor\\Menu\\Block\\Links']));
        self::assertSame($rows, $registry->resolve($sortable + ['hyva_admin_renderer' => Rows::class]));
    }

    public function testSortableOnAFieldThatIsNotRowsKeepsTheOriginalFormAndSaysWhy(): void
    {
        $control = $this->createStub(FieldRendererInterface::class);
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::exactly(2))->method('record')->with('config-unsupported-field-metadata', [
            'path' => 'vendor/menu/title', 'metadata' => 'hyva_admin_sortable',
        ]);
        $registry = new RendererRegistry(
            $diagnostics,
            $this->createStub(ObjectManagerInterface::class),
            types: ['text' => $control],
            frontendModels: ['Vendor\\Menu\\Block\\Button' => $control]
        );
        $field = ['id' => 'title', 'path' => 'vendor/menu', 'hyva_admin_sortable' => '1'];

        self::assertNull($registry->resolve($field));
        self::assertNull($registry->resolve($field + ['frontend_model' => 'Vendor\\Menu\\Block\\Button']));
    }

    public function testAnOffSortableFlagChangesNothing(): void
    {
        $control = $this->createStub(FieldRendererInterface::class);
        $registry = $this->registry([], types: ['text' => $control]);

        $field = ['id' => 'a', 'path' => 'vendor/menu', 'hyva_admin_sortable' => '0'];
        self::assertSame($control, $registry->resolve($field));
        self::assertTrue(RendererRegistry::isSortable(['hyva_admin_sortable' => '1']));
        self::assertTrue(RendererRegistry::isSortable(['hyva_admin_sortable' => 'true']));
        self::assertFalse(RendererRegistry::isSortable(['hyva_admin_sortable' => '0']));
        self::assertFalse(RendererRegistry::isSortable(['hyva_admin_sortable' => '']));
        self::assertFalse(RendererRegistry::isSortable([]));
    }

    /**
     * @param array<string, object> $buildable What the object manager can build; anything else fails as for a class
     *        whose constructor needs a removed module.
     */
    private function registry(
        array $buildable,
        ?FallbackDiagnostics $diagnostics = null,
        mixed ...$maps
    ): RendererRegistry {
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnCallback(function (string $type) use ($buildable): object {
            $this->built[] = $type;
            if (!isset($buildable[$type])) {
                throw new \ReflectionException(sprintf('Class "%s" does not exist', $type));
            }
            return $buildable[$type];
        });

        return new RendererRegistry($diagnostics ?? $this->createStub(FallbackDiagnostics::class), $objects, ...$maps);
    }
}

// A field array that only configures Magento's base block, so its parent's renderer stands in for it.
// phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses -- Test fixture for parent detection.
class TestFieldArray extends AbstractFieldArray
{
}
