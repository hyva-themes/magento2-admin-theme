<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

final class NativeSection
{
    /**
     * @param array $data passed to the template as the block's "section" data
     * @param string[] $recordKeys provider record keys whose inputs the template posts itself
     * @param string[] $handles layout handles to add to the page, for the section's script or styles
     */
    public function __construct(
        public readonly string $template,
        public readonly array $data = [],
        public readonly array $recordKeys = [],
        public readonly ?string $label = null,
        public readonly array $handles = []
    ) {
    }
}
