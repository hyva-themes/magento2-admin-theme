<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block\Appearance;

use Hyva\AdminShell\Block\Appearance;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * Prints the settings declared in the Appearance dialog's layout as JSON in the head, before appearance.js runs,
 * so a module's own settings apply to <html> before the first paint just like the built-in ones.
 */
class Definitions extends AbstractBlock
{
    public const ELEMENT_ID = 'hyva-admin-appearance-settings';

    protected function _toHtml(): string
    {
        $dialog = $this->getLayout()->getBlock((string) ($this->getData('dialog') ?: 'hyva.admin.appearance'));
        $definitions = $dialog instanceof Appearance ? $dialog->getSettingDefinitions() : [];
        if (!$definitions) {
            return '';
        }

        return '<script type="application/json" id="' . self::ELEMENT_ID . '">'
            . json_encode($definitions, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)
            . '</script>';
    }
}
