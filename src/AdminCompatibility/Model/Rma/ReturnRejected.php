<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Rma;

/**
 * Why a Returns page keeps the original Magento page.
 *
 * The code is an `rma.*` fallback reason; the context names the block, button, column or item that stopped it.
 */
class ReturnRejected extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $context = [])
    {
        parent::__construct($reason);
    }
}
