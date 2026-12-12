<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Staging;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;

/**
 * Adobe Commerce's "Scheduled Changes" of the record a native editor shows, for its header status line and its
 * Schedule section (product and category designs), instead of the panel above the header.
 *
 * Magento's Upcoming block stays the source: its entity id and ACL checks decide whether the record has a schedule,
 * and RenderScheduledChanges hands over the prepared updates when it renders on a page with a host editor. The class
 * is matched by name, so nothing here loads a Commerce class; without Magento_Staging no block matches.
 */
class RecordSchedule implements ArgumentInterface
{
    public const UPCOMING = 'Magento\Staging\Block\Adminhtml\Update\Upcoming';

    /** @var array<string, array{updates: list<array<string, string>>|null, original: string}|null> */
    private array $schedules = [];

    /**
     * @param string[] $hosts layout names of the native editors that show the schedule themselves
     */
    public function __construct(
        private readonly TimezoneInterface $timezone,
        private readonly array $hosts = []
    ) {
    }

    /**
     * An update's days for a status line: "11 Jan – 21 Jan", "From 11 Jan"; the year shows when it is not this year.
     *
     * @param array<string, string> $update an entry of `updates`
     */
    public function shortDates(array $update): string
    {
        $start = $this->shortDate((string) ($update['startTime'] ?? ''));
        $end = $this->shortDate((string) ($update['endTime'] ?? ''));
        if ($start === '') {
            return (string) ($update['start'] ?? '');
        }

        return $end === '' ? (string) __('From %1', $start) : (string) __('%1 – %2', $start, $end);
    }

    /**
     * Whether a native editor on the block's page shows its schedule, so the block prints nothing in its own place.
     */
    public function isHosted(AbstractBlock $upcoming): bool
    {
        $layout = $upcoming->getLayout();
        if (!$layout) {
            return false;
        }
        foreach ($this->hosts as $host) {
            if (is_string($host) && $host !== '' && $layout->getBlock($host)) {
                return true;
            }
        }

        return false;
    }

    public function isKnown(AbstractBlock $upcoming): bool
    {
        return array_key_exists($this->key($upcoming), $this->schedules);
    }

    /**
     * @param array{listing: string, updates: list<array<string, string>>}|null $prepared ScheduledChanges::prepare()
     */
    public function remember(AbstractBlock $upcoming, ?array $prepared, string $original): void
    {
        $this->schedules[$this->key($upcoming)] = ['updates' => $prepared['updates'] ?? null, 'original' => $original];
    }

    /**
     * The schedule of the page's staged record, or null when the page has none (Open Source, a new record, no access).
     * `updates` is null when the updates could not be read: the section then points at the original page.
     *
     * @return array{updates: list<array<string, string>>|null, original: string}|null
     */
    public function forLayout(LayoutInterface $layout): ?array
    {
        foreach ($layout->getAllBlocks() as $block) {
            if (!is_a($block, self::UPCOMING) || !$block instanceof AbstractBlock || !$this->isHosted($block)) {
                continue;
            }
            $key = $this->key($block);
            if (!array_key_exists($key, $this->schedules)) {
                // Magento's own checks run here; when they pass, the plugin hands over the updates through remember().
                $block->toHtml();
                $this->schedules[$key] ??= null;
            }
            if ($this->schedules[$key] !== null) {
                return $this->schedules[$key];
            }
        }

        return null;
    }

    /**
     * The grid already converted the stored times to the admin timezone, so only the day is read here.
     */
    private function shortDate(string $time): string
    {
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}/', $time)) {
            return '';
        }
        try {
            $day = new \DateTimeImmutable(substr($time, 0, 10));
            $pattern = $day->format('Y') === $this->timezone->date()->format('Y') ? 'd MMM' : 'd MMM y';

            return (string) $this->timezone->formatDateTime(
                $day,
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::NONE,
                null,
                'UTC',
                $pattern
            );
        } catch (\Throwable) {
            return substr($time, 0, 10);
        }
    }

    private function key(AbstractBlock $block): string
    {
        return (string) $block->getNameInLayout() ?: spl_object_hash($block);
    }
}
