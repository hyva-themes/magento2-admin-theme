<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\Product\SelectorFields;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Data for the shared product selector's template. A page renders that template once, however many pickers it has.
 */
class ProductSelector implements ArgumentInterface
{
    private bool $rendered = false;

    public function __construct(
        private readonly SelectorFields $fields
    ) {
    }

    /** True the first time a page asks, so the template is rendered once. */
    public function claim(): bool
    {
        if ($this->rendered) {
            return false;
        }

        return $this->rendered = true;
    }

    /**
     * @return array{types: array<string, string>, statuses: array<string, string>, visibilities: array<string, string>}
     */
    public function options(): array
    {
        return [
            'types' => $this->fields->typeOptions(),
            'statuses' => $this->fields->statusOptions(),
            'visibilities' => $this->fields->visibilityOptions(),
        ];
    }

    /** @return array<string, string> request parameter names, so the script and PHP share one contract */
    public function params(): array
    {
        return [
            'selector' => SelectorFields::REQUEST_PARAM,
            'search' => SelectorFields::SEARCH_PARAM,
            'type' => SelectorFields::TYPE_PARAM,
            'status' => SelectorFields::STATUS_PARAM,
            'skus' => SelectorFields::SKUS_PARAM,
        ];
    }
}
