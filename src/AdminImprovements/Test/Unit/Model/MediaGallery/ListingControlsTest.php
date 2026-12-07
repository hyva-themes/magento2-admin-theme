<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Test\Unit\Model\MediaGallery;

use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminImprovements\Model\MediaGallery\ListingControls;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use PHPUnit\Framework\TestCase;

class ListingControlsTest extends TestCase
{
    private const STOCK = 'Vendor\Stock\SearchButton';
    private const LICENSE = 'Vendor_Stock/js/licenseImage';

    public function testCoreButtonsNeedNoHandOff(): void
    {
        $this->assertSame([], $this->controls()->handOffButtons(ListingControls::CORE_BUTTONS));
    }

    public function testMissingCoreButtonKeepsTheOriginalPage(): void
    {
        $buttons = ListingControls::CORE_BUTTONS;
        unset($buttons['create_folder']);

        $this->assertNull($this->controls()->handOffButtons($buttons));
    }

    public function testButtonWithoutDataIsInert(): void
    {
        $buttons = ListingControls::CORE_BUTTONS + ['search_stock' => self::STOCK];

        $this->assertSame([], $this->controls([])->handOffButtons($buttons));
    }

    public function testButtonDeniedByAclIsInert(): void
    {
        $buttons = ListingControls::CORE_BUTTONS + ['search_stock' => self::STOCK];
        $data = ['label' => 'Search Stock', 'aclResource' => 'Vendor_Stock::search'];

        $this->assertSame([], $this->controls($data, false)->handOffButtons($buttons));
    }

    public function testUndeclaredVisibleButtonKeepsTheOriginalPage(): void
    {
        $buttons = ListingControls::CORE_BUTTONS + ['search_stock' => self::STOCK];

        $this->assertNull($this->controls(['label' => 'Search Stock'])->handOffButtons($buttons));
    }

    public function testDeclaredVisibleButtonIsHandedOff(): void
    {
        $buttons = ListingControls::CORE_BUTTONS + ['search_stock' => self::STOCK];
        $controls = $this->controls(['label' => 'Search Stock'], true, ['search_stock' => ['ready' => ['panel']]]);

        $this->assertSame(['search_stock' => 'Search Stock'], $controls->handOffButtons($buttons));
    }

    public function testOverlayColumnsAreSupportedAndOtherVisibleColumnsAreNot(): void
    {
        $columns = [
            'thumbnail_url' => ['visible' => true, 'component' => 'Magento_MediaGalleryUi/js/grid/columns/image'],
            'title' => ['visible' => false, 'component' => 'Magento_Ui/js/grid/columns/column'],
            'overlay' => ['visible' => true, 'component' => 'Magento_Ui/js/grid/columns/overlay'],
        ];

        $this->assertSame(['overlay'], $this->controls()->overlayColumns($columns));
        $columns['title']['visible'] = true;
        $this->assertNull($this->controls()->overlayColumns($columns));
    }

    public function testImageComponentMustBeDeclared(): void
    {
        $this->assertTrue($this->controls()->supportsImages('Magento_MediaGalleryUi/js/grid/columns/image', [['id' => 1]]));
        $this->assertFalse($this->controls()->supportsImages('Vendor_Other/js/image', [['id' => 1]]));
    }

    public function testItemWithAnOriginalOnlyActionKeepsTheOriginalPage(): void
    {
        $controls = $this->controls();

        $this->assertTrue($controls->supportsImages(self::LICENSE, [['id' => 1, 'overlay' => '']]));
        $this->assertFalse($controls->supportsImages(self::LICENSE, [['id' => 1, 'overlay' => ''], ['id' => 2, 'overlay' => 'Unlicensed']]));
    }

    public function testOnlyDeclaredButtonsArePressed(): void
    {
        $controls = $this->controls([], true, ['search_stock' => ['ready' => ['panel', 'grid', 5]]]);

        $this->assertSame(['panel', 'grid'], $controls->pressReadiness('search_stock'));
        $this->assertNull($controls->pressReadiness('delete_folder'));
        $this->assertNull($controls->pressReadiness(['search_stock']));
    }

    private function controls(array $buttonData = [], bool $allowed = true, array $originalButtons = []): ListingControls
    {
        $provider = $this->createStub(ButtonProviderInterface::class);
        $provider->method('getButtonData')->willReturn($buttonData);
        $providers = $this->createStub(ButtonProviderFactory::class);
        $providers->method('create')->willReturn($provider);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);

        return new ListingControls($providers, $authorization, $this->createStub(FallbackDiagnostics::class), $originalButtons, [
            'media_gallery' => ['component' => 'Magento_MediaGalleryUi/js/grid/columns/image'],
            'license' => ['component' => self::LICENSE, 'originalActionField' => 'overlay'],
        ]);
    }
}
