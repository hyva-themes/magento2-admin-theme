<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Staging\ScheduledChanges;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Template;

/**
 * Shows Adobe Commerce's "Scheduled Changes" on native editors.
 *
 * Magento's Upcoming block (Magento\Staging\Block\Adminhtml\Update\Upcoming and the virtual types of each staged
 * entity) decides whether the panel applies, through its entity id and ACL checks, and then renders its children: a
 * Knockout toolbar and upcoming form. On a native page this plugin renders those children's content instead: the
 * entity's upcoming updates and links that open them in Magento's original editor, where the staging editor runs.
 */
class RenderScheduledChanges
{
    public const TEMPLATE = 'Hyva_AdminCompatibility::staging/scheduled-changes.phtml';

    public function __construct(
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly ScheduledChanges $scheduledChanges,
        private readonly OriginalPage $originalPage
    ) {
    }

    public function aroundGetChildHtml(AbstractBlock $subject, callable $proceed, ...$arguments): string
    {
        if (($arguments[0] ?? '') !== '' || !$this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)) {
            return (string) $proceed(...$arguments);
        }
        $layout = $subject->getLayout();
        /** @var Template $panel */
        $panel = $layout->createBlock(Template::class, '', ['data' => [
            'template' => self::TEMPLATE,
            'scheduled_changes' => $this->scheduledChanges->prepare($subject),
            'original_url' => $this->originalPage->getCompatibilityUrl(),
        ]]);

        return $panel->toHtml();
    }
}
