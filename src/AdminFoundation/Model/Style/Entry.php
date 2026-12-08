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
     * @param array<string, string[]> $scan absolute file, directory or glob => file extensions to read (empty: all
     *     files; for a glob, the files it matches; `["*"]`: all files below the folders a glob matches)
     * @param string[] $inputs other files that change the build, relative to the root
     * @param string[] $exclude absolute files, directories or globs that are not read
     * @param string[] $safelist class names compiled whether or not a scanned file uses them (brace expansion allowed)
     */
    public function __construct(
        public readonly string $module,
        public readonly string $root,
        public readonly ?string $source,
        public readonly array $scan,
        public readonly array $inputs,
        public readonly array $exclude = [],
        public readonly array $safelist = []
    ) {
    }
}
