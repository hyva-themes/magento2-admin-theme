<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\View;

use Psr\Log\LoggerInterface;

/**
 * Pre-made grid views, declared per listing namespace in di.xml:
 *
 * <type name="Hyva\AdminCompatibility\Model\Grid\View\ViewPool">
 *     <arguments>
 *         <argument name="listings" xsi:type="array">
 *             <item name="sales_order_grid" xsi:type="array">
 *                 <item name="to_ship" xsi:type="array">
 *                     <item name="label" xsi:type="string" translate="true">To ship</item>
 *                     <item name="sortOrder" xsi:type="number">10</item>
 *                     <item name="snapshot" xsi:type="array">
 *                         <item name="filters" xsi:type="array">
 *                             <item name="status" xsi:type="string">processing</item>
 *                         </item>
 *                     </item>
 *                     <item name="countProvider" xsi:type="object">Vendor\Module\Model\ViewCounts</item>
 *                 </item>
 *             </item>
 *         </argument>
 *     </arguments>
 * </type>
 *
 * Declarations from several modules merge by listing and code; a later module can change one part of a view or
 * remove it with <item name="disabled" xsi:type="boolean">true</item>. The code "all" only takes a countProvider for
 * the All view. A snapshot holds filters, search, sorting {field, direction}, pageSize and columns (a list).
 */
class ViewPool
{
    public const ALL = 'all';
    private const CODE = '/\A[a-z0-9_]{1,64}\z/';

    private array $prepared = [];

    public function __construct(
        private readonly Snapshot $snapshots,
        private readonly LoggerInterface $logger,
        private readonly array $listings = []
    ) {
    }

    /**
     * The listing's pre-made views by code, in their sort order.
     *
     * @return array<string, array{code: string, label: string, sortOrder: int, snapshot: array,
     *                             countProvider: ?ViewCountProviderInterface}>
     */
    public function get(string $namespace): array
    {
        if (isset($this->prepared[$namespace])) {
            return $this->prepared[$namespace];
        }
        $views = [];
        foreach ((array) ($this->listings[$namespace] ?? []) as $code => $view) {
            if ($code === self::ALL || !is_array($view) || !empty($view['disabled'])) {
                continue;
            }
            $prepared = $this->prepare((string) $code, $view);
            if ($prepared === null) {
                $this->logger->debug('Ignoring the invalid pre-made grid view ' . $namespace . '/' . $code);
                continue;
            }
            $views[$prepared['code']] = $prepared;
        }
        uasort($views, static fn (array $a, array $b): int => [$a['sortOrder'], $a['code']] <=> [$b['sortOrder'], $b['code']]);

        return $this->prepared[$namespace] = $views;
    }

    public function has(string $namespace, string $code): bool
    {
        return isset($this->get($namespace)[$code]);
    }

    /** Counts for the listing's All view, when a module declares them. */
    public function allCounts(string $namespace): ?ViewCountProviderInterface
    {
        $provider = $this->listings[$namespace][self::ALL]['countProvider'] ?? null;

        return $provider instanceof ViewCountProviderInterface ? $provider : null;
    }

    private function prepare(string $code, array $view): ?array
    {
        $label = trim((string) ($view['label'] ?? ''));
        $raw = is_array($view['snapshot'] ?? null) ? $view['snapshot'] : [];
        // di.xml numbers arrive as strings and its arrays are keyed by item name.
        if (isset($raw['pageSize']) && is_numeric($raw['pageSize'])) {
            $raw['pageSize'] = (int) $raw['pageSize'];
        }
        if (isset($raw['columns']) && is_array($raw['columns'])) {
            $raw['columns'] = array_values($raw['columns']);
        }
        if (isset($raw['sorting']) && is_array($raw['sorting'])) {
            $raw['sorting'] = ['field' => $raw['sorting']['field'] ?? null, 'direction' => $raw['sorting']['direction'] ?? null];
        }
        $snapshot = $this->snapshots->normalise($raw);
        $provider = $view['countProvider'] ?? null;
        if (!preg_match(self::CODE, $code) || $label === '' || $snapshot === null
            || ($provider !== null && !$provider instanceof ViewCountProviderInterface)
        ) {
            return null;
        }

        return [
            'code' => $code,
            'label' => $label,
            'sortOrder' => (int) ($view['sortOrder'] ?? 0),
            'snapshot' => $snapshot,
            'countProvider' => $provider,
        ];
    }
}
