<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch;

use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Magento\Store\Api\Data\StoreInterface;
use Psr\Log\LoggerInterface;

class Search
{
    public const PIN_LIMIT = 12;
    /** Version of the JSON returned by the Quick Search endpoints. Keys are only ever added within a version. */
    public const RESPONSE_VERSION = 1;
    /** A category ID the search endpoint accepts; a provider with any other category gets no tab. */
    public const CATEGORY_PATTERN = '/\A[a-z][a-z0-9_-]{0,63}\z/';
    private const ALL = 'all';
    private const PIN_REFERENCE = '~\A([a-zA-Z0-9_-]{1,64})\|([a-zA-Z0-9_/.:+-]{1,192})\z~';

    /** @var array<string, SearchProviderInterface> Providers in sort order. */
    private readonly array $ordered;

    /**
     * @param array<string, SearchProviderInterface> $providers
     * @param list<string> $hiddenCategories
     * @param array<string, int|string> $sortOrders Provider code => sort order. A provider without one sorts at
     *     ten times its position in $providers (10, 20, 30…), so the declared order holds by default.
     * @param int $timeBudgetMs Once a search has taken this long, the providers not yet run are skipped and the
     *     response is marked partial. 0 or less runs every provider. Favourites are always resolved in full.
     */
    public function __construct(
        private readonly Actions $actions,
        private readonly LoggerInterface $logger,
        private readonly StoreScope $scope,
        private readonly array $providers = [],
        private readonly array $hiddenCategories = [],
        array $sortOrders = [],
        private readonly int $timeBudgetMs = 800
    ) {
        $this->ordered = $this->sort($providers, $sortOrders);
    }

    /**
     * @param array<string, SearchProviderInterface> $providers
     * @param array<string, int|string> $sortOrders
     * @return array<string, SearchProviderInterface>
     */
    private function sort(array $providers, array $sortOrders): array
    {
        $keys = [];
        $position = 0;
        foreach (array_keys($providers) as $code) {
            $position += 10;
            $order = $sortOrders[$code] ?? null;
            $keys[$code] = [is_numeric($order) ? (float) $order : (float) $position, $position];
        }
        // Equal sort orders keep their declared order.
        uksort($keys, static fn ($first, $second): int => $keys[$first] <=> $keys[$second]);
        $sorted = [];
        foreach (array_keys($keys) as $code) {
            $sorted[$code] = $providers[$code];
        }

        return $sorted;
    }

    /** @return list<array{id: string, label: string}> */
    public function getCategories(): array
    {
        $categories = [];
        foreach ($this->ordered as $code => $provider) {
            try {
                $category = $provider->getCategory();
                if (!preg_match(self::CATEGORY_PATTERN, $category)) {
                    $this->logger->warning(
                        'Quick Search provider category is invalid; its tab is skipped.',
                        ['provider' => (string) $code, 'category' => $category]
                    );
                    continue;
                }
                if ($category !== self::ALL && !in_array($category, $this->hiddenCategories, true)
                    && !isset($categories[$category]) && $provider->isAllowed()
                ) {
                    $categories[$category] = ['id' => $category, 'label' => $provider->getLabel()];
                }
            } catch (\Throwable $error) {
                $this->logError((string) $code, $error);
            }
        }

        return array_values($categories);
    }

    public function find(string $query, string $category, ?StoreInterface $store): array
    {
        $deep = $category !== self::ALL;
        [$storeIds, $websiteIds] = $this->scope->allowedIds($store);
        $context = new SearchContext(
            $query,
            $store ? (int) $store->getId() : null,
            $store ? (int) $store->getWebsiteId() : null,
            $deep,
            $deep ? 20 : 4,
            allowedStoreIds: $storeIds,
            allowedWebsiteIds: $websiteIds
        );
        $results = [];
        $partial = false;
        $deadline = $this->timeBudgetMs > 0 ? hrtime(true) + $this->timeBudgetMs * 1000000 : null;

        foreach ($this->ordered as $code => $provider) {
            try {
                $providerCategory = $provider->getCategory();
                if (($deep && $providerCategory !== $category) || !$provider->isAllowed()) {
                    continue;
                }
                // Slow providers must not hold up the rest: what has been found so far is returned as partial.
                if ($deadline !== null && hrtime(true) >= $deadline) {
                    $partial = true;
                    break;
                }

                foreach (array_slice($provider->search($context), 0, $context->limit) as $match) {
                    $result = $this->formatResult($match, $providerCategory, $provider, (string) $code);
                    if ($result !== null) {
                        $key = $match->url ?? 'action:' . $match->action;
                        $results[$key] ??= $result;
                    }
                }
            } catch (\Throwable $error) {
                $partial = true;
                $this->logError((string) $code, $error);
            }
        }

        return ['version' => self::RESPONSE_VERSION, 'results' => array_values($results), 'partial' => $partial];
    }

    public function resolvePins(array $references, ?StoreInterface $store): array
    {
        $groups = [];
        foreach ($references as $reference) {
            if (!is_string($reference) || !preg_match(self::PIN_REFERENCE, $reference, $parts)) {
                throw new \InvalidArgumentException('Invalid Quick Search pin.');
            }
            $groups[$parts[1]][] = $parts[2];
        }

        $results = [];
        [$storeIds, $websiteIds] = $this->scope->allowedIds($store);
        foreach ($groups as $code => $ids) {
            $provider = $this->providers[$code] ?? null;
            try {
                if (!$provider || !$provider->isAllowed()) {
                    continue;
                }
                $context = new SearchContext(
                    '',
                    $store ? (int) $store->getId() : null,
                    $store ? (int) $store->getWebsiteId() : null,
                    true,
                    count($ids),
                    $ids,
                    $storeIds,
                    $websiteIds
                );
                foreach ($provider->search($context) as $match) {
                    if (in_array($match->pinId, $ids, true)) {
                        $record = $this->formatResult($match, $provider->getCategory(), $provider, (string) $code);
                        if ($record !== null) {
                            $results[] = $record;
                        }
                    }
                }
            } catch (\Throwable $error) {
                $this->logError((string) $code, $error);
            }
        }
        return $results;
    }

    private function formatResult(
        SearchResult $result,
        string $category,
        SearchProviderInterface $provider,
        string $code
    ): ?array {
        $data = [
            'title' => $result->title,
            'context' => $result->context,
            'category' => $category,
            'type' => $result->type ?? $provider->getLabel(),
            'provider' => $code,
        ];
        $reference = $code . '|' . $result->pinId;
        if ($result->pinId !== null && preg_match(self::PIN_REFERENCE, $reference)) {
            $data['pin'] = $reference;
        }
        if ($result->icon !== null && preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $result->icon)) {
            $data['icon'] = $result->icon;
        }
        if ($result->url !== null) {
            return $data + ['url' => $result->url];
        }

        $action = $this->actions->getAllowed($result->action ?? '');

        return $action ? $data + [
            'action' => $result->action,
            'confirmation' => $action->getConfirmation(),
            'global' => $result->global,
        ] : null;
    }

    private function logError(string $provider, \Throwable $error): void
    {
        $this->logger->error('Quick Search provider failed.', ['provider' => $provider, 'exception' => $error]);
    }
}
