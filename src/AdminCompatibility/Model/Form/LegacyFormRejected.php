<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * Why the discovered legacy form translator keeps a Magento PHP form on the original page.
 *
 * The code is a `form.legacy.*` fallback reason; the context names the block, element, button or rule that stopped it.
 */
class LegacyFormRejected extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $context = [])
    {
        parent::__construct($reason);
    }
}
