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
use Magento\Config\Model\Config\ScopeDefiner;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\AbstractElement;
use Magento\Config\Model\Config\Structure\Element\AbstractComposite;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Locale\ResolverInterface;

/**
 * Searches the labels, paths and comments of the configuration fields and sections the admin may open.
 *
 * Walking the whole configuration structure is slow, so the searchable text of each section is kept in the
 * configuration cache, which Magento cleans whenever configuration or modules change. One entry holds every section
 * for an interface locale (labels and comments are translated) and a scope type (default, website or store view:
 * the showInDefault, showInWebsite and showInStore flags decide which groups and fields exist there). Nothing else in
 * an entry depends on the request or the admin. Which sections an admin may use is decided on every request, by
 * listing the sections with Magento's ACL and visibility checks before any cached text is read; the section ACL is
 * the only permission Magento applies to configuration. The Payment Methods section changes with the merchant country
 * in the request, so it is never cached.
 */
class SettingSearch
{
    private const LIMIT = 12;
    private const CACHE_PREFIX = 'hyva_admin_setting_search_';
    private const UNCACHED_SECTIONS = ['payment'];

    private readonly ConfigCache $cache;
    private readonly ResolverInterface $locale;
    private readonly ScopeDefiner $scopeDefiner;
    /**
     * Section entries by section ID for $recordsKey. An entry lists its distinct contexts as [labels, normalised
     * labels] under 'g', and its records under 'r' as [title, normalised title, path below the section, 1 for a
     * field or 0 for the section, context index, normalised comment].
     *
     * @var array<string, array{g: list<array{list<string>, string}>, r: list<array>}>
     */
    private array $records = [];
    private ?string $recordsKey = null;
    private bool $changed = false;

    public function __construct(
        private readonly Structure $structure,
        private readonly UrlInterface $backendUrl,
        ?ConfigCache $cache = null,
        ?ResolverInterface $locale = null,
        ?ScopeDefiner $scopeDefiner = null
    ) {
        $this->cache = $cache ?? ObjectManager::getInstance()->get(ConfigCache::class);
        $this->locale = $locale ?? ObjectManager::getInstance()->get(ResolverInterface::class);
        $this->scopeDefiner = $scopeDefiner ?? ObjectManager::getInstance()->get(ScopeDefiner::class);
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

        $key = $this->cacheKey();
        if ($key !== $this->recordsKey) {
            $this->records = $this->loadRecords($key);
            $this->recordsKey = $key;
            $this->changed = false;
        }

        $matches = [];
        $terms = explode(' ', $query);
        // Only sections the admin may open now are listed; cached text is read for those alone.
        foreach ($this->getSections() as [$tab, $section]) {
            $sectionId = $section->getId();
            if ($pinIds && !array_filter($pinIds, static fn (string $id): bool =>
                $id === $sectionId || str_starts_with($id, $sectionId . '/'))) {
                continue;
            }
            $entry = $this->sectionRecords($section, $tab, $sectionId);
            foreach ($entry['r'] as [$title, $heading, $relativePath, $isField, $contextIndex, $comment]) {
                $path = $this->fullPath($sectionId, $relativePath);
                [$labels, $context] = $entry['g'][$contextIndex] ?? [[], ''];
                $record = ['t' => $title, 'x' => $labels, 'p' => $path, 'f' => $isField, 's' => $sectionId];
                if ($pinIds) {
                    if (in_array($path, $pinIds, true)) {
                        $matches[] = $record + ['score' => 1];
                    }
                    continue;
                }
                $score = $this->score($heading, $context, $path, $comment, $query, $terms, $deep);
                if ($score !== 0) {
                    $at = mb_strpos($heading, $query);
                    $matches[] = $record + ['score' => $score, 'at' => $at === false ? PHP_INT_MAX : $at,
                        'length' => mb_strlen($heading)];
                }
            }
        }

        $this->saveRecords();

        // Among equal scores the title naming it earliest, then the shortest, comes first ("guest": Allow Guest
        // Checkout before Credit Memo Comment Email Template for Guest).
        usort($matches, static fn (array $first, array $second): int => [$second['score'], $first['at'] ?? 0,
            $first['length'] ?? 0] <=> [$first['score'], $second['at'] ?? 0, $second['length'] ?? 0]);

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

    private function sectionRecords(Section $section, string $tab, string $sectionId): array
    {
        if (in_array($sectionId, self::UNCACHED_SECTIONS, true)) {
            return $this->compactRecords($this->structure->getElement($sectionId), $tab, $sectionId);
        }
        if (!isset($this->records[$sectionId])) {
            $this->records[$sectionId] = $this->compactRecords($section, $tab, $sectionId);
            $this->changed = true;
        }

        return $this->records[$sectionId];
    }

    /** Only what matching and links need, with each group's context stored once. */
    private function compactRecords(AbstractElement $section, string $tab, string $sectionId): array
    {
        $contexts = [];
        $records = [];
        foreach ($this->getRecords($section, [$tab], $sectionId) as $record) {
            $labels = array_values(array_filter($record['context']));
            $key = implode("\n", $labels);
            if (!isset($contexts[$key])) {
                $contexts[$key] = [count($contexts), [$labels, $this->normalise(implode(' ', $record['context']))]];
            }
            $path = implode('/', $record['path']);
            $records[] = [
                $record['title'],
                $this->normalise($record['title']),
                match (true) {
                    $path === $sectionId => '',
                    str_starts_with($path, $sectionId . '/') => substr($path, strlen($sectionId) + 1),
                    default => '/' . $path,
                },
                $record['field'] ? 1 : 0,
                $contexts[$key][0],
                $this->normalise($record['comment']),
            ];
        }

        return ['g' => array_column($contexts, 1), 'r' => $records];
    }

    private function fullPath(string $sectionId, string $relativePath): string
    {
        return match (true) {
            $relativePath === '' => $sectionId,
            $relativePath[0] === '/' => substr($relativePath, 1),
            default => $sectionId . '/' . $relativePath,
        };
    }

    /** Locale for the translated text, scope type for which groups and fields are visible. */
    private function cacheKey(): string
    {
        return self::CACHE_PREFIX . sha1($this->locale->getLocale() . '|' . $this->scopeDefiner->getScope());
    }

    private function loadRecords(string $key): array
    {
        $cached = $this->cache->load($key);
        if (is_string($cached) && $cached !== '') {
            try {
                $records = json_decode($cached, true, 16, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                // A damaged entry is rebuilt below.
                return [];
            }

            return is_array($records) ? $records : [];
        }

        return [];
    }

    private function saveRecords(): void
    {
        if ($this->changed && $this->recordsKey !== null) {
            $this->cache->save(
                json_encode($this->records, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                $this->recordsKey,
                [ConfigCache::CACHE_TAG]
            );
            $this->changed = false;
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

    private function score(
        string $heading,
        string $context,
        string $path,
        string $comment,
        string $query,
        array $terms,
        bool $deep
    ): int {
        if (!$deep) {
            return $this->headingScore($heading, $query) ?? (str_contains($context, $query) ? 50 : 0);
        }

        $labels = trim($context . ' ' . $heading);
        $haystack = trim($labels . ' ' . $this->normalise(str_replace('/', ' ', $path) . ' ' . $comment));
        foreach ($terms as $term) {
            if (!str_contains($haystack, $term)) {
                return 0;
            }
        }

        return $this->headingScore($heading, $query) ?? (str_contains($labels, $query) ? 50 : 30);
    }

    /**
     * How well the title matches: whole words and the starts of words before a match inside a word ("guest" finds
     * Allow Guest Checkout before Guestbook Size and Requests limit per guest before Nonguest Pricing).
     * Both strings are normalised: lower case, words separated by single spaces.
     */
    private function headingScore(string $heading, string $query): ?int
    {
        $padded = ' ' . $heading . ' ';
        return match (true) {
            $heading === $query => 100,
            str_starts_with($padded, ' ' . $query . ' ') => 90,
            str_contains($padded, ' ' . $query . ' ') => 85,
            str_starts_with($heading, $query) => 80,
            str_contains($padded, ' ' . $query) => 75,
            str_contains($heading, $query) => 60,
            default => null,
        };
    }

    private function getResult(array $record, array $scope, array $paymentParameters): array
    {
        $path = explode('/', $record['p']);
        $params = ['section' => $record['s']] + $scope;
        if ($record['s'] === 'payment') {
            $params += $paymentParameters;
        }
        if ($record['f']) {
            $params['group'] = implode('_', array_slice($path, 1, -1));
            $params['field'] = end($path);
            $params['_fragment'] = implode('_', $path);
        }

        return [
            'title' => $this->plain($record['t']),
            'context' => array_map(fn (string $label): string => $this->plain($label), $record['x']),
            'pinId' => $record['p'],
            'kind' => $record['f'] ? 'field' : 'section',
            'url' => $this->backendUrl->getUrl('adminhtml/system_config/edit', $params),
        ];
    }

    /** Some labels carry markup or entities for Magento's own page (PayPal's "&nbsp;<i>…</i>"); results show text. */
    private function plain(string $value): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Labels are shown as text.
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $value) ?? $value);
    }

    private function normalise(string $value): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Convert HTML entities before indexing the human-readable label.
        $value = mb_strtolower(strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return trim(preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? '');
    }
}
