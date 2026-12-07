<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\UserSettings\Sanitiser;

use Hyva\AdminShell\Api\UserSettingSanitiserInterface;
use Hyva\AdminShell\Model\Shortcuts\Grammar;
use Magento\Framework\Exception\LocalizedException;

/**
 * The `shortcuts` document: only the admin's changes to the defaults, `{ "<shortcut id>": "<combination>" }`, with
 * null for a shortcut the admin turned off, plus `"@singleKeys": false` while single-key shortcuts are off.
 * Ids of shortcuts this page doesn't declare (a module that is off for now) are kept as they are.
 */
class Shortcuts implements UserSettingSanitiserInterface
{
    public const SINGLE_KEYS = '@singleKeys';
    public const MAX_ENTRIES = 200;

    public function sanitise(array $value, int $userId): array
    {
        if ($value !== [] && array_is_list($value)) {
            throw new LocalizedException(__('Keyboard shortcuts must be an object.'));
        }
        if (count($value) > self::MAX_ENTRIES) {
            throw new LocalizedException(__('There are too many keyboard shortcuts.'));
        }
        foreach ($value as $id => $combo) {
            $id = (string) $id;
            if ($id === self::SINGLE_KEYS) {
                if (!is_bool($combo)) {
                    throw new LocalizedException(__('The single-key shortcuts setting must be true or false.'));
                }
                continue;
            }
            if (!Grammar::isId($id)) {
                throw new LocalizedException(__('"%1" isn’t a valid keyboard shortcut.', $id));
            }
            if ($combo !== null && (!is_string($combo) || !Grammar::isCombo($combo))) {
                throw new LocalizedException(__('The keys for "%1" aren’t a valid combination.', $id));
            }
        }

        return $value;
    }
}
