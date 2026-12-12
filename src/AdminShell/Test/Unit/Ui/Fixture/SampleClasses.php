<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Ui\Fixture;

use Hyva\AdminShell\Ui\ControlClasses as Controls;

/** A class-string holder for StylesTest. */
class SampleClasses
{
    private const BASE = 'rounded-panel border border-line';
    public const PART = 'bg-subtle p-5';
    // A composite: overriding BASE or PART reaches it.
    public const CARD = self::BASE . ' ' . self::PART . ' text-ink';
    /** Built from another holder's constant. */
    public const ERROR = Controls::HELP_ERROR . ' mt-1';
    /** The same look as another style: an override of that style reaches it. */
    public const HINT = Controls::HELP;
    public const QUOTED = "flex gap-2";
    public const SIZES = ['small' => 'p-1'];
    public const A = 'grid', B = self::A . ' gap-4';
    /** An icon name, not classes. @not-a-style */
    public const ICON = 'files/file';
}
