<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\AdvancedInventoryDraft;
use Hyva\AdminCompatibility\Model\Product\DefaultGalleryDraft;
use Hyva\AdminCompatibility\Model\Product\RejectedSave;
use Hyva\AdminCompatibility\Model\Product\ScopedSaveToken;
use Magento\Catalog\Model\Product;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class RejectedSaveTest extends TestCase
{
    #[DataProvider('urlEdits')]
    public function testRestoresEditableUrlKeyAndRedirectPreference(bool $scoped, string $redirect): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(42);
        $product->method('getTypeId')->willReturn('simple');
        $tokens = $this->createStub(ScopedSaveToken::class);
        $tokens->method('matches')->willReturn(true);
        $gallery = $this->createStub(DefaultGalleryDraft::class);
        $gallery->method('restore')->willReturn(true);
        $inventory = $this->createStub(AdvancedInventoryDraft::class);
        $inventory->method('restore')->willReturn(true);
        $recovery = (new ObjectManager($this))->getObject(RejectedSave::class, [
            'tokens' => $tokens, 'defaultGalleryDraft' => $gallery, 'inventory' => $inventory,
        ]);
        $url = [
            'name' => 'product[url_key]', 'scope' => 'url_key', 'type' => 'input', 'value' => 'saved-key',
            'disabled' => false, 'omitUntouched' => false, 'validation' => [],
        ];
        $draft = [
            'hyva_admin_product_draft' => 'proof', 'form_key' => 'key',
            'product' => ['url_key' => 'duplicate-key', 'url_key_create_redirect' => $redirect],
        ];
        if ($scoped) {
            $url['inherit'] = ['name' => 'use_default[url_key]', 'checked' => true, 'defaultValue' => 'saved-key'];
            $draft['use_default']['url_key'] = '0';
        }
        $checkbox = [
            'name' => 'product[url_key_create_redirect]', 'value' => 'saved-key', 'redirectWhenChanged' => true,
            'valueMap' => ['false' => '', 'true' => 'saved-key'],
        ];
        $form = ['scoped' => $scoped, 'hidden' => [], 'groups' => [['id' => 'seo', 'fields' => [$url, $checkbox]]]];

        $result = $recovery->restore($product, $form, $draft);

        self::assertTrue($result['restoredDraft']);
        [$url, $checkbox] = $result['groups'][0]['fields'];
        self::assertSame('duplicate-key', $url['value']);
        self::assertSame($redirect, $checkbox['value']);
        if ($scoped) {
            self::assertFalse($url['inherit']['checked']);
            self::assertSame('saved-key', $url['inherit']['originalValue']);
        }
        $draft['product']['url_key_create_redirect'] = 'different-key';
        self::assertNull($recovery->restore($product, $form, $draft));
    }

    #[DataProvider('useConfigEdits')]
    public function testRestoresUseConfigPairWithItsStoreViewInheritance(array $posted, ?string $value, ?bool $inherited): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(42);
        $product->method('getTypeId')->willReturn('simple');
        $tokens = $this->createStub(ScopedSaveToken::class);
        $tokens->method('matches')->willReturn(true);
        $gallery = $this->createStub(DefaultGalleryDraft::class);
        $gallery->method('restore')->willReturn(true);
        $inventory = $this->createStub(AdvancedInventoryDraft::class);
        $inventory->method('restore')->willReturn(true);
        $recovery = (new ObjectManager($this))->getObject(RejectedSave::class, [
            'tokens' => $tokens, 'defaultGalleryDraft' => $gallery, 'inventory' => $inventory,
        ]);
        $field = [
            'name' => 'product[is_returnable]', 'scope' => 'is_returnable', 'type' => 'select', 'value' => '1',
            'disabled' => false, 'omitUntouched' => false, 'validation' => [],
            'useConfig' => ['name' => 'product[use_config_is_returnable]', 'value' => '1'],
            'inherit' => ['name' => 'use_default[is_returnable]', 'value' => '1', 'checked' => false, 'label' => 'Use Default Value'],
        ];
        $sku = [
            'name' => 'product[sku]', 'scope' => 'sku', 'type' => 'input', 'value' => 'qa-sku',
            'disabled' => false, 'omitUntouched' => false, 'validation' => [],
        ];
        $form = ['scoped' => true, 'hidden' => [], 'groups' => [['id' => 'product-details', 'fields' => [$field, $sku]]]];
        $posted['product']['sku'] = 'qa-sku';

        $result = $recovery->restore($product, $form, ['hyva_admin_product_draft' => 'proof', 'form_key' => 'key'] + $posted);

        if ($value === null) {
            self::assertNull($result);
            return;
        }
        $field = $result['groups'][0]['fields'][0];
        self::assertSame($value, $field['value']);
        self::assertSame($inherited, $field['inherit']['checked']);
    }

    public static function useConfigEdits(): array
    {
        return [
            'switched to config' => [
                ['product' => ['is_returnable' => '1', 'use_config_is_returnable' => '1'], 'use_default' => ['is_returnable' => '0']],
                '2', false,
            ],
            'back to default' => [
                ['product' => ['is_returnable' => '0', 'use_config_is_returnable' => '0'], 'use_default' => ['is_returnable' => '1']],
                '0', true,
            ],
            'untouched override' => [[], '1', false],
            'value without its flag' => [['product' => ['is_returnable' => '0']], null, null],
        ];
    }

    public static function urlEdits(): array
    {
        return [[false, 'saved-key'], [false, ''], [true, 'saved-key'], [true, '']];
    }
}
