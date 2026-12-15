<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Staging\RecordSchedule;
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
 * The product and category editors show the updates themselves (header status line and Schedule section): there the
 * block hands them to RecordSchedule and prints nothing in its own place above the header.
 */
class RenderScheduledChanges
{
    public const TEMPLATE = 'Hyva_AdminCompatibility::staging/scheduled-changes.phtml';

    /**
     * Plugin that renders the scheduled changes block in the Hyvä Admin theme.
     *
     * @param DesignInterface $design
     * @param ResetTheme $resetTheme
     * @param ScheduledChanges $scheduledChanges
     * @param OriginalPage $originalPage
     * @param RecordSchedule $recordSchedule
     */
    public function __construct(
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly ScheduledChanges $scheduledChanges,
        private readonly OriginalPage $originalPage,
        private readonly RecordSchedule $recordSchedule
    ) {
    }

    /**
     * The block's upcoming updates in the admin theme's panel, or nothing where the record editor shows them itself.
     *
     * @param AbstractBlock $subject
     * @param callable $proceed
     * @param mixed $arguments
     * @return string
     */
    public function aroundGetChildHtml(AbstractBlock $subject, callable $proceed, ...$arguments): string
    {
        if (($arguments[0] ?? '') !== ''
            || !$this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)
        ) {
            return (string) $proceed(...$arguments);
        }
        if ($this->recordSchedule->isHosted($subject)) {
            if (!$this->recordSchedule->isKnown($subject)) {
                $this->recordSchedule->remember(
                    $subject,
                    $this->scheduledChanges->prepare($subject),
                    (string) $this->originalPage->getCompatibilityUrl()
                );
            }
            return '';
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
