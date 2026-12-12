<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\Compatibility;
use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\FormSectionInterface;
use Hyva\AdminCompatibility\Model\Form\NativeSection;
use Hyva\AdminCompatibility\Model\Form\TextFieldPresentation;
use Hyva\AdminCompatibility\Model\Form\UiFields;
use Hyva\AdminCompatibility\Model\Ui\StaticTemplate;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\FileSystem;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class FormSectionTest extends TestCase
{
    private const TEMPLATE = 'Vendor_ItemsHyva::form/members.phtml';

    private ContextInterface $context;

    protected function setUp(): void
    {
        $this->context = $this->createStub(ContextInterface::class);
        $this->context->method('getNamespace')->willReturn('vendor_item_form');
    }

    public function testASectionOwnsOneFieldsetAndMagentoConfigurationRendersTheRest(): void
    {
        $section = $this->section(new NativeSection(self::TEMPLATE, ['rows' => [3, 5]], ['members']));
        $form = $this->form(['name' => ['validation' => ['required-entry' => true]], 'extra' => []]);
        $fields = $this->fields(['vendor_item_form.members' => $section]);

        self::assertTrue($fields->supports($form, static function (UiComponentInterface $control, string $reason = ''): void {
            self::fail('Unexpected fallback: ' . $control->getName() . ' ' . $reason);
        }));
        $translated = $fields->translate($form, ['name' => 'Summer', 'members' => [['id' => 3], ['id' => 5]]], 'vendor-item-form');

        self::assertSame(['name', 'extra'], array_column($translated['groups'][0]['fields'], 'name'));
        self::assertTrue($translated['groups'][0]['fields'][0]['required']);
        self::assertSame('Members', $translated['groups'][1]['label']);
        self::assertSame(['template' => self::TEMPLATE, 'data' => ['rows' => [3, 5]]], $translated['groups'][1]['section']);
        self::assertSame(['members'], $translated['owned']);
    }

    public function testWithoutASectionTheCompositeFieldsetKeepsTheWholeFormOnMagento(): void
    {
        $reasons = [];
        $supported = $this->fields([])->supports($this->form(['name' => []]), static function ($control, string $reason = '') use (&$reasons): void {
            $reasons[] = $control->getName() . ':' . $reason;
        });
        self::assertFalse($supported);
        self::assertSame(['picker:form-controls-unsupported'], $reasons);
    }

    public function testADecliningSectionOrAClaimedFieldNameKeepsTheWholeFormOnMagento(): void
    {
        $form = $this->form(['name' => []]);
        foreach ([null, new NativeSection(self::TEMPLATE, [], ['name']), new NativeSection('Vendor_ItemsHyva::missing.phtml')] as $native) {
            $reasons = [];
            $fields = $this->fields(['vendor_item_form.members' => $this->section($native)]);
            self::assertFalse($fields->supports($form, static function ($control, string $reason = '') use (&$reasons): void {
                $reasons[] = $control->getName() . ':' . $reason;
            }));
            self::assertSame(['members:form-section-unsupported'], $reasons);
        }
    }

    public function testAModuleCanKeepAFieldOrComponentOnMagento(): void
    {
        $form = $this->form(['name' => []], false);
        foreach (['vendor_item_form.name', 'Magento_Ui/js/form/element/abstract'] as $key) {
            $reasons = [];
            $fields = $this->fields([], [$key => true]);
            self::assertFalse($fields->supports($form, static function ($control, string $reason = '') use (&$reasons): void {
                $reasons[] = $control->getName() . ':' . $reason;
            }));
            self::assertSame(['name:form-original-requested'], $reasons);
        }
        self::assertTrue($this->fields([], ['other_form.name' => true])->supports($form, static function (): void {
        }));
    }

    private function section(?NativeSection $native): FormSectionInterface
    {
        $section = $this->createStub(FormSectionInterface::class);
        $section->method('translate')->willReturn($native);
        return $section;
    }

    private function fields(array $sections, array $useOriginal = []): UiFields
    {
        $files = $this->createStub(FileSystem::class);
        $files->method('getTemplateFileName')->willReturnCallback(static fn (string $id) => $id === self::TEMPLATE ? '/module/members.phtml' : false);
        $validator = $this->createStub(Validator::class);
        $validator->method('isValid')->willReturn(true);
        $extensions = new FieldExtensions(
            $files,
            $validator,
            new TextFieldPresentation(new StaticTemplate($files, $this->createStub(File::class))),
            $this->createStub(AuthorizationInterface::class)
        );
        return (new ObjectManager($this))->getObject(UiFields::class, [
            'extensions' => $extensions,
            'compatibility' => new Compatibility($sections, [], $useOriginal),
        ]);
    }

    private function form(array $general, bool $withMembers = true): Fieldset
    {
        $factory = $this->createStub(UiComponentFactory::class);
        $fields = [];
        foreach ($general as $name => $config) {
            $fields[$name] = new Field($this->context, $factory, [], ['name' => $name, 'config' => $config + [
                'formElement' => 'input', 'dataScope' => $name, 'label' => $name,
                'component' => 'Magento_Ui/js/form/element/abstract',
            ]]);
        }
        $fieldset = ['js_config' => ['component' => 'Magento_Ui/js/form/components/fieldset']];
        $groups = ['general' => new Fieldset($this->context, $fields, [
            'name' => 'general', 'config' => ['label' => 'General', 'sortOrder' => 10],
        ] + $fieldset)];
        if ($withMembers) {
            $picker = new Container($this->context, [], [
                'name' => 'picker', 'config' => ['component' => 'Vendor_Items/js/member-picker', 'componentType' => 'container'],
            ]);
            $groups['members'] = new Fieldset($this->context, ['picker' => $picker], [
                'name' => 'members', 'config' => ['label' => 'Members', 'sortOrder' => 20],
            ] + $fieldset);
        }
        return new Fieldset($this->context, $groups);
    }
}
