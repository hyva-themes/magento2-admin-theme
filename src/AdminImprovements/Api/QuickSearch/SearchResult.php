<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Api\QuickSearch;

final readonly class SearchResult
{
    /** @param list<string> $context */
    private function __construct(
        public string $title,
        public array $context,
        public ?string $type,
        public ?string $url,
        public ?string $action,
        public bool $global = false
    ) {
    }

    /** @param list<string> $context */
    public static function link(string $title, string $url, array $context = [], ?string $type = null): self
    {
        return new self($title, $context, $type, $url, null);
    }

    /** @param list<string> $context */
    public static function action(
        string $title,
        string $action,
        array $context = [],
        ?string $type = null,
        bool $global = false
    ): self {
        return new self($title, $context, $type, null, $action, $global);
    }
}
