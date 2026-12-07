<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Category;

use Hyva\AdminCompatibility\Model\Category\FormFields;
use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\TextFieldPresentation;
use Hyva\AdminCompatibility\Model\Ui\StaticTemplate;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Catalog\Model\Category;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\FileSystem;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\DynamicRows;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Adobe Commerce Catalog Permissions adds a "Category Permissions" fieldset to the category form. While the feature is
 * disabled, Magento does not create it. When it is enabled, its permission rows have no native control, so the
 * category editor stays on Magento.
 */
#[AllowMockObjectsWithoutExpectations]
class CatalogPermissionsFieldsetTest extends TestCase
{
    private ContextInterface $context;

    protected function setUp(): void
    {
        $this->context = $this->createStub(ContextInterface::class);
    }

    public function testDisabledCatalogPermissionsLeaveTheEditorNative(): void
    {
        $prepared = $this->fields()->prepare(new Fieldset($this->context, ['general' => $this->general()]), [], $this->createStub(Category::class));

        self::assertSame(['general'], array_column($prepared['groups'], 'id'));
    }

    public function testEnabledCatalogPermissionsKeepTheEditorOnMagento(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects(self::once())->method('record')->with('form-field-unsupported', self::callback(
            static fn (array $context): bool => $context['group'] === 'category_permissions'
                && $context['field'] === 'category_permissions_container'
        ));
        $rows = new DynamicRows($this->context, [], ['name' => 'permissions', 'config' => [
            'componentType' => 'dynamicRows',
            'component' => 'Magento_CatalogPermissions/js/dynamic-rows/permissions',
            'addButtonLabel' => 'Add Permission',
        ]]);
        $permissions = new Fieldset($this->context, [
            'category_permissions_container' => new Container($this->context, ['permissions' => $rows], [
                'name' => 'category_permissions_container', 'config' => ['component' => 'uiComponent'],
            ]),
        ], ['name' => 'category_permissions', 'config' => ['label' => 'Category Permissions', 'collapsible' => true]]);
        $form = new Fieldset($this->context, ['general' => $this->general(), 'category_permissions' => $permissions]);

        self::assertNull($this->fields($diagnostics)->prepare($form, [], $this->createStub(Category::class)));
    }

    private function fields(?FallbackDiagnostics $diagnostics = null): FormFields
    {
        $files = $this->createStub(FileSystem::class);
        $extensions = new FieldExtensions(
            $files,
            $this->createStub(Validator::class),
            new TextFieldPresentation(new StaticTemplate($files, $this->createStub(File::class))),
            $this->createStub(AuthorizationInterface::class)
        );

        return (new ObjectManager($this))->getObject(FormFields::class, [
            'extensions' => $extensions,
            'diagnostics' => $diagnostics ?? $this->createStub(FallbackDiagnostics::class),
        ]);
    }

    private function general(): Fieldset
    {
        $name = new Field($this->context, $this->createStub(UiComponentFactory::class), [], ['name' => 'name', 'config' => [
            'formElement' => 'input', 'dataScope' => 'name', 'label' => 'Category Name',
            'component' => 'Magento_Ui/js/form/element/abstract',
        ]]);

        return new Fieldset($this->context, ['name' => $name], ['name' => 'general', 'config' => ['label' => 'General']]);
    }
}
