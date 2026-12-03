<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

/**
 * A module or theme that contributes to the admin stylesheet.
 */
class Entry
{
    /**
     * @param string|null $source stylesheet imported into the build, relative to the root
     * @param array<string, string[]> $scan absolute file or directory => file extensions to read (empty: all files)
     * @param string[] $inputs other files that change the build, relative to the root
     */
    public function __construct(
        public readonly string $module,
        public readonly string $root,
        public readonly ?string $source,
        public readonly array $scan,
        public readonly array $inputs
    ) {
    }
}
