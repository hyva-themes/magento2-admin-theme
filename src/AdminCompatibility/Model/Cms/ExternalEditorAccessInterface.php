<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

interface ExternalEditorAccessInterface
{
    public function canOpen(string $type): bool;

    public function canCreate(string $type): bool;
}
