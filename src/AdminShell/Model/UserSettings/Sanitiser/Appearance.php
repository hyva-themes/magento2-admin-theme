<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\UserSettings\Sanitiser;

use Hyva\AdminShell\Api\UserSettingSanitiserInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * The Appearance document: an object of named settings (plus palette, stock and palettes:<workspace>).
 * appearance.js checks each value against its definition when it reads them, so names this module doesn't know
 * (another module's settings, perhaps disabled for now) are kept as they are.
 */
class Appearance implements UserSettingSanitiserInterface
{
    private const NAME_PATTERN = '/^[A-Za-z][A-Za-z0-9_.:\-]{0,99}$/';
    private const MAX_NAMES = 500;

    public function sanitise(array $value, int $userId): array
    {
        if ($value !== [] && array_is_list($value)) {
            throw new LocalizedException(__('Appearance settings must be an object.'));
        }
        if (count($value) > self::MAX_NAMES) {
            throw new LocalizedException(__('There are too many Appearance settings.'));
        }
        foreach (array_keys($value) as $name) {
            if (!preg_match(self::NAME_PATTERN, (string) $name)) {
                throw new LocalizedException(__('"%1" isn’t a valid Appearance setting name.', (string) $name));
            }
        }

        return $value;
    }
}
