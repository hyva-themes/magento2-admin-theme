<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Api\QuickSearch;

class SearchResult
{
    /** @param list<string> $context */
    private function __construct(
        public readonly string $title,
        public readonly array $context,
        public readonly ?string $type,
        public readonly ?string $url,
        public readonly ?string $action,
        public readonly bool $global = false,
        public readonly ?string $pinId = null
    ) {
    }

    /** @param list<string> $context */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Public factory for Quick Search providers.
    public static function link(
        string $title,
        string $url,
        array $context = [],
        ?string $type = null,
        ?string $pinId = null
    ): self {
        return new self($title, $context, $type, $url, null, pinId: $pinId);
    }

    /** @param list<string> $context */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Public factory for Quick Search providers.
    public static function action(
        string $title,
        string $action,
        array $context = [],
        ?string $type = null,
        bool $global = false
    ): self {
        return new self($title, $context, $type, null, $action, $global, $action);
    }
}
