<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

interface IntegrationSnapshotInterface
{
    public function getSnapshot(int $integrationId): array;
}
