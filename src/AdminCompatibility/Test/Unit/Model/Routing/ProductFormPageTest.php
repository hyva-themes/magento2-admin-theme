<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Routing;

use Hyva\AdminCompatibility\Model\Product\EditConflictDraft;
use Hyva\AdminCompatibility\Model\Product\EditRevision;
use Hyva\AdminCompatibility\Model\Product\Form;
use Hyva\AdminCompatibility\Model\Product\RejectedSave;
use Hyva\AdminCompatibility\Model\Routing\ProductFormPage;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Builder;
use Magento\Catalog\Model\Product;
use Magento\Eav\Api\AttributeSetRepositoryInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use Magento\InventoryConfigurationApi\Model\IsSourceItemManagementAllowedForProductTypeInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class ProductFormPageTest extends TestCase
{
    public function testAProductWithLockedAttributesStaysOnMagentosPage(): void
    {
        // Adobe Commerce locks a product's attributes for a role limited to some of the product's websites.
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects($this->once())->method('record')
            ->with('product-editor-locked-attributes', ['productType' => 'simple']);

        $this->assertTrue($this->page(['website_ids', 'name'], $diagnostics)->prepare($this->request()));
    }

    public function testAProductWithoutLockedAttributesIsNotHeldBackByThem(): void
    {
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects($this->atLeastOnce())->method('record')
            ->with($this->logicalNot($this->equalTo('product-editor-locked-attributes')));

        $this->page([], $diagnostics)->prepare($this->request());
    }

    public function testOnlyTheWebsitesLockedLeavesTheProductToTheNativePage(): void
    {
        // Adobe Commerce locks the websites alone for a limited role that has the product's every website.
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects($this->atLeastOnce())->method('record')
            ->with($this->logicalNot($this->equalTo('product-editor-locked-attributes')));

        $this->page(['website_ids'], $diagnostics)->prepare($this->request());
    }

    public function testADraftFromMagentosPageIsLeftInTheSessionForAnExistingProduct(): void
    {
        // Magento's product form applies its session draft only to a new product (Eav::modifyData); another
        // product, or the same one, opens with its saved values, and the draft stays for the next new product.
        $diagnostics = $this->createMock(FallbackDiagnostics::class);
        $diagnostics->expects($this->never())->method('record');
        $drafts = $this->createMock(DataPersistorInterface::class);
        $drafts->method('get')->with('catalog_product')->willReturn(['product' => ['name' => 'Other product']]);
        $drafts->expects($this->never())->method('clear');
        $drafts->expects($this->never())->method('set');
        $rejected = $this->createMock(RejectedSave::class);
        $rejected->method('isMarked')->willReturn(false);
        $rejected->method('appliesTo')->willReturn(true);
        $rejected->expects($this->never())->method('restore');
        $rejected->method('addProof')->willReturnArgument(1);
        $form = $this->createMock(Form::class);
        $form->method('prepare')->willReturn(['groups' => [], 'scoped' => true]);

        $page = $this->page([], $diagnostics, $drafts, $rejected, $form);
        self::assertTrue($page->prepare($this->request('1')));
        self::assertTrue($page->getPrepared()['native']);
    }

    private function page(
        array $locked,
        FallbackDiagnostics $diagnostics,
        ?DataPersistorInterface $drafts = null,
        ?RejectedSave $rejected = null,
        ?Form $form = null
    ): ProductFormPage {
        $product = $this->createMock(Product::class);
        $product->method('getTypeId')->willReturn('simple');
        $product->method('getName')->willReturn('Throwaway');
        $product->method('getAttributeSetId')->willReturn(4);
        $product->method('getStoreIds')->willReturn([1]);
        $product->method('isReadonly')->willReturn(false);
        $product->method('getLockedAttributes')->willReturn($locked);
        $builder = $this->createMock(Builder::class);
        $builder->method('build')->willReturn($product);
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->method('getById')->willReturn($product);
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(0);
        $stores = $this->createMock(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        // Stops the preparation right after the checks this test is about, as Magento's page would be shown.
        $inventory = $this->createMock(IsSingleSourceModeInterface::class);
        $inventory->method('execute')->willThrowException(new \RuntimeException('stop'));

        return new ProductFormPage(
            $products,
            $builder,
            $stores,
            $form ?? $this->createMock(Form::class),
            $authorization,
            $inventory,
            $drafts ?? $this->createMock(DataPersistorInterface::class),
            $this->createMock(LoggerInterface::class),
            $this->createMock(AttributeSetRepositoryInterface::class),
            $this->createMock(EavConfig::class),
            $this->createMock(Registry::class),
            $rejected ?? $this->createMock(RejectedSave::class),
            $this->createMock(EditRevision::class),
            $this->createMock(EditConflictDraft::class),
            $this->createMock(IsSourceItemManagementAllowedForProductTypeInterface::class),
            $diagnostics
        );
    }

    private function request(string $store = '0'): RequestInterface
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnMap([
            ['id', null, '231'],
            ['store', 0, $store],
            ['set', null, null],
            ['type', null, null],
        ]);
        $request->method('getActionName')->willReturn('edit');
        return $request;
    }
}
