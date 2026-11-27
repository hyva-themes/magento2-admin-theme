<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminFoundation\ViewModel\OriginalPage;

class AssetGridOriginalPage extends OriginalPage
{
    private array $listingQuery = [];

    public function setListingQuery(array $query): void
    {
        $this->listingQuery = $query;
    }

    protected function getQuery(): array
    {
        $query = parent::getQuery();

        return isset($this->listingQuery['filters']['asset_id']) ? array_replace($query, $this->listingQuery) : $query;
    }
}
