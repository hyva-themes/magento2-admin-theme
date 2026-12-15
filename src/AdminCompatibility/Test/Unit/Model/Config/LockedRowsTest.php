<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config;

use Hyva\AdminCompatibility\Model\Config\LockedRows;
use Hyva\AdminCompatibility\Model\Config\PlainValue;
use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Routing\AdminGwsRole;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\FieldFactory;
use Magento\Config\Model\Config\TypePool;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class LockedRowsTest extends TestCase
{
    public function testDefaultOnlySettingsOfAStoreViewBecomeRowsInPlace(): void
    {
        $rows = $this->collect([
            'name' => ['type' => 'text', 'showInStore' => 1],
            'mode' => ['type' => 'select', 'options' => ['1' => 'Grid', '2' => 'List']],
            'title' => ['type' => 'text', 'showInWebsite' => 1],
        ], ['sales/group/mode' => '2', 'sales/group/title' => 'Shop']);

        $this->assertSame(['sales_group_mode', 'sales_group_title'], array_column($rows, 'id'));
        $this->assertSame(['List', 'Shop'], array_column($rows, 'value'));
        $this->assertSame(['default', 'website'], array_column($rows, 'editAt'));
        $this->assertSame([true, true], array_column($rows, 'canOpen'));
        $this->assertSame([null, 4], array_column($rows, 'website'));
        // Both come after the field on the page; nothing follows them.
        $this->assertSame([null, null], array_column($rows, 'before'));
    }

    public function testSecretOrCustomFieldsNeverShowOrReadAValue(): void
    {
        $rows = $this->collect([
            'obscured' => ['type' => 'obscure'],
            'password' => ['type' => 'password'],
            'encrypted' => ['type' => 'text', 'backend_model' => Encrypted::class],
            // Reads robots.txt when it loads: the stored value is not what Magento's form shows.
            'decoded' => ['type' => 'text', 'backend_model' => \Magento\Config\Model\Config\Backend\Admin\Robots::class],
            'sensitive' => ['type' => 'text'],
            'custom' => ['type' => 'text', 'frontend_model' => 'Vendor\Module\Block\Field'],
            'file' => ['type' => 'image'],
        ], [], ['sales/group/sensitive']);

        $this->assertCount(7, $rows);
        $this->assertSame(array_fill(0, 7, null), array_column($rows, 'value'));
        $this->assertSame([], $this->read, 'No secret or custom value is read.');
    }

    public function testManySelectedOptionsAreShortened(): void
    {
        $rows = $this->collect([
            'days' => ['type' => 'multiselect', 'options' => ['0' => 'Sunday', '1' => 'Monday', '2' => 'Tuesday', '6' => 'Saturday']],
        ], ['sales/group/days' => '0,1,6']);

        $this->assertSame('Sunday, Monday +1', $rows[0]['value']);
    }

    public function testAStoredValueThatIsNoLongerAnOptionIsLeftOutOfAMultiselect(): void
    {
        // Allowed Countries keeps codes the country list dropped (AN, FX); Magento's control leaves them out too.
        $rows = $this->collect([
            'countries' => ['type' => 'multiselect', 'options' => ['BE' => 'Belgium', 'IE' => 'Ireland']],
            'country' => ['type' => 'select', 'options' => ['BE' => 'Belgium', 'IE' => 'Ireland']],
        ], ['sales/group/countries' => 'AN,BE,FX,IE', 'sales/group/country' => 'AN']);

        $this->assertSame(['Belgium, Ireland', null], array_column($rows, 'value'));
    }

    public function testAPaymentMethodOfAMerchantCountryReadsItsStoredPath(): void
    {
        $rows = $this->collect([
            'allowspecific' => ['type' => 'allowspecific', 'path' => 'payment_us/checkmo',
                'options' => ['0' => 'All Allowed Countries', '1' => 'Specific Countries']],
            'mailing_address' => ['type' => 'textarea', 'path' => 'payment_us/checkmo'],
        ], ['payment/checkmo/allowspecific' => '0', 'payment/checkmo/mailing_address' => "1 Main St\nDublin"]);

        $this->assertSame(['All Allowed Countries', "1 Main St\nDublin"], array_column($rows, 'value'));
        $this->assertSame(['select', 'textarea'], array_column($rows, 'control'));
    }

    public function testAFieldWithoutALabelIsNoRow(): void
    {
        // Customer's Validate VAT Number: a button with only a button label, kept at the website.
        $rows = $this->collect([
            'validate' => ['type' => 'text', 'label' => '', 'showInWebsite' => 1,
                'frontend_model' => 'Magento\Customer\Block\Adminhtml\System\Config\Validatevat'],
            'vat' => ['type' => 'text', 'showInWebsite' => 1],
        ], ['sales/group/vat' => 'BE0123']);

        $this->assertSame(['sales_group_vat'], array_column($rows, 'id'));
    }

    public function testAnEmptySelectionReadsNotSetNotItsPlaceholder(): void
    {
        $rows = $this->collect([
            'country' => ['type' => 'select', 'options' => ['' => '--Please Select--', 'BE' => 'Belgium']],
            'region' => ['type' => 'select', 'options' => ['' => '--Please Select--', 'BRU' => 'Brussels']],
        ], ['sales/group/region' => '']);

        $this->assertSame(['', ''], array_column($rows, 'value'), 'Both read "Not set".');
    }

    public function testARestrictedRoleSeesNoValueOrLinkForTheDefault(): void
    {
        $rows = $this->collect([
            'mode' => ['type' => 'select', 'options' => ['1' => 'Grid', '2' => 'List']],
            'title' => ['type' => 'text', 'showInWebsite' => 1],
        ], ['sales/group/mode' => '2', 'sales/group/title' => 'Shop'], allowed: ['websites' => [4]]);

        $this->assertSame([false, true], array_column($rows, 'canOpen'));
        $this->assertSame([null, 'Shop'], array_column($rows, 'value'));
        $this->assertNotContains('sales/group/mode', $this->read, 'The default value is not read.');
    }

    public function testARestrictedRoleWithoutTheWebsiteSeesItsRowsAsLabelsOnly(): void
    {
        $rows = $this->collect([
            'title' => ['type' => 'text', 'showInWebsite' => 1],
        ], ['sales/group/title' => 'Shop'], allowed: ['websites' => [9]]);

        $this->assertFalse($rows[0]['canOpen']);
        $this->assertNull($rows[0]['value']);
        $this->assertSame([], $this->read);
    }

    public function testDefaultScopeHasNoRows(): void
    {
        $this->assertSame([], $this->collect(['mode' => ['type' => 'text']], [], [], 'default'));
    }
    public function testAYesNoSettingIsDrawnAsASwitchWithItsState(): void
    {
        $rows = $this->collect([
            'active' => ['type' => 'select', 'options' => ['1' => 'Yes', '0' => 'No']],
            'mode' => ['type' => 'select', 'options' => ['grid' => 'Grid', 'list' => 'List']],
            'title' => ['type' => 'text'],
            'secret' => ['type' => 'obscure'],
        ], ['sales/group/active' => '1', 'sales/group/mode' => 'list', 'sales/group/title' => 'Shop']);

        $this->assertSame(['switch', 'select', 'text', 'text'], array_column($rows, 'control'));
        $this->assertSame([true, null, null, null], array_column($rows, 'on'));
    }

    private array $read = [];

    /**
     * One group "sales/group" on a store view page; each field is shown at the default only unless it says otherwise.
     */
    /**
     * @param array|null $allowed A restricted role's scopes (['websites' => ids]); null for an unrestricted one.
     */
    private function collect(
        array $fields,
        array $values,
        array $sensitive = [],
        string $scope = 'stores',
        ?array $allowed = null
    ): array
    {
        $children = [];
        $order = 0;
        foreach ($fields as $id => $field) {
            $children[$id] = $field + [
                'id' => $id, 'path' => 'sales/group', 'label' => ucfirst((string) $id), '_elementType' => 'field',
                'showInDefault' => 1, 'sortOrder' => ++$order,
            ];
        }

        $factory = $this->createStub(FieldFactory::class);
        $factory->method('create')->willReturnCallback(fn () => $this->field());
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(function (string $path) use ($values) {
            $this->read[] = $path;
            return $values[$path] ?? null;
        });
        $types = $this->createStub(TypePool::class);
        $types->method('isPresent')->willReturnCallback(static fn (string $path): bool => in_array($path, $sensitive, true));
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(4);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $form = $this->createStub(PreparedForm::class);
        $form->method('getScope')->willReturn($scope);
        $form->method('getScopeId')->willReturn(7);
        $form->method('getGroupData')->willReturn(['sales_group' => ['children' => $children]]);

        $gws = $this->createStub(AdminGwsRole::class);
        $gws->method('allowsScope')->willReturnCallback(static fn (string $type, int $id = 0): bool => $allowed === null
            || in_array($id, $allowed[$type] ?? [], true));

        // "name" is on the page.
        $rows = (new LockedRows($factory, $config, new PlainValue($types), $stores, $gws))->collect($form, ['sales_group_name' => 'x']);

        return $rows['sales_group'] ?? [];
    }

    /** A structure field that is visible where its data says so, as Field::isVisible() decides by scope. */
    private function field(): Field
    {
        $state = new \ArrayObject(['data' => [], 'scope' => '']);
        $field = $this->createStub(Field::class);
        $field->method('setData')->willReturnCallback(static function (array $data, string $scope) use ($state): void {
            $state['data'] = $data;
            $state['scope'] = $scope;
        });
        $field->method('isVisible')->willReturnCallback(static fn (): bool => !empty($state['data'][match ($state['scope']) {
            'store' => 'showInStore',
            'website' => 'showInWebsite',
            default => 'showInDefault',
        }] ?? null));
        $field->method('getLabel')->willReturnCallback(static fn (): string => (string) $state['data']['label']);
        $field->method('getOptions')->willReturnCallback(static function () use ($state): array {
            $options = [];
            foreach ($state['data']['options'] ?? [] as $value => $label) {
                $options[] = ['value' => (string) $value, 'label' => $label];
            }
            return $options;
        });
        $field->method('getDependencies')->willReturn([]);
        $field->method('getPath')->willReturnCallback(static fn (): string => $state['data']['path'] . '/' . $state['data']['id']);
        // As PayPal's plugin maps a merchant country's payment section back to the stored path.
        $field->method('getConfigPath')->willReturnCallback(static fn (): ?string => ($state['data']['config_path'] ?? null)
            ?: (str_starts_with($state['data']['path'], 'payment_us/')
                ? 'payment/' . substr($state['data']['path'], 11) . '/' . $state['data']['id'] : null));

        return $field;
    }
}
