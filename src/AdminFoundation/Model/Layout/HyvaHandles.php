<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Layout;

class HyvaHandles
{
    public const REPLACEMENT_CONTENT = 'hyva_admin_replacement_content';
    public const COMPATIBILITY_SHELL = 'hyva_admin_compatibility_shell';

    public function for(array $handles, string $action): array
    {
        $overrides = [];
        foreach ($handles as $handle) {
            if (!str_starts_with($handle, 'hyva_') || $handle === $action || str_starts_with($handle, $action . '_')) {
                $overrides[] = 'hyva_' . $handle;
            }
        }

        return $overrides;
    }
}
