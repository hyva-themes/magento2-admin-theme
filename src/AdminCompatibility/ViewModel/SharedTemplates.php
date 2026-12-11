<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Lets several renders of one template print identical markup once per response, the others pointing to it.
 */
class SharedTemplates implements ArgumentInterface, ResetAfterRequestInterface
{
    /** Stands for the IDs of the render that uses a shared copy; its script puts them back into each clone. */
    public const ID = 'hyva-shared-template-id';

    /** @var true[] */
    private array $claimed = [];

    /**
     * True the first time a key is claimed in this request: that render prints the markup.
     */
    public function claim(string $key): bool
    {
        if (isset($this->claimed[$key])) {
            return false;
        }
        $this->claimed[$key] = true;

        return true;
    }

    public function _resetState(): void
    {
        $this->claimed = [];
    }
}
