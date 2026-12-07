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

    public static function urlEdits(): array
    {
        return [[false, 'saved-key'], [false, ''], [true, 'saved-key'], [true, '']];
    }
}
