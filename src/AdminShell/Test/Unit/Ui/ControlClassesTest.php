<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Ui;

use Hyva\AdminShell\Ui\ControlClasses;
use PHPUnit\Framework\TestCase;

class ControlClassesTest extends TestCase
{
    public function testAnAddonDropsTheTextCursorWhileItsInputIsDisabled(): void
    {
        $classes = static fn (string $value): array => explode(' ', $value);

        $this->assertContains('group/input-group', $classes(ControlClasses::INPUT_GROUP));
        foreach (['before' => ControlClasses::ADDON_BEFORE, 'after' => ControlClasses::ADDON_AFTER] as $side => $addon) {
            $this->assertContains('cursor-text', $classes($addon), "The $side addon invites the caret.");
            $this->assertContains(
                'group-has-[.ha-input:disabled]/input-group:cursor-not-allowed',
                $classes($addon),
                "The $side addon of a disabled input shows not-allowed, as the input does."
            );
        }
    }
}
