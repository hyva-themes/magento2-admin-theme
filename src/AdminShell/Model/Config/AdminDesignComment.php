<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Config;

use Magento\Config\Model\Config\CommentInterface;
use Magento\Framework\Module\Manager;

/**
 * Explains how Enable Hyvä Admin relates to Mage-OS's Admin Design theme. Magento Open Source and Adobe Commerce have
 * no Admin Design group, so there the field has no comment.
 */
class AdminDesignComment implements CommentInterface
{
    public const SWITCHER_MODULE = 'MageOS_ThemeAdminhtmlSwitcher';

    public function __construct(private readonly Manager $modules)
    {
    }

    public function getCommentText($elementValue): string
    {
        if (!$this->modules->isEnabled(self::SWITCHER_MODULE)) {
            return '';
        }

        return (string) __(
            'When enabled, Hyvä Admin replaces the theme chosen under Admin Design. Pages that open in the original admin still use that theme.'
        );
    }
}
