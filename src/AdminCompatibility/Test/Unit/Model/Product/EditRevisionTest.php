<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Form\EditRevisionToken;
use Hyva\AdminCompatibility\Model\Product\EditRevision;
use Magento\Catalog\Model\Product;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;

class EditRevisionTest extends TestCase
{
    private EditRevision $revisions;
    private Product $product;
    private array $stored = ['name' => 'Original', 'description' => 'Original description', 'price' => '20.25'];

    protected function setUp(): void
    {
        $encryption = $this->createStub(EncryptorInterface::class);
        $encryption->method('encrypt')->willReturnCallback(
            static fn (string $plain): string => '0:' . Encryptor::CIPHER_AEAD_CHACHA20POLY1305 . ':' . base64_encode($plain)
        );
        $encryption->method('decrypt')->willReturnCallback(static fn (string $cipher): string => base64_decode(explode(':', $cipher)[2]));
        $formKey = $this->createStub(FormKey::class);
        $formKey->method('getFormKey')->willReturn('session');
        $this->revisions = new EditRevision(new EditRevisionToken($encryption), $formKey);
        $this->product = $this->createStub(Product::class);
        $this->product->method('getId')->willReturn(42);
        $this->product->method('getAttributes')->willReturn(array_fill_keys(array_keys($this->stored), true));
    }

    public function testRebasesUneditedDescriptionAndReportsOnlyDivergentEdits(): void
    {
        $original = $this->baseline();
        $this->stored['name'] = 'From tab A';
        $this->stored['description'] = 'Latest description';
        $post = ['product' => ['name' => 'From tab B', 'description' => 'Original description', 'price' => '47.85']];
        self::assertSame(['Name'], $this->revisions->merge($this->product, $this->form(), $original, $post));
        self::assertSame(['name' => 'From tab B', 'description' => 'Latest description', 'price' => '47.85'], $post['product']);
    }

    public function testDisjointAndConvergentEditsCanSave(): void
    {
        $original = $this->baseline();
        $this->stored['name'] = 'Identical edit';
        $this->stored['description'] = 'Current';
        $post = ['product' => ['name' => 'Identical edit', 'description' => 'Original description', 'price' => '47.85']];
        self::assertSame([], $this->revisions->merge($this->product, $this->form(), $original, $post));
        self::assertSame(['name' => 'Identical edit', 'description' => 'Current', 'price' => '47.85'], $post['product']);
    }

    public function testUnchangedScopedOverrideStaysOmittedAndExplicitOverrideIsAChange(): void
    {
        $form = $this->form();
        $form['groups'][0]['fields'][0]['inherit'] = ['checked' => true, 'defaultValue' => 'Original'];
        $original = $this->baseline($form);
        $form['groups'][0]['fields'][0]['value'] = 'New store name';
        $form['groups'][0]['fields'][0]['inherit']['checked'] = false;
        $untouched = ['product' => ['price' => '47.85']];
        self::assertSame([], $this->revisions->merge($this->product, $form, $original, $untouched));
        self::assertSame(['product' => ['price' => '47.85']], $untouched);
        $changed = ['product' => ['name' => 'My store name'], 'use_default' => ['name' => '0']];
        self::assertSame(['Name'], $this->revisions->merge($this->product, $form, $original, $changed));
        self::assertSame('My store name', $changed['product']['name']);
    }

    public function testReadOnlyReviewShowsEditedFieldsAndOmitsTransportValues(): void
    {
        $post = [
            'form_key' => 'secret', 'hyva_admin_product_draft' => 'proof', 'links' => [],
            'product' => ['name' => 'New name', 'price' => '20.25', 'stock_data' => ['qty' => '15'], 'internal' => 'hidden'],
        ];
        $view = $this->revisions->reviewData(42, 0, $post, $this->baseline(), true);
        self::assertSame([['label' => 'Name', 'value' => 'New name']], $view['edited']);
        self::assertSame(['stock_data' => ['qty' => '15'], 'links' => []], $view['assignments']);
    }

    public function testUntouchedCheckboxUsesTheUncheckedValueSubmittedByTheBrowser(): void
    {
        $form = $this->form();
        $field = &$form['groups'][0]['fields'][0];
        $field['type'] = 'checkbox';
        $field['valueMap'] = ['true' => '1', 'false' => '0'];
        $field['value'] = null;
        $baseline = $this->baseline($form);
        $post = ['product' => ['name' => '0']];
        self::assertSame([], $this->revisions->reviewData(42, 0, $post, $baseline, true)['edited']);
        $field['value'] = '1';
        self::assertSame([], $this->revisions->merge($this->product, $form, $baseline, $post));
        self::assertSame('1', $post['product']['name']);
    }

    private function baseline(?array $form = null): array
    {
        $token = $this->revisions->issue($this->product, $form ?? $this->form());
        return $this->revisions->read($this->product, $token);
    }

    private function form(): array
    {
        $fields = [];
        foreach ($this->stored as $code => $value) {
            $fields[] = ['name' => "product[$code]", 'type' => 'input', 'value' => $value, 'label' => ucfirst($code)];
        }
        return ['structuralRevision' => 'assignments', 'groups' => [['fields' => $fields]]];
    }
}
