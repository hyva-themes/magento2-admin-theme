<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Quote\Model\Quote;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;

class OrderCustomerActivityReturnJournal
{
    private const TABLE = 'hyva_admin_order_activity_return';
    private const GROUPS = ['cart' => 1, 'wishlist' => 2];
    private const INVALIDATED = 0;
    private const BINDING_METADATA = ['group' => true, 'sourceId' => true, 'source' => true, 'ambiguous' => true];

    public function __construct(private readonly QuoteResource $quotes)
    {
    }

    public function newGeneration(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function record(
        Quote $quote,
        string $group,
        int $sourceId,
        int $draftItemId,
        ?string $generation = null,
        ?string $origin = null
    ): void {
        $origin ??= $generation ?? '';
        if (($generation !== null && !$this->validGeneration($generation))
            || ($origin !== '' && ($generation === null || !$this->validOrigin($origin)))
        ) {
            throw new \LogicException('The activity return generation is invalid.');
        }
        $this->write($quote, $group, $sourceId, $draftItemId, ['generation' => $generation, 'origin_generation' => $origin]);
    }

    public function advance(Quote $quote, array $prior, array $next): void
    {
        $previous = $prior['generation'] ?? null;
        $generation = $next['generation'] ?? null;
        $origin = $prior['originGeneration'] ?? $previous ?? '';
        if (($previous !== null && !$this->validGeneration($previous))
            || !$this->validGeneration($generation) || $generation === $previous
            || ($origin !== '' && ($previous === null || !$this->validOrigin($origin)))
            || ($next['originGeneration'] ?? null) !== $origin
            || ($prior['group'] ?? null) !== ($next['group'] ?? null)
            || ($prior['sourceId'] ?? null) !== ($next['sourceId'] ?? null)
            || ($prior['draftId'] ?? null) !== ($next['draftId'] ?? null)
        ) {
            throw new \LogicException('The advanced activity transfer is invalid.');
        }

        $this->writeActive($quote, $next);
    }

    public function relocate(Quote $quote, array $prior, int $draftId, string $configuration): array
    {
        $next = $this->successor(
            $prior,
            $draftId,
            $this->newGeneration(),
            $this->relocationOrigin($prior),
            $prior['units'] ?? null,
            $configuration
        );
        $this->writeActive($quote, $next);
        return $next;
    }

    public function invalidate(Quote $quote, array $prior): void
    {
        $origin = $this->relocationOrigin($prior);
        $this->write($quote, $prior['group'], $prior['sourceId'], $prior['draftId'], [
            'generation' => $this->newGeneration(), 'origin_generation' => $origin, 'units' => self::INVALIDATED,
        ]);
    }

    public function completed(Quote $quote, array $bindings): array
    {
        return $this->reconcile($quote, $bindings)['completed'];
    }

    public function reconcile(Quote $quote, array $bindings): array
    {
        $result = ['completed' => [], 'advanced' => [], 'invalidated' => []];
        $scope = $this->scope($quote);
        if (!$scope || !$bindings) {
            return $result;
        }

        $bySource = [];
        $sourceIds = [];
        foreach ($bindings as $key => $binding) {
            $draftId = $binding['draftId'] ?? $key;
            $group = $binding['group'] ?? null;
            $sourceId = $binding['sourceId'] ?? null;
            $generation = $binding['generation'] ?? null;
            $origin = $binding['originGeneration'] ?? $generation ?? '';
            $legacy = $key === $draftId && $generation === null;
            if (is_int($draftId) && $draftId > 0 && is_string($group) && isset(self::GROUPS[$group])
                && is_int($sourceId) && $sourceId > 0 && ($legacy || $this->validGeneration($generation))
                && ($origin === '' || (!$legacy && $this->validOrigin($origin)))
            ) {
                $bySource[self::GROUPS[$group]][$sourceId][$key] = [$draftId, $generation, $origin];
                $sourceIds[$sourceId] = $sourceId;
            }
        }
        if (!$sourceIds) {
            return $result;
        }

        $db = $this->quotes->getConnection();
        $select = $db->select()->from($this->quotes->getTable(self::TABLE), [
            'draft_item_id', 'source_group', 'source_item_id', 'generation', 'origin_generation', 'units', 'configuration',
        ])->where('source_item_id IN (?)', array_values($sourceIds));
        foreach ($scope as $field => $id) {
            $select->where($field . ' = ?', $id);
        }

        foreach ($db->fetchAll($select) as $row) {
            $draftId = (int) $row['draft_item_id'];
            $units = $row['units'] === null ? null : (int) $row['units'];
            $generation = $row['generation'];
            $origin = $row['origin_generation'];
            $candidates = $bySource[(int) $row['source_group']][(int) $row['source_item_id']] ?? [];
            foreach ($candidates as $key => [$boundDraftId, $boundGeneration, $boundOrigin]) {
                if (!$this->matches($draftId, $generation, $origin, $boundDraftId, $boundGeneration, $boundOrigin)) {
                    continue;
                }
                if ($units === null) {
                    $result['completed'][$key] = true;
                } elseif ($units === self::INVALIDATED) {
                    $result['invalidated'][$key] = true;
                } elseif ($boundGeneration !== $generation) {
                    $result['advanced'][$key] = $this->successor(
                        $bindings[$key],
                        $draftId,
                        $generation,
                        $origin,
                        $units,
                        $row['configuration']
                    );
                }
            }
        }
        return $result;
    }

    private function matches(
        int $draftId,
        ?string $generation,
        ?string $origin,
        int $boundDraftId,
        ?string $boundGeneration,
        string $boundOrigin
    ): bool {
        return match ($origin) {
            null => $boundDraftId === $draftId && $boundGeneration === $generation,
            '' => $boundDraftId === $draftId && $boundOrigin === '',
            default => $origin === ($boundOrigin === '' ? $this->legacyOrigin($boundDraftId) : $boundOrigin),
        };
    }

    private function relocationOrigin(array $prior): string
    {
        $draftId = $prior['draftId'] ?? null;
        $previous = $prior['generation'] ?? null;
        $origin = $prior['originGeneration'] ?? $previous ?? '';
        if (!is_int($draftId) || $draftId < 1
            || ($previous !== null && !$this->validGeneration($previous))
            || ($origin !== '' && ($previous === null || !$this->validOrigin($origin)))
        ) {
            throw new \LogicException('The activity transfer origin is invalid.');
        }

        return $origin === '' ? $this->legacyOrigin($draftId) : $origin;
    }

    private function successor(
        array $binding,
        int $draftId,
        string $generation,
        string $origin,
        ?int $units,
        string $configuration
    ): array {
        return array_intersect_key($binding, self::BINDING_METADATA) + [
            'draftId' => $draftId, 'generation' => $generation, 'originGeneration' => $origin,
            'units' => $units, 'configuration' => $configuration,
        ];
    }

    private function writeActive(Quote $quote, array $binding): void
    {
        $units = $binding['units'] ?? null;
        $configuration = $binding['configuration'] ?? null;
        if (!is_int($units) || $units <= 0 || !is_string($configuration) || !preg_match('/\A[0-9a-f]{64}\z/', $configuration)) {
            throw new \LogicException('The active activity transfer is invalid.');
        }

        $this->write($quote, $binding['group'], $binding['sourceId'], $binding['draftId'], [
            'generation' => $binding['generation'], 'origin_generation' => $binding['originGeneration'],
            'units' => $units, 'configuration' => $configuration,
        ]);
    }

    private function write(Quote $quote, string $group, int $sourceId, int $draftItemId, array $transfer): void
    {
        $scope = $this->scope($quote);
        $groupId = self::GROUPS[$group] ?? null;
        $db = $this->quotes->getConnection();
        if (!$scope || !$groupId || $sourceId < 1 || $draftItemId < 1 || !$db->getTransactionLevel()) {
            throw new \LogicException('An activity transfer must be journaled in its draft update transaction.');
        }

        $db->insertOnDuplicate($this->quotes->getTable(self::TABLE), $scope + [
            'source_group' => $groupId,
            'source_item_id' => $sourceId,
            'draft_item_id' => $draftItemId,
        ] + $transfer + ['units' => null, 'configuration' => null], [
            'customer_id', 'store_id', 'draft_item_id', 'generation', 'origin_generation', 'units', 'configuration',
        ]);
    }

    private function validGeneration(mixed $generation): bool
    {
        return is_string($generation) && (bool) preg_match('/\A[0-9a-f]{32}\z/', $generation);
    }

    private function validOrigin(mixed $origin): bool
    {
        return $this->validGeneration($origin)
            || (is_string($origin) && (bool) preg_match('/\Alegacy:[1-9][0-9]{0,9}\z/', $origin));
    }

    private function legacyOrigin(int $draftId): string
    {
        return 'legacy:' . $draftId;
    }

    private function scope(Quote $quote): array
    {
        $quoteId = (int) $quote->getId();
        $customer = (int) $quote->getCustomerId();
        $store = (int) $quote->getStoreId();
        return $quoteId && $customer && $store && !$quote->getIsActive()
            ? ['quote_id' => $quoteId, 'customer_id' => $customer, 'store_id' => $store]
            : [];
    }
}
