<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Plugin;

use Hyva\AdminCompatibility\Model\Product\EditConflictDraft;
use Hyva\AdminCompatibility\Model\Product\EditRevision;
use Hyva\AdminCompatibility\Model\Product\Form;
use Hyva\AdminCompatibility\Model\Product\RejectedSave;
use Hyva\AdminCompatibility\Plugin\ProductEditSave;
use Magento\Backend\Model\View\Result\Page;
use Magento\Catalog\Controller\Adminhtml\Product\Builder;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ProductEditSaveTest extends TestCase
{
    #[DataProvider('unrestorableDrafts')]
    public function testUnrestorableConflictsOpenTheReviewWithoutQueuingARedirect(bool $supportedType): void
    {
        $post = [EditRevision::FIELD => 'proof', 'product' => ['name' => 'Draft name']];
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturnMap([['id', null, 42], ['store', 0, 3]]);
        $request->method('isPost')->willReturn(true);
        $request->method('getPostValue')->willReturn($post);
        $save = $this->createStub(Save::class);
        $save->method('getRequest')->willReturn($request);
        $validator = $this->createStub(Validator::class);
        $validator->method('validate')->willReturn(true);
        $locks = $this->createStub(LockManagerInterface::class);
        $locks->method('lock')->willReturn(true);
        $builder = $this->createStub(Builder::class);
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(42);
        $builder->method('build')->willReturn($product);
        $revisions = $this->createStub(EditRevision::class);
        $revisions->method('read')->willReturn(['structure' => 'current']);
        $revisions->method('merge')->willReturn(['Product Name']);
        $form = $this->createStub(Form::class);
        $form->method('prepare')->willReturn(['structuralRevision' => 'current']);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($this->createStub(StoreInterface::class));
        $drafts = $this->createStub(DataPersistorInterface::class);
        $rejected = $this->createMock(RejectedSave::class);
        $rejected->method('appliesTo')->willReturn($supportedType);
        $rejected->expects($supportedType ? self::once() : self::never())->method('restore')->willReturn(null);
        $queue = $this->createMock(EditConflictDraft::class);
        $queue->expects(self::never())->method('keep');

        $page = $this->createMock(Page::class);
        $page->expects(self::once())->method('setHttpResponseCode')->with(409);
        $page->method('addContent')->willReturnSelf();
        $config = $this->createStub(Config::class);
        $config->method('getTitle')->willReturn($this->createStub(Title::class));
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($this->createStub(Template::class));
        $page->method('getConfig')->willReturn($config);
        $page->method('getLayout')->willReturn($layout);
        $pages = $this->createStub(PageFactory::class);
        $pages->method('create')->willReturn($page);
        $plugin = (new ObjectManager($this))->getObject(ProductEditSave::class, [
            'revisions' => $revisions, 'builder' => $builder, 'pages' => $pages, 'stores' => $stores, 'form' => $form,
            'conflictDraft' => $queue, 'rejected' => $rejected, 'drafts' => $drafts, 'formKey' => $validator, 'locks' => $locks,
        ]);
        self::assertSame($page, $plugin->aroundExecute($save, static fn () => self::fail('Stale edit reached Magento save')));
    }

    public static function unrestorableDrafts(): array
    {
        return ['unsupported scoped product type' => [false], 'unsupported draft on supported type' => [true]];
    }
}
