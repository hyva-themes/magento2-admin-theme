<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\LegacyMassActions;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Massaction;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;

class LegacyMassActionsTest extends TestCase
{
    private const CANCEL = 'https://admin.test/admin/invitations/index/massCancel/key/a/';
    private const RESEND = 'https://admin.test/admin/invitations/index/massResend/key/b/';

    public function testReadsAnUndeclaredGridsActionsFromMagentosBlock(): void
    {
        $model = $this->model([self::CANCEL => 'Vendor::cancel', self::RESEND => 'Vendor::resend'], ['Vendor::cancel']);
        $grid = $this->grid([
            'cancel' => ['label' => 'Discard Selected', 'url' => self::CANCEL, 'confirm' => 'Are you sure?'],
            'resend' => ['label' => 'Send Selected', 'url' => self::RESEND],
        ]);

        self::assertSame([
            'id' => 'invitation_id',
            'field' => 'invitations',
            'actions' => [
                'cancel' => ['url' => self::CANCEL, 'label' => 'Discard Selected', 'message' => 'Are you sure?', 'option' => []],
            ],
            'selectAll' => true,
        ], $model->prepare($grid));
    }

    public function testKeepsTheOriginalGridWhenAnActionsPermissionIsUnknown(): void
    {
        $model = $this->model([self::CANCEL => 'Vendor::cancel', self::RESEND => null], ['Vendor::cancel']);
        $grid = $this->grid([
            'cancel' => ['label' => 'Discard Selected', 'url' => self::CANCEL],
            'resend' => ['label' => 'Send Selected', 'url' => self::RESEND],
        ]);

        self::assertNull($model->prepare($grid));
    }

    public function testKeepsTheOriginalGridForAnActionWithUnknownSettings(): void
    {
        $model = $this->model([self::CANCEL => 'Vendor::cancel'], ['Vendor::cancel']);
        $grid = $this->grid(['cancel' => ['label' => 'Discard', 'url' => self::CANCEL, 'complete' => 'reloadGrid']]);

        self::assertNull($model->prepare($grid));
    }

    public function testKeepsTheOriginalGridWhenAChildFormIsNotUsedByAnAction(): void
    {
        $model = $this->model([self::CANCEL => 'Vendor::cancel'], ['Vendor::cancel']);
        $grid = $this->grid(['cancel' => ['label' => 'Discard', 'url' => self::CANCEL]], ['grid.massaction.status']);

        self::assertNull($model->prepare($grid));
    }

    private function model(array $resources, array $allowed): LegacyMassActions
    {
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('getResource')->willReturnCallback(
            static fn (string $url, string $method): ?string => $method === 'POST' ? ($resources[$url] ?? null) : null
        );
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => in_array($resource, $allowed, true)
        );

        return new LegacyMassActions($authorization, $actions);
    }

    private function grid(array $items, array $children = []): Grid
    {
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getChildNames')->willReturn($children);
        $layout->method('getElementAlias')->willReturn('status');
        $block = (new \ReflectionClass(Massaction::class))->newInstanceWithoutConstructor();
        $block->setData([
            'form_field_name' => 'invitations',
            'massaction_id_field' => 'invitation_id',
            'use_select_all' => '1',
        ]);
        $block->setTemplate('Magento_Backend::widget/grid/massaction.phtml');
        $block->setNameInLayout('grid.massaction');
        $prepared = [];
        foreach ($items as $id => $data) {
            $prepared[$id] = new DataObject($data + ['id' => $id]);
        }
        (fn () => $this->_items = $prepared)->call($block);
        $grid = $this->createStub(Grid::class);
        $grid->method('getMassactionBlock')->willReturn($block);
        $grid->method('getLayout')->willReturn($layout);
        $grid->method('getNameInLayout')->willReturn('invitation.grid');

        return $grid;
    }
}
