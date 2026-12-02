<?php

declare(strict_types=1);

namespace HyvaPrototype\Placement\Ui;

use Hyva\LinkedProducts\Ui\DataProvider\Group\GroupFormDataProvider;

class GeneralGroupDataProvider extends GroupFormDataProvider
{
    public function getMeta(): array
    {
        $meta = parent::getMeta();
        unset($meta['linked']); // The fixture omits the linked-products picker fieldset.
        return $meta;
    }
}
