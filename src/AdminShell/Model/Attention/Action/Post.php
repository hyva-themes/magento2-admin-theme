<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention\Action;

use Magento\Framework\Phrase;

/**
 * Sends a POST with the form key and waits for a JSON {@see \Hyva\AdminShell\Model\Attention\ActionResult}.
 *
 * Without a route the panel posts to `hyva_admin_attention/action/run`, which finds the item again, checks the
 * action's ACL resource and the form key, and calls the provider's
 * {@see \Hyva\AdminShell\Model\Attention\ActionHandlerInterface::handle()}. With a route, your own controller
 * receives `form_key`, `item`, `action` and $params, and must answer with ActionResult::toArray() as JSON.
 */
final class Post implements TargetInterface
{
    /**
     * @param string|Phrase $confirm Question to confirm before sending; empty sends straight away.
     * @param string $route Your own admin route; empty uses the built-in dispatcher.
     * @param array<string, scalar> $params Extra POST fields.
     */
    public function __construct(
        public readonly string|Phrase $confirm = '',
        public readonly string $route = '',
        public readonly array $params = []
    ) {
    }
}
