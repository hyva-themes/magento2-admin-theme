<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * What a listing's records are called in its pager ("1–20 of 207 products"): the listing's `record_noun`
 * presentation option when it declares one, otherwise its (translated) title when that reads as a short plural noun
 * ("Products", "Cart Price Rules", "URL Rewrites"), lower-cased except for acronyms. Anything else ("Feeds
 * Management", "Import History", "Hyvä POS") is null, and the pager says "results".
 */
class GridRecordNoun implements ArgumentInterface
{
    private const MAX_WORDS = 4;

    /**
     * The pager's noun for the listing's records, or null when the pager should say "results".
     *
     * @param string $title The listing's (translated) title.
     * @param mixed $declared The listing's `record_noun` presentation option.
     * @return string|null
     */
    public function noun(string $title, mixed $declared = null): ?string
    {
        if (is_string($declared) && trim($declared) !== '') {
            return (string) __(trim($declared));
        }
        $words = preg_split('/\s+/u', trim($title), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$words || count($words) > self::MAX_WORDS) {
            return null;
        }
        foreach ($words as $word) {
            if (!preg_match('/\A\p{L}[\p{L}\'’-]*\z/u', $word)) {
                return null;
            }
        }
        $last = (string) end($words);
        if ($this->isAcronym($last) || !preg_match('/[^s]s\z/u', mb_strtolower($last))) {
            return null;
        }

        return implode(' ', array_map(
            fn (string $word): string => $this->isAcronym($word) ? $word : mb_strtolower($word),
            $words
        ));
    }

    /**
     * True for an all-capitals word of more than one letter (URL, SKU).
     *
     * @param string $word
     * @return bool
     */
    private function isAcronym(string $word): bool
    {
        return mb_strlen($word) > 1 && mb_strtoupper($word) === $word;
    }
}
