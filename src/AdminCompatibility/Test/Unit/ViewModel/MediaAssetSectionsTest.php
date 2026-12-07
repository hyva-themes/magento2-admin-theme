<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\ViewModel\MediaAssetSections;
use Magento\Framework\AuthorizationInterface;
use PHPUnit\Framework\TestCase;

class MediaAssetSectionsTest extends TestCase
{
    public function testSectionsFollowTheirAclResource(): void
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnMap([['Vendor::stock', null, false], ['Vendor::other', null, true]]);
        $sections = new MediaAssetSections($authorization, [
            'adobe_stock' => ['label' => 'Adobe Stock', 'aclResource' => 'Vendor::stock'],
            'licence' => ['label' => 'Licence', 'aclResource' => 'Vendor::other'],
            'open' => ['label' => 'Open'],
            'Bad Key' => ['label' => 'Bad'],
            'unlabelled' => [],
        ]);

        $this->assertSame(
            [['key' => 'licence', 'label' => 'Licence'], ['key' => 'open', 'label' => 'Open']],
            $sections->getSections()
        );
    }
}
