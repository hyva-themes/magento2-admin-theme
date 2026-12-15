<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config;

use Hyva\AdminCompatibility\Model\Config\Renderer\FieldRendererInterface;
use Hyva\AdminCompatibility\Model\Config\RendererRegistry;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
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

    /**
     * @param array<string, object> $buildable What the object manager can build; anything else fails as for a class
     *        whose constructor needs a removed module.
     */
    private function registry(array $buildable, mixed ...$maps): RendererRegistry
    {
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnCallback(function (string $type) use ($buildable): object {
            $this->built[] = $type;
            if (!isset($buildable[$type])) {
                throw new \ReflectionException(sprintf('Class "%s" does not exist', $type));
            }
            return $buildable[$type];
        });

        return new RendererRegistry($this->createStub(FallbackDiagnostics::class), $objects, ...$maps);
    }
}

// A field array that only configures Magento's base block, so its parent's renderer stands in for it.
// phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses -- Test fixture for parent detection.
class TestFieldArray extends AbstractFieldArray
{
}
