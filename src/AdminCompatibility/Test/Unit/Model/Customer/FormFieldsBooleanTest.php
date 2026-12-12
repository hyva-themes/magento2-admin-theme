<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Customer;

use Hyva\AdminCompatibility\Model\Customer\FormFields;
use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\SingleCheckboxValue;
use Hyva\AdminCompatibility\Model\Form\TextFieldPresentation;
use Hyva\AdminCompatibility\Model\Ui\StaticTemplate;
use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\FileSystem;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class FormFieldsBooleanTest extends TestCase
{
    private const SWITCH = [
        'formElement' => 'checkbox', 'dataType' => 'boolean', 'prefer' => 'toggle', 'default' => '0',
        'component' => 'Magento_Ui/js/form/element/single-checkbox',
        'valueMap' => ['true' => '1', 'false' => '0'],
    ];

    private ObjectManager $objects;
    private ContextInterface $context;
    private UiComponentFactory $factory;
    private FieldExtensions $extensions;

    protected function setUp(): void
    {
        $this->objects = new ObjectManager($this);
        $this->context = $this->createStub(ContextInterface::class);
        $this->factory = $this->createStub(UiComponentFactory::class);
        $files = $this->createStub(FileSystem::class);
        $this->extensions = new FieldExtensions(
            $files,
            $this->createStub(Validator::class),
            new TextFieldPresentation(new StaticTemplate($files, $this->createStub(File::class))),
            $this->createStub(AuthorizationInterface::class)
        );
    }

    public static function storedValues(): array
    {
        return [
            'canonical false' => ['0', false, null],
            'integer false' => [0, false, null],
            'canonical true' => ['1', true, null],
            'integer true' => [1, true, null],
            'decimal false' => ['0.0000', false, '0.0000'],
            'empty string' => ['', false, ''],
            // single-checkbox compares strictly, so a decimal true shows unchecked and posts back unchanged.
            'decimal true' => ['1.0000', false, '1.0000'],
        ];
    }

    /** @dataProvider storedValues */
    #[DataProvider('storedValues')]
    public function testStoredBooleanKeepsTheFormNativeAndPostsAsMagentoWould(
        mixed $stored,
        bool $checked,
        ?string $pristine
    ): void {
        $field = $this->switchField(['flag' => $stored]);

        self::assertNotNull($field);
        self::assertSame($checked, $field['value'] === $field['valueMap']['true']);
        self::assertSame($pristine, $field['pristineValue']);
    }

    public function testMissingValueStartsFromTheDefaultOrTheFalseValue(): void
    {
        self::assertSame('0', $this->switchField([])['value']);
        self::assertNull($this->switchField([])['pristineValue']);
        self::assertSame('1', $this->switchField([], ['default' => '1'])['value']);
        self::assertSame('0', $this->switchField([], ['default' => ''])['value']);
    }

    public function testAnUnusableValueMapOrValueStillUsesTheOriginalForm(): void
    {
        self::assertNull($this->switchField(['flag' => '1'], ['valueMap' => ['true' => '1']]));
        self::assertNull($this->switchField(['flag' => '1'], ['valueMap' => ['true' => '1', 'false' => '1']]));
        self::assertNull($this->switchField(['flag' => ['1']]));
    }

    public function testAHiddenBooleanAcceptsOnlyRepresentationsOfFalse(): void
    {
        foreach (['0', 0, '0.0000', '', null] as $stored) {
            self::assertNotNull($this->prepare(['flag' => $stored], ['visible' => false]), var_export($stored, true));
        }
        foreach (['1', '1.0000', 'yes'] as $stored) {
            self::assertNull($this->prepare(['flag' => $stored], ['visible' => false]), $stored);
        }
    }

    public function testFalseRepresentations(): void
    {
        foreach ([null, false, '', '0', 0, '0.0000', 0.0, '-0'] as $value) {
            self::assertTrue(SingleCheckboxValue::isFalse($value), var_export($value, true));
        }
        foreach (['1', 1, '1.0000', 'no', ' '] as $value) {
            self::assertFalse(SingleCheckboxValue::isFalse($value), var_export($value, true));
        }
    }

    private function switchField(array $record, array $config = []): ?array
    {
        return $this->prepare($record, $config)['fields']['flag'] ?? null;
    }

    private function prepare(array $record, array $config = []): ?array
    {
        $account = $this->group([
            'website_id' => ['options' => [['value' => '1', 'label' => 'Main']]],
            'firstname' => [], 'lastname' => [], 'email' => [], 'group_id' => [],
            'flag' => $config + self::SWITCH,
        ]);
        $metadata = $this->createStub(CustomerMetadataInterface::class);
        $metadata->method('getAttributes')->willReturn([]);

        return $this->objects->getObject(FormFields::class, ['extensions' => $this->extensions, 'metadata' => $metadata])
            ->prepare($account, $record + ['entity_id' => 1, 'website_id' => 1, 'store_id' => 1], false);
    }

    private function group(array $configs): Fieldset
    {
        $fields = [];
        foreach ($configs as $name => $config) {
            $data = ['name' => $name, 'config' => $config + [
                'formElement' => 'input', 'dataScope' => $name, 'label' => $name,
                'component' => 'Magento_Ui/js/form/element/abstract',
            ]];
            $fields[$name] = $this->getMockBuilder(Field::class)
                ->setConstructorArgs([$this->context, $this->factory, [], $data])->onlyMethods(['prepare'])->getMock();
        }

        return new Fieldset($this->context, $fields, [
            'name' => 'general', 'config' => ['label' => 'General'],
            'js_config' => ['component' => 'Magento_Ui/js/form/components/fieldset'],
        ]);
    }
}
