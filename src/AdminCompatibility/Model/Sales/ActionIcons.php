<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

/**
 * The icon beside a sales page action in its "⋯" menu, by the toolbar button's key (its id without "_button").
 * An action without one shows its label alone.
 *
 * A module names the icon for its own button in di.xml (an icon name from the admin's svg folders, such as
 * menu/mail, or an empty string for none):
 *
 *     <type name="Hyva\AdminCompatibility\Model\Sales\ActionIcons">
 *         <arguments>
 *             <argument name="icons" xsi:type="array">
 *                 <item name="vendor_fraud_review" xsi:type="string">menu/eye</item>
 *             </argument>
 *         </arguments>
 *     </type>
 */
class ActionIcons
{
    private const DEFAULTS = [
        'order_edit' => 'compatibility/pencil',
        'send_notification' => 'menu/mail',
        'order-view-hold-button' => 'compatibility/pause',
        'order_hold' => 'compatibility/pause',
        'order-view-unhold-button' => 'compatibility/play',
        'order_unhold' => 'compatibility/play',
        'order_reorder' => 'scope/rotate-ccw',
        'order_invoice' => 'receipt',
        'order_ship' => 'records/truck',
        'order_creditmemo' => 'compatibility/undo',
        'order-view-cancel-button' => 'menu/ban',
        'order_cancel' => 'menu/ban',
        'void_payment' => 'menu/ban',
        'print' => 'menu/printer',
        'login_as_customer' => 'menu/log-in',
    ];

    /**
     * @param array<string, string> $icons Button key => icon name; added to and overriding the defaults.
     */
    public function __construct(
        private readonly array $icons = []
    ) {
    }

    public function icon(string $key): ?string
    {
        $icon = $this->icons[$key] ?? self::DEFAULTS[$key] ?? '';

        return is_string($icon) && preg_match('~\A[a-z0-9-]+(?:/[a-z0-9-]+)*\z~', $icon) ? $icon : null;
    }

    /**
     * @param list<array> $actions
     * @return list<array> The actions, each with an icon (or null).
     */
    public function apply(array $actions): array
    {
        return array_map(
            fn (array $action): array => $action + ['icon' => $this->icon((string) ($action['key'] ?? ''))],
            $actions
        );
    }
}
