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
    private const ALL = 'all';

    /**
     * @param array<string, SearchProviderInterface> $providers
     * @param list<string> $hiddenCategories
     */
    public function __construct(
        private readonly Actions $actions,
        private readonly LoggerInterface $logger,
        private readonly array $providers = [],
        private readonly array $hiddenCategories = []
    ) {
    }

    /** @return list<array{id: string, label: string}> */
    public function getCategories(): array
    {
        $categories = [];
        foreach ($this->providers as $code => $provider) {
            try {
                $category = $provider->getCategory();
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
        $context = new SearchContext(
            $query,
            $store ? (int) $store->getId() : null,
            $store ? (int) $store->getWebsiteId() : null,
            $deep,
            $deep ? 20 : 4
        );
        $results = [];
        $partial = false;

        foreach ($this->providers as $code => $provider) {
            try {
                $providerCategory = $provider->getCategory();
                if (($deep && $providerCategory !== $category) || !$provider->isAllowed()) {
                    continue;
                }

                foreach (array_slice($provider->search($context), 0, $context->limit) as $match) {
                    $result = $this->formatResult($match, $providerCategory, $provider);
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

        return ['results' => array_values($results), 'partial' => $partial];
    }

    private function formatResult(SearchResult $result, string $category, SearchProviderInterface $provider): ?array
    {
        $data = [
            'title' => $result->title,
            'context' => $result->context,
            'category' => $category,
            'type' => $result->type ?? $provider->getLabel(),
        ];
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
