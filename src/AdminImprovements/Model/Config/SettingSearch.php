<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\Config;

use Generator;
use Magento\Backend\Model\UrlInterface;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\AbstractElement;
use Magento\Config\Model\Config\Structure\Element\AbstractComposite;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Section;

class SettingSearch
{
    private const LIMIT = 12;

    public function __construct(
        private readonly Structure $structure,
        private readonly UrlInterface $backendUrl
    ) {
    }

    public function find(
        string $query,
        array $scope,
        array $paymentParameters = [],
        bool $deep = true,
        int $limit = self::LIMIT,
        array $pinIds = []
    ): array {
        $query = $this->normalise($query);
        if (!$pinIds && mb_strlen($query) < 2) {
            return [];
        }

        $matches = [];
        $terms = explode(' ', $query);
        foreach ($this->getSections() as [$tab, $section]) {
            $sectionId = $section->getId();
            if ($pinIds && !array_filter($pinIds, static fn (string $id): bool =>
                $id === $sectionId || str_starts_with($id, $sectionId . '/'))) {
                continue;
            }
            if ($sectionId === 'payment') {
                $section = $this->structure->getElement($sectionId);
            }
            foreach ($this->getRecords($section, [$tab], $sectionId) as $record) {
                if ($pinIds) {
                    if (in_array(implode('/', $record['path']), $pinIds, true)) {
                        $matches[] = $record + ['score' => 1];
                    }
                    continue;
                }
                $score = $this->score($record, $query, $terms, $deep);
                if ($score !== 0) {
                    $matches[] = $record + ['score' => $score];
                }
            }
        }

        usort($matches, static fn (array $first, array $second): int => $second['score'] <=> $first['score']);

        return array_map(
            fn (array $match): array => $this->getResult($match, $scope, $paymentParameters),
            array_slice($matches, 0, $limit)
        );
    }

    private function getSections(): Generator
    {
        foreach ($this->structure->getTabs() as $tab) {
            $label = (string) $tab->getLabel();
            foreach ($tab->getChildren() as $section) {
                if ($section instanceof Section && $section->isAllowed()) {
                    yield [$label, $section];
                }
            }
        }
    }

    private function getRecords(AbstractElement $element, array $context, string $sectionId): Generator
    {
        $title = trim((string) $element->getLabel());
        $isField = $element instanceof Field;
        if ($title !== '' && ($element instanceof Section || ($isField && $element->getType() !== 'hidden'))) {
            $comment = $element->getAttribute('comment');
            yield [
                'title' => $title,
                'context' => $context,
                'section' => $sectionId,
                'path' => explode('/', ltrim($element->getPath(), '/')),
                'field' => $isField,
                'comment' => is_string($comment) ? (string) __($comment) : '',
            ];
        }

        if ($element instanceof AbstractComposite) {
            if ($title !== '') {
                $context[] = $title;
            }
            foreach ($element->getChildren() as $child) {
                yield from $this->getRecords($child, $context, $sectionId);
            }
        }
    }

    private function score(array $record, string $query, array $terms, bool $deep): int
    {
        $heading = $this->normalise($record['title']);
        if (!$deep) {
            return match (true) {
                $heading === $query => 100,
                str_starts_with($heading, $query) => 80,
                str_contains($heading, $query) => 70,
                str_contains($this->normalise(implode(' ', $record['context'])), $query) => 50,
                default => 0,
            };
        }

        $labels = $this->normalise(implode(' ', [...$record['context'], $record['title']]));
        $haystack = $labels . ' ' . $this->normalise(implode(' ', $record['path']) . ' ' . $record['comment']);
        foreach ($terms as $term) {
            if (!str_contains($haystack, $term)) {
                return 0;
            }
        }

        return match (true) {
            $heading === $query => 100,
            str_starts_with($heading, $query) => 80,
            str_contains($heading, $query) => 70,
            str_contains($labels, $query) => 50,
            default => 30,
        };
    }

    private function getResult(array $record, array $scope, array $paymentParameters): array
    {
        $path = $record['path'];
        $params = ['section' => $record['section']] + $scope;
        if ($record['section'] === 'payment') {
            $params += $paymentParameters;
        }
        if ($record['field']) {
            $params['group'] = implode('_', array_slice($path, 1, -1));
            $params['field'] = end($path);
            $params['_fragment'] = implode('_', $path);
        }

        return [
            'title' => $record['title'],
            'context' => array_values(array_filter($record['context'])),
            'pinId' => implode('/', $path),
            'kind' => $record['field'] ? 'field' : 'section',
            'url' => $this->backendUrl->getUrl('adminhtml/system_config/edit', $params),
        ];
    }

    private function normalise(string $value): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Convert HTML entities before indexing the human-readable label.
        $value = mb_strtolower(strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return trim(preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? '');
    }
}
