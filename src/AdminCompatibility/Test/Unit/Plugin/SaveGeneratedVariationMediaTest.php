<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Plugin;

use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSaveRequest;
use Hyva\AdminCompatibility\Model\Product\VariationMediaStage;
use Hyva\AdminCompatibility\Plugin\SaveGeneratedVariationMedia;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use PHPUnit\Framework\TestCase;

class SaveGeneratedVariationMediaTest extends TestCase
{
    private const NEW_ROW = ['id' => null, 'newProduct' => 1, 'sku' => 'chair-Leather'];

    public function testTakesTheGeneratedRowsAfterUnchangedLinks(): void
    {
        $rows = [['id' => 7, 'newProduct' => 0, 'was_changed' => false], self::NEW_ROW];
        self::assertSame([self::NEW_ROW], $this->newRows($rows, '[7]'));
    }

    public function testTakesTheGeneratedRowsAfterTheVariantsEditConfigurationsKeeps(): void
    {
        $kept = ['id' => '7', 'sku' => 'chair-Linen', 'newProduct' => 0, 'was_changed' => true, 'canEdit' => 1];
        self::assertSame([self::NEW_ROW], $this->newRows([$kept, self::NEW_ROW], '["7"]'));
    }

    public function testAcceptsEditConfigurationsKeepingNoVariant(): void
    {
        self::assertSame([self::NEW_ROW], $this->newRows([self::NEW_ROW], '[]'));
    }

    public function testRejectsLinksThatDoNotLeadTheMatrix(): void
    {
        $kept = ['id' => '7', 'newProduct' => 0, 'was_changed' => true];
        self::assertNull($this->newRows([self::NEW_ROW, $kept], '["7"]'));
        self::assertNull($this->newRows([['id' => '8', 'newProduct' => 0, 'was_changed' => true]], '["7"]'));
        self::assertNull($this->newRows([['id' => '7', 'newProduct' => 1, 'was_changed' => true]], '["7"]'));
        self::assertNull($this->newRows([['id' => '7', 'newProduct' => 0, 'was_changed' => false]], '["7"]'));
        self::assertNull($this->newRows([self::NEW_ROW], 'not json'));
    }

    private function newRows(array $rows, string $associated): ?array
    {
        $plugin = new SaveGeneratedVariationMedia(
            $this->createStub(VariationMediaStage::class),
            $this->createStub(IsSingleSourceModeInterface::class),
            $this->createStub(LockManagerInterface::class),
            $this->createStub(ManagerInterface::class),
            $this->createStub(RedirectFactory::class),
            $this->createStub(NativeSaveRequest::class)
        );
        return (new \ReflectionMethod($plugin, 'newRows'))->invoke($plugin, $rows, $associated);
    }
}
