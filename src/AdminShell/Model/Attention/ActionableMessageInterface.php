<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention;

use Magento\Framework\Notification\MessageInterface;

/**
 * Optional: a Magento system message that brings its own Needs attention buttons.
 *
 * Without it, the panel turns up to two of the message's links into buttons.
 */
interface ActionableMessageInterface extends MessageInterface
{
    /**
     * @return Action[]
     */
    public function getAttentionActions(): array;
}
