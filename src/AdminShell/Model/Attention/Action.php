<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention;

use Hyva\AdminShell\Model\Attention\Action\Post;
use Hyva\AdminShell\Model\Attention\Action\TargetInterface;
use InvalidArgumentException;
use Magento\Framework\Phrase;

/**
 * A button on a Needs attention item.
 */
final class Action
{
    public const STYLE_SECONDARY = 'secondary';
    public const STYLE_PRIMARY = 'primary';
    public const STYLE_QUIET = 'quiet';
    public const STYLE_DESTRUCTIVE = 'destructive';

    private const STYLES = [self::STYLE_SECONDARY, self::STYLE_PRIMARY, self::STYLE_QUIET, self::STYLE_DESTRUCTIVE];

    /**
     * @param string $id Unique within its item; letters, digits, `_`, `-` and `.`.
     * @param string|Phrase $label Visible button text.
     * @param TargetInterface $target Link, Post or ClientEvent.
     * @param string $style One of the STYLE_* constants; the design uses secondary for most fixes.
     * @param string|null $aclResource The button only renders, and a Post only runs, when the admin has it.
     *                                 Required for Post actions.
     */
    public function __construct(
        public readonly string $id,
        public readonly string|Phrase $label,
        public readonly TargetInterface $target,
        public readonly string $style = self::STYLE_SECONDARY,
        public readonly ?string $aclResource = null
    ) {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/', $id)) {
            throw new InvalidArgumentException(sprintf('Invalid Needs attention action id "%s".', $id));
        }
        if (trim((string) $label) === '') {
            throw new InvalidArgumentException(sprintf('Needs attention action "%s" needs a label.', $id));
        }
        if (!in_array($style, self::STYLES, true)) {
            throw new InvalidArgumentException(sprintf('Unknown Needs attention action style "%s".', $style));
        }
        if ($target instanceof Post && ($aclResource === null || $aclResource === '')) {
            throw new InvalidArgumentException(sprintf('Needs attention POST action "%s" needs an ACL resource.', $id));
        }
    }
}
