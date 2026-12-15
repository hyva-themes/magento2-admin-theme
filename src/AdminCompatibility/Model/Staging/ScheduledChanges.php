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
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Ui\Component\Wrapper\UiComponent;
use Magento\Ui\Config\DataFactory;
use Psr\Log\LoggerInterface;

/**
 * Reads the "Scheduled Changes" of an Adobe Commerce staged entity.
 *
 * That is a product, category, CMS page and block, or price rule. Every staged editor declares the same layout: an
 * Upcoming block holding a toolbar with the entity's request field and a `<prefix>_upcoming_form` UI component whose
 * insert listing names the upcoming updates grid. The rows come from that grid's own data provider and column
 * preparation, so Magento's ACL, entity filter, labels and preview links apply.
 */
class ScheduledChanges
{
    private const INSERT_LISTING = 'Magento_Ui/js/form/components/insert-listing';

    /**
     * Takes the UI component factory and config reader, the admin timezone and the logger.
     *
     * @param UiComponentFactory $components
     * @param DataFactory $uiConfig
     * @param TimezoneInterface $timezone
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly UiComponentFactory $components,
        private readonly DataFactory $uiConfig,
        private readonly TimezoneInterface $timezone,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Returns the prepared updates of the block's entity, or null when the block does not have the stock structure.
     *
     * @param AbstractBlock $upcoming The Upcoming block of the staged editor.
     * @return array{listing: string, updates: list<array<string, string>>}|null
     */
    public function prepare(AbstractBlock $upcoming): ?array
    {
        $layout = $upcoming->getLayout();
        $form = $layout ? $this->upcomingForm($layout, (string) $upcoming->getNameInLayout()) : null;
        $listing = $form === null ? null : $this->listingName($form);
        if ($listing === null) {
            return null;
        }
        try {
            $component = $this->components->create($listing);
            $this->prepareComponent($component);
            $sources = $component->getContext()->getDataSourceData($component);
        } catch (\Throwable $error) {
            $this->logger->warning('Hyvä Admin could not read the scheduled changes.', ['exception' => $error]);
            return null;
        }
        $source = reset($sources);
        $items = is_array($source) ? ($source['config']['data']['items'] ?? null) : null;
        if (!is_array($items)) {
            return null;
        }
        $updates = [];
        foreach ($items as $item) {
            $update = is_array($item) ? $this->update($item) : null;
            if ($update === null) {
                return null;
            }
            $updates[] = $update;
        }

        return ['listing' => $listing, 'updates' => $updates];
    }

    /**
     * One upcoming update row with its formatted start and end, or null when the row lacks a field it needs.
     *
     * @param array $item
     * @return array<string,string>|null
     */
    private function update(array $item): ?array
    {
        foreach (['id', 'name', 'start_time'] as $key) {
            if (!is_scalar($item[$key] ?? null) || (string) $item[$key] === '') {
                return null;
            }
        }
        foreach (['description', 'end_time'] as $key) {
            if (isset($item[$key]) && !is_scalar($item[$key])) {
                return null;
            }
        }
        $preview = $item['actions']['preview']['href'] ?? null;
        $end = (string) ($item['end_time'] ?? '');

        return [
            'id' => (string) $item['id'],
            'name' => (string) $item['name'],
            'description' => (string) ($item['description'] ?? ''),
            'start' => $this->label((string) $item['start_time']),
            'startTime' => (string) $item['start_time'],
            'endTime' => $end,
            'end' => $end === '' ? '' : $this->label($end),
            'preview' => is_string($preview) && preg_match('~\Ahttps?://~', $preview) ? $preview : '',
            'campaign' => !empty($item['is_campaign']) ? '1' : '',
        ];
    }

    /**
     * The update time formatted for display, or the raw time when it cannot be formatted.
     *
     * The grid's date columns already converted the stored time to the admin timezone.
     *
     * @param string $time
     * @return string
     */
    private function label(string $time): string
    {
        try {
            return $this->timezone->formatDateTime(
                $time,
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::SHORT,
                null,
                'UTC'
            );
        } catch (\Throwable) {
            return $time;
        }
    }

    /**
     * The name of the single UI component under the block, or null when there is none or more than one.
     *
     * @param LayoutInterface $layout
     * @param string $parent
     * @return string|null
     */
    private function upcomingForm(LayoutInterface $layout, string $parent): ?string
    {
        $found = null;
        foreach ($layout->getChildNames($parent) as $child) {
            $block = $layout->getBlock($child);
            $name = $block instanceof UiComponent ? (string) $child : $this->upcomingForm($layout, (string) $child);
            if ($name !== null && $name !== '') {
                if ($found !== null) {
                    return null;
                }
                $found = $name;
            }
        }

        return $found;
    }

    /**
     * The upcoming updates grid the form's single insert listing names, or null for another structure.
     *
     * @param string $form
     * @return string|null
     */
    private function listingName(string $form): ?string
    {
        if (!str_ends_with($form, '_upcoming_form')) {
            return null;
        }
        $declaration = $this->uiConfig->create(['componentName' => $form])->get($form);
        $listings = [];
        foreach ((array) ($declaration['children'] ?? []) as $child) {
            $config = $child['arguments']['data']['config'] ?? [];
            if (($config['component'] ?? '') === self::INSERT_LISTING && is_string($config['ns'] ?? null)) {
                $listings[] = $config['ns'];
            }
        }

        return count($listings) === 1 && str_ends_with($listings[0], '_upcoming_grid') ? $listings[0] : null;
    }

    /**
     * Prepares the component after its children, as Magento does before reading its data source.
     *
     * @param \Magento\Framework\View\Element\UiComponentInterface $component
     * @return void
     */
    private function prepareComponent($component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }
}
