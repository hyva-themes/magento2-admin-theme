<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\Config;

use Hyva\AdminShell\Model\Config\AdminDesignComment;
use Magento\Framework\Module\Manager;
use PHPUnit\Framework\TestCase;

class AdminDesignCommentTest extends TestCase
{
    public function testNamesAdminDesignOnlyWhereTheMageOsSwitcherIsEnabled(): void
    {
        $this->assertStringContainsString('Admin Design', $this->comment(true)->getCommentText('1'));
        $this->assertStringContainsString('original admin', $this->comment(true)->getCommentText('0'));
        $this->assertSame('', $this->comment(false)->getCommentText('1'));
    }

    private function comment(bool $switcher): AdminDesignComment
    {
        $modules = $this->createMock(Manager::class);
        $modules->method('isEnabled')->with(AdminDesignComment::SWITCHER_MODULE)->willReturn($switcher);

        return new AdminDesignComment($modules);
    }
}
