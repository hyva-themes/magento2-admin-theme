<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Plugin;

use Hyva\AdminCompatibility\Model\Product\EditConflictDraft;
use Hyva\AdminCompatibility\Model\Product\EditRevision;
use Hyva\AdminCompatibility\Model\Product\Form;
use Hyva\AdminCompatibility\Model\Product\RejectedSave;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSave;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSaveRequest;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\Normaliser;
use Hyva\AdminCompatibility\Plugin\ProductEditSave;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Catalog\Controller\Adminhtml\Product\Builder;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ProductEditSaveTest extends TestCase
{
    /**
     * A configurations change posts the options it applies (attributes). Magento's builder would apply them to the
     * product it builds, so the stored product is built without them; Magento's save then gets the whole post.
     */
    public function testComparesAConfigurationsChangeAgainstTheStoredProductAndSavesTheWholePost(): void
    {
        $original = [
            EditRevision::FIELD => 'token',
            'product' => ['name' => 'Chair'],
            'attributes' => ['154', '150'],
            'affect_configurable_product_attributes' => '1',
        ];
        $post = $original;
        $request = $this->createStub(Http::class);
        $request->method('isPost')->willReturn(true);
        $request->method('getParam')->willReturnCallback(static fn ($key, $default = null) => $key === 'id' ? '98' : $default);
        $request->method('getPostValue')->willReturnCallback(static function () use (&$post) {
            return $post;
        });
        $request->method('setPostValue')->willReturnCallback(static function ($value) use (&$post, $request) {
            $post = $value;
            return $request;
        });
        $action = $this->createStub(Save::class);
        $action->method('getRequest')->willReturn($request);

        $built = null;
        $product = $this->createStub(Product::class);
        $builder = $this->createStub(Builder::class);
        $builder->method('build')->willReturnCallback(static function () use (&$post, &$built, $product) {
            $built = $post;
            return $product;
        });
        $revisions = $this->createStub(EditRevision::class);
        $revisions->method('read')->willReturn(['structure' => 's1']);
        $revisions->method('merge')->willReturn([]);
        $revisions->method('issue')->willReturn('next');
        $form = $this->createStub(Form::class);
        $form->method('prepare')->willReturn(['structuralRevision' => 's1']);

        $saved = null;
        $result = $this->createStub(Redirect::class);
        $returned = $this->plugin($revisions, $builder, $form, $request)->aroundExecute(
            $action,
            static function () use (&$post, &$saved, $result) {
                $saved = $post;
                return $result;
            }
        );

        self::assertSame($result, $returned);
        $expected = $original;
        unset($expected[EditRevision::FIELD]);
        $stored = $expected;
        unset($stored['attributes']);
        self::assertSame($stored, $built);
        self::assertSame($expected, $saved);
        // The request's post is as it came once the save is done.
        self::assertSame($original, $post);
    }

    private function plugin(EditRevision $revisions, Builder $builder, Form $form, Http $request): ProductEditSave
    {
        $save = new NativeSave($request, new Normaliser());
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(0);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $formKey = $this->createStub(Validator::class);
        $formKey->method('validate')->willReturn(true);
        $locks = $this->createStub(LockManagerInterface::class);
        $locks->method('lock')->willReturn(true);
        return new ProductEditSave(
            $revisions,
            $builder,
            $this->createStub(PageFactory::class),
            $stores,
            $form,
            $this->createStub(EditConflictDraft::class),
            $this->createStub(RejectedSave::class),
            $this->createStub(DataPersistorInterface::class),
            $this->createStub(RedirectFactory::class),
            $this->createStub(ManagerInterface::class),
            $formKey,
            $this->createStub(LoggerInterface::class),
            $locks,
            $this->createStub(CurrentTheme::class),
            new NativeSaveRequest($request, $save),
            $save
        );
    }
}
