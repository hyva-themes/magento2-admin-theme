<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\BulkInventory;

use Magento\InventoryApi\Api\Data\SourceInterface;
use Magento\InventoryCatalogAdminUi\ViewModel\SourcesSelection;

class Sources
{
    public function getChoices(SourcesSelection $selection, string $mode): array
    {
        return match ($mode) {
            'unassign' => ['sources' => $this->options($selection->getAssignedSources())],
            'transfer' => [
                'origin' => $this->options($selection->getAssignedSources()),
                'destination' => $this->options($selection->getSources()),
            ],
            default => ['sources' => $this->options($selection->getSources())],
        };
    }

    private function options(array $sources): array
    {
        $options = [];
        foreach ($sources as $source) {
            if (!$source instanceof SourceInterface || $source->getSourceCode() === '') {
                throw new \UnexpectedValueException('Unexpected inventory source.');
            }
            $options[] = ['value' => $source->getSourceCode(), 'label' => $source->getName()];
        }

        return $options;
    }
}
