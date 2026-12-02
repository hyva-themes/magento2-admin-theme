<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

class Entry
{
    /**
     * @param string[] $scan
     * @param string[] $inputs
     */
    public function __construct(
        public readonly string $module,
        public readonly string $root,
        public readonly ?string $source,
        public readonly ?string $asset,
        public readonly array $scan,
        public readonly array $inputs
    ) {
    }

    public function getAssetIdentifier(): ?string
    {
        return $this->asset === null ? null : $this->module . '::' . $this->asset;
    }
}
