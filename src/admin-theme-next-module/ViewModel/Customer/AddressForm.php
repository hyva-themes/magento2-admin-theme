<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Hyva\AdminThemeNext\ViewModel\Customer;

use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Exposes the directory data the customer address form needs to drive
 * region cascading client-side without RequireJS / KO. Used by the
 * `<insertForm>` template that hosts `customer_address_form`.
 */
class AddressForm implements ArgumentInterface
{
    public function __construct(
        private readonly DirectoryHelper $directoryHelper,
    ) {
    }

    /**
     * JSON map of `{ "<countryId>": { "<regionId>": {code, name}, ... }, "config": {...} }`.
     * Returns "{}" when the helper produced no payload.
     */
    public function getRegionDataJson(): string
    {
        $json = (string) $this->directoryHelper->getRegionJson();
        return $json !== '' ? $json : '{}';
    }
}
