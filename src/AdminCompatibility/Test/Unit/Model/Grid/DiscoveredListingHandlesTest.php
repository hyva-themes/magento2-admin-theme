<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\DiscoveredListing;
use Magento\Framework\View\Result\Page;
use PHPUnit\Framework\TestCase;

class DiscoveredListingHandlesTest extends TestCase
{
    public function testComponentOverlayFollowsSharedAndRegisteredHandles(): void
    {
        $listing = new DiscoveredListing(['hyva_form_listing' => 'vendor_shared_presentation']);
        $listing->recordController('hyva_form_builder_forms_index', 'Hyva_FormBuilder::form_view');
        $listing->prepare('hyva_form_listing', [], ['replaced' => ['hyva_form_listing']]);

        $page = $this->createMock(Page::class);
        $page->expects(self::once())->method('addHandle')->with([
            'hyva_admin_discovered_grid',
            'vendor_shared_presentation',
            'hyva_admin_native_grid_hyva_form_listing',
            'hyva_admin_grid_component_' . hash('sha256', 'hyva_form_listing'),
        ]);
        $listing->bind($page, 'hyva_form_builder_forms_index');
    }
}
