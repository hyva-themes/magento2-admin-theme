<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\DeclarationCheck;
use Magento\Framework\App\ObjectManager;

/**
 * The icon beside a sales page action in its "⋯" menu, by the toolbar button's key (its id without "_button").
 * An action without one shows its label alone. An icon name that is not a path of lowercase words is reported
 * (DeclarationCheck: an error in developer mode) and the action shows its label alone.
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
     * Icons for order page actions, with module icons from di.xml.
     *
     * @param array<string,string> $icons Button key => icon name; added to and overriding the defaults.
     * @param DeclarationCheck|null $check
     */
    public function __construct(
        private readonly array $icons = [],
        private ?DeclarationCheck $check = null
    ) {
    }

    /**
     * The icon of the action with this key, or null for none.
     *
     * @param string $key
     * @return string|null
     */
    public function icon(string $key): ?string
    {
        $icon = $this->icons[$key] ?? self::DEFAULTS[$key] ?? '';
        if (is_string($icon) && preg_match('~\A[a-z0-9-]+(?:/[a-z0-9-]+)*\z~', $icon)) {
            return $icon;
        }
        if ($icon !== '') {
            $this->check ??= ObjectManager::getInstance()->get(DeclarationCheck::class);
            $this->check->report(sprintf(
                'The icon of the "%s" action in %s\'s icons must be an icon name such as menu/mail, or an empty string'
                . ' for none.',
                $key,
                self::class
            ));
        }

        return null;
    }

    /**
     * The actions, each with its icon.
     *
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
