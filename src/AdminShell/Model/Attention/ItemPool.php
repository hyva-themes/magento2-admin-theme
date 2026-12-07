<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention;

use Magento\Framework\AuthorizationInterface;
use Psr\Log\LoggerInterface;

/**
 * Collects Needs attention items from the providers registered in di.xml, for the current admin user.
 *
 * Items the admin may not see, actions they may not use and items they dismissed are left out, and so is an item
 * whose `supersededBy` item is shown. A provider that throws is logged and skipped so one broken module never takes
 * the panel down.
 */
class ItemPool
{
    public const DEFAULT_SORT_ORDER = 500;

    /** @var array<string, ProviderInterface> Providers in sort order. */
    private array $providers = [];

    /** @var array<string, array{provider: string, item: Item}>|null */
    private ?array $entries = null;

    /**
     * @param array<string, array{provider?: ProviderInterface|null, sortOrder?: int|string}|ProviderInterface|null> $providers
     *        Keyed by provider code. Each entry is `{provider, sortOrder}` (lower first; a bare object counts as
     *        DEFAULT_SORT_ORDER). Magento ignores di.xml's sortOrder attribute on array items, hence the explicit
     *        field. A null entry, or a null provider, removes a provider without a warning.
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Dismissals $dismissals,
        private readonly LoggerInterface $logger,
        array $providers = []
    ) {
        $sorted = [];
        $index = 0;
        foreach ($providers as $code => $entry) {
            $provider = is_array($entry) ? ($entry['provider'] ?? null) : $entry;
            if ($provider === null) {
                continue;
            }
            if (!$provider instanceof ProviderInterface) {
                $this->logger->warning(sprintf('Needs attention provider "%s" does not implement ProviderInterface.', $code));
                continue;
            }
            $order = is_array($entry) && is_numeric($entry['sortOrder'] ?? null)
                ? (int) $entry['sortOrder']
                : self::DEFAULT_SORT_ORDER;
            $sorted[(string) $code] = [$order, $index++, $provider];
        }
        uasort($sorted, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $this->providers = array_map(static fn (array $row): ProviderInterface => $row[2], $sorted);
    }

    /**
     * @return string[] Provider codes in the order they are asked.
     */
    public function getProviderCodes(): array
    {
        return array_keys($this->providers);
    }

    /**
     * @return Item[] Most severe first.
     */
    public function getItems(): array
    {
        return array_column($this->entries(), 'item');
    }

    public function getItem(string $id): ?Item
    {
        return $this->entries()[$id]['item'] ?? null;
    }

    public function getProvider(string $id): ?ProviderInterface
    {
        $code = $this->entries()[$id]['provider'] ?? null;
        return $code === null ? null : $this->providers[$code];
    }

    public function countUrgent(): int
    {
        return count(array_filter($this->getItems(), static fn (Item $item): bool => $item->isUrgent()));
    }

    /**
     * Forget the collected items, so the next call asks the providers again (after an action changed things).
     */
    public function reset(): void
    {
        $this->entries = null;
    }

    /**
     * @return array<string, array{provider: string, item: Item}>
     */
    private function entries(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }

        $entries = [];
        $order = 0;
        foreach ($this->providers as $code => $provider) {
            try {
                $items = $provider->getItems();
            } catch (\Throwable $exception) {
                $this->logger->warning(
                    sprintf('Needs attention provider "%s" failed.', $code),
                    ['exception' => $exception]
                );
                continue;
            }
            foreach ($items as $item) {
                if (!$item instanceof Item) {
                    continue;
                }
                if (isset($entries[$item->id])) {
                    $this->logger->warning(sprintf('Needs attention item "%s" from "%s" repeats an id.', $item->id, $code));
                    continue;
                }
                if (!$this->isAllowed($item->aclResource)
                    || ($item->dismissible && $this->dismissals->isDismissed($item->id))
                ) {
                    continue;
                }
                $actions = array_filter($item->actions, fn (Action $action): bool => $this->isAllowed($action->aclResource));
                $entries[$item->id] = [
                    'provider' => (string) $code,
                    'item' => count($actions) === count($item->actions) ? $item : $item->withActions($actions),
                    'order' => $order++,
                ];
            }
        }

        // A fallback (such as Magento's own message for something a provider covers) goes when its replacement shows.
        $entries = array_filter(
            $entries,
            static fn (array $entry): bool => $entry['item']->supersededBy === null
                || !isset($entries[$entry['item']->supersededBy])
        );

        uasort($entries, static fn (array $a, array $b): int => [$a['item']->severity, $a['order']]
            <=> [$b['item']->severity, $b['order']]);
        foreach ($entries as &$entry) {
            unset($entry['order']);
        }
        unset($entry);

        return $this->entries = $entries;
    }

    private function isAllowed(?string $resource): bool
    {
        return $resource === null || $resource === '' || $this->authorization->isAllowed($resource);
    }
}
