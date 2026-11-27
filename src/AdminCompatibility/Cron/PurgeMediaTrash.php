<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Cron;

use Hyva\AdminCompatibility\Model\MediaGallery\Trash;

class PurgeMediaTrash
{
    public function __construct(private readonly Trash $trash)
    {
    }

    public function execute(): void
    {
        $this->trash->purgeExpired();
    }
}
