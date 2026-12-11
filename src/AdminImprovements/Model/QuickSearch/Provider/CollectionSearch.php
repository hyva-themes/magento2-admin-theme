<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch\Provider;

use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DB\Helper;

/**
 * A record provider configured entirely in di.xml, through a virtual type, for one database collection.
 *
 * Fields are column identifiers on the collection's select, such as `main_table.title`. Everything matches
 * `$quickFields` from the start of the value; a category tab matches `$deepFields` anywhere in it. The role's store
 * restriction is applied through `$storeField` or, when that is not set, `$websiteField`; a restricted role gets no
 * results when neither is configured.
 *
 * @api
 */
class CollectionSearch implements SearchProviderInterface
{
    private const IDENTIFIER = '/\A[A-Za-z_][A-Za-z0-9_]{0,63}(?:\.[A-Za-z_][A-Za-z0-9_]{0,63})?\z/';

    /**
     * @param object $collectionFactory Any factory whose create() returns an AbstractDb collection.
     * @param string $label Untranslated category label; translated when shown.
     * @param string $resource ACL resource required to see the results.
     * @param string $typeLabel Untranslated label shown beside each result, such as "Return".
     * @param string $route Backend route of the edit page, such as `vendor_returns/returns/edit`.
     * @param ?string $idField Defaults to `main_table.` followed by the collection's ID field name.
     * @param list<string> $contextFields Shown under the title, joined with a dot.
     * @param list<string> $quickFields Prefix-matched in Everything. Defaults to the title field.
     * @param list<string> $deepFields Matched anywhere in the category tab. Defaults to the quick fields.
     * @param ?string $icon A palette icon name for each result; see SearchResult::link().
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Helper $dbHelper,
        private readonly UrlInterface $backendUrl,
        private readonly object $collectionFactory,
        private readonly string $category,
        private readonly string $label,
        private readonly string $resource,
        private readonly string $typeLabel,
        private readonly string $route,
        private readonly string $titleField,
        private readonly ?string $idField = null,
        private readonly string $routeIdParam = 'id',
        private readonly array $contextFields = [],
        private readonly array $quickFields = [],
        private readonly array $deepFields = [],
        private readonly ?string $storeField = null,
        private readonly ?string $websiteField = null,
        private readonly int $minQueryLength = 2,
        private readonly ?string $icon = null
    ) {
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getLabel(): string
    {
        // phpcs:ignore Magento2.Translation.ConstantUsage -- The label is configured in di.xml.
        return (string) __($this->label);
    }

    public function isAllowed(): bool
    {
        return $this->resource !== '' && $this->authorization->isAllowed($this->resource);
    }

    public function search(SearchContext $context): array
    {
        $query = trim($context->query);
        if (!$context->pinIds && mb_strlen($query) < $this->minQueryLength) {
            return [];
        }
        // Null means unrestricted. A restricted role is only ever served records the scope fields prove it may see.
        if ($context->allowedStoreIds === []
            || ($context->allowedStoreIds !== null && $this->storeField === null && $this->websiteField === null)
        ) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        if (!$collection instanceof AbstractDb) {
            throw new \UnexpectedValueException('The Quick Search collection factory must create a database collection.');
        }
        $idField = $this->idField ?? 'main_table.' . ($collection->getIdFieldName() ?: 'entity_id');
        $quickFields = $this->quickFields ?: [$this->titleField];
        $searchFields = $context->deep ? ($this->deepFields ?: $quickFields) : $quickFields;
        $this->assertIdentifiers([
            $idField, $this->titleField, ...$this->contextFields, ...$searchFields,
            ...array_filter([$this->storeField, $this->websiteField]),
        ]);

        $connection = $collection->getConnection();
        $select = $collection->getSelect();
        if ($this->storeField !== null) {
            $ids = $context->allowedStoreIds ?? ($context->storeId === null ? null : [$context->storeId]);
            $field = $this->storeField;
        } else {
            $ids = $context->allowedWebsiteIds ?? ($context->websiteId === null ? null : [$context->websiteId]);
            $field = $this->websiteField;
        }
        if ($ids !== null) {
            if ($ids === [] || $field === null) {
                return [];
            }
            $select->where($connection->quoteIdentifier($field) . ' IN (?)', array_map('intval', $ids));
        }

        if ($context->pinIds) {
            $select->where($connection->quoteIdentifier($idField) . ' IN (?)', $context->pinIds);
        } else {
            $pattern = $this->dbHelper->escapeLikeValue($query, ['position' => $context->deep ? 'any' : 'start']);
            $select->where(implode(' OR ', array_map(
                static fn (string $field): string => $connection->quoteInto(
                    $connection->quoteIdentifier($field) . ' LIKE ?',
                    $pattern
                ),
                $searchFields
            )));
        }
        $select->order($idField . ' DESC');
        $collection->setPageSize($context->limit)->setCurPage(1);

        $results = [];
        $typeLabel = (string) __($this->typeLabel); // phpcs:ignore Magento2.Translation.ConstantUsage
        foreach ($collection as $item) {
            $id = (string) $item->getData($this->column($idField));
            if ($id === '') {
                continue;
            }
            $title = trim((string) $item->getData($this->column($this->titleField)));
            $labels = [];
            foreach ($this->contextFields as $field) {
                $value = $item->getData($this->column($field));
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $labels[] = trim((string) $value);
                }
            }
            $results[] = SearchResult::link(
                $title !== '' ? $title : $typeLabel . ' #' . $id,
                $this->backendUrl->getUrl($this->route, [$this->routeIdParam => $id]),
                $labels,
                $typeLabel,
                $id,
                $this->icon
            );
        }

        return $results;
    }

    /** The key a selected column has on the loaded item: the part after the table alias. */
    private function column(string $field): string
    {
        $dot = strrpos($field, '.');

        return $dot === false ? $field : substr($field, $dot + 1);
    }

    private function assertIdentifiers(array $fields): void
    {
        foreach ($fields as $field) {
            if (!is_string($field) || !preg_match(self::IDENTIFIER, $field)) {
                throw new \InvalidArgumentException('Invalid Quick Search collection field.');
            }
        }
    }
}
