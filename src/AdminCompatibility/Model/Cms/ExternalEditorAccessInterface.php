<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

interface ExternalEditorAccessInterface
{
    public function canOpen(string $type): bool;

    public function canCreate(string $type): bool;
}
