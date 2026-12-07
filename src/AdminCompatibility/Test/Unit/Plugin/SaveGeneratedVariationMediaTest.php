<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Plugin;

use Hyva\AdminCompatibility\Model\Product\ConfigurableConversion;
use Hyva\AdminCompatibility\Model\Product\ConfigurableLinks;
use Hyva\AdminCompatibility\Model\Product\Configurations;
use Hyva\AdminCompatibility\Model\Product\VariationMediaStage;
use Hyva\AdminCompatibility\Plugin\SaveGeneratedVariationMedia;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class SaveGeneratedVariationMediaTest extends TestCase
{
    private const NEW_ROW = ['newProduct' => 1, 'sku' => 'TEE-Navy-M', 'image' => '/a/b/navy.jpg.tmp'];

    private ?array $claimed = null;

    public function testAddedVariationsOfASavedConfigurableClaimOnlyTheNewRows(): void
    {
        $result = $this->save(7, 'configurable', [
            ConfigurableLinks::PROOF => 'links',
            Configurations::ASSOCIATED => '[11,12]',
            Configurations::MATRIX => json_encode([
                ['id' => 11, 'newProduct' => 0, 'was_changed' => false],
                ['id' => 12, 'newProduct' => 0, 'was_changed' => false],
                self::NEW_ROW,
            ]),
        ]);

        self::assertSame('saved', $result);
        self::assertSame([self::NEW_ROW], $this->claimed);
    }

    public function testAChangedLinkedRowIsRejected(): void
    {
        $result = $this->save(7, 'configurable', [
            ConfigurableLinks::PROOF => 'links',
            Configurations::ASSOCIATED => '[11]',
            Configurations::MATRIX => json_encode([['id' => 11, 'newProduct' => 0, 'was_changed' => true], self::NEW_ROW]),
        ]);

        self::assertNotSame('saved', $result);
        self::assertNull($this->claimed);
    }

    public function testASavedConfigurableNeedsItsLinksProof(): void
    {
        $result = $this->save(7, 'configurable', [
            Configurations::ASSOCIATED => '[11]',
            Configurations::MATRIX => json_encode([['id' => 11, 'newProduct' => 0, 'was_changed' => false], self::NEW_ROW]),
        ]);

        self::assertNotSame('saved', $result);
    }

    public function testAVirtualProductConvertsLikeASimpleOne(): void
    {
        $result = $this->save(7, 'virtual', [
            ConfigurableConversion::PROOF => 'conversion',
            Configurations::ASSOCIATED => '[]',
            Configurations::MATRIX => json_encode([self::NEW_ROW]),
        ]);

        self::assertSame('saved', $result);
        self::assertSame([self::NEW_ROW], $this->claimed);
    }

    private function save(int $id, string $type, array $post): mixed
    {
        $post += [
            VariationMediaStage::FIELD => 'reference',
            'product' => ['attribute_set_id' => '4'],
            'new-variations-attribute-set-id' => '4',
        ];
        $request = $this->createStub(Http::class);
        $request->method('getPostValue')->willReturn($post);
        $request->method('getUserParam')->willReturnMap([['id', null, (string) $id], ['set', null, '4']]);
        $request->method('getParam')->willReturnMap([['id', null, (string) $id], ['store', null, '0'], ['type', null, $type]]);
        $save = $this->createStub(Save::class);
        $save->method('getRequest')->willReturn($request);
        $media = $this->createStub(VariationMediaStage::class);
        $media->method('claim')->willReturnCallback(function (string $reference, int $set, array $rows): bool {
            $this->claimed = $rows;
            return true;
        });
        $inventory = $this->createStub(IsSingleSourceModeInterface::class);
        $inventory->method('execute')->willReturn(true);
        $locks = $this->createStub(LockManagerInterface::class);
        $locks->method('lock')->willReturn(true);
        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $redirects = $this->createStub(RedirectFactory::class);
        $redirects->method('create')->willReturn($redirect);

        return (new SaveGeneratedVariationMedia(
            $media,
            $inventory,
            $locks,
            $this->createStub(ManagerInterface::class),
            $redirects
        ))->aroundExecute($save, static fn (): string => 'saved');
    }
}
