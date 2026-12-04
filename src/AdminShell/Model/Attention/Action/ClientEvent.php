<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention\Action;

use InvalidArgumentException;

/**
 * Dispatches a bubbling CustomEvent from the button, for modules that open their own dialog or run their own script.
 *
 * `event.detail` holds `item`, `action`, `payload`, `button`, and `resolve()` to take the item out of the panel.
 */
final class ClientEvent implements TargetInterface
{
    private const NAME = '/^[a-z][a-z0-9]*(?:[-:.][a-z0-9]+)+$/';

    /**
     * @param string $name A namespaced event name, such as `acme-payments:renew-key`.
     * @param array<string, mixed> $payload JSON-serialisable data passed as `event.detail.payload`.
     */
    public function __construct(
        public readonly string $name,
        public readonly array $payload = []
    ) {
        if (!preg_match(self::NAME, $name)) {
            throw new InvalidArgumentException(sprintf(
                'Needs attention event names need a vendor prefix, such as "acme-payments:renew-key"; got "%s".',
                $name
            ));
        }
    }
}
