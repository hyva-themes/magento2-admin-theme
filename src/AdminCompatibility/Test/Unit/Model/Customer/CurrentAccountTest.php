<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Customer;

use Hyva\AdminCompatibility\Model\Customer\CurrentAccount;
use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Customer\Api\Data\AttributeMetadataInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Customer\Mapper;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CurrentAccountTest extends TestCase
{
    public static function storedBooleans(): array
    {
        return [
            'canonical false' => ['0', '0'],
            'canonical true' => ['1', '1'],
            'integer false' => [0, '0'],
            'integer true' => [1, '1'],
            'decimal false' => ['0.0000', '0'],
            'decimal true' => ['1.0000', '1'],
            'empty' => ['', '0'],
            'missing' => [null, '0'],
            'word false' => ['false', '0'],
            'word true' => ['true', '1'],
        ];
    }

    #[DataProvider('storedBooleans')]
    public function testBooleansPostTheirStoredMeaning(mixed $stored, string $posted): void
    {
        $data = $this->account(['flag' => $stored])->post($this->customer(null));

        self::assertSame($posted, $data['flag']);
    }

    public function testPostsIdentityAndKeepsNonBooleanAttributesOut(): void
    {
        $data = $this->account(['flag' => '1', 'firstname' => 'QA'])->post($this->customer(2));

        self::assertSame(['entity_id' => '7', 'website_id' => '1', 'store_id' => '2', 'flag' => '1'], $data);
    }

    private function account(array $snapshot): CurrentAccount
    {
        $attributes = [];
        foreach (['flag' => 'boolean', 'firstname' => 'text'] as $code => $input) {
            $attribute = $this->createMock(AttributeMetadataInterface::class);
            $attribute->method('getAttributeCode')->willReturn($code);
            $attribute->method('getFrontendInput')->willReturn($input);
            $attributes[] = $attribute;
        }
        $metadata = $this->createMock(CustomerMetadataInterface::class);
        $metadata->method('getAttributes')->with('adminhtml_customer')->willReturn($attributes);
        $mapper = $this->createMock(Mapper::class);
        $mapper->method('toFlatArray')->willReturn(array_filter($snapshot, static fn ($value) => $value !== null));

        return new CurrentAccount($metadata, $mapper);
    }

    private function customer(?int $store): CustomerInterface
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn(7);
        $customer->method('getWebsiteId')->willReturn(1);
        $customer->method('getStoreId')->willReturn($store);

        return $customer;
    }
}
