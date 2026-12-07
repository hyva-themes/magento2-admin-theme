<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\View;

use Hyva\AdminShell\Api\UserSettingSanitiserInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Keeps the grid_views document in its strict shape:
 * {<listing namespace>: {views?: {<id>: {label, snapshot}}, default?: <view ref>, hidden?: [<view ref>], imported?: true}}
 * with caps on listings, views per listing, label length and snapshot size. Anything else is rejected.
 */
class PersonalViewsSanitiser implements UserSettingSanitiserInterface
{
    public const MAX_LISTINGS = 100;
    public const MAX_VIEWS = 30;
    public const MAX_LABEL = 80;
    public const MAX_HIDDEN = 100;
    public const LISTING = '/\A[a-zA-Z0-9_]{1,64}\z/';
    public const ID = '/\A[a-z0-9]{1,16}\z/';
    public const REF = '/\A(?:all|p\.[a-z0-9_]{1,64}|s\.[1-9]\d{0,9}|u\.[a-z0-9]{1,16})\z/';
    private const KEYS = ['views', 'default', 'hidden', 'imported'];

    public function __construct(private readonly Snapshot $snapshots)
    {
    }

    public function sanitise(array $value, int $userId): array
    {
        if (count($value) > self::MAX_LISTINGS) {
            throw $this->reject();
        }
        $clean = [];
        foreach ($value as $namespace => $listing) {
            if (!is_string($namespace) || !preg_match(self::LISTING, $namespace) || !is_array($listing)
                || array_diff_key($listing, array_flip(self::KEYS))
            ) {
                throw $this->reject();
            }
            $listing = $this->listing($listing);
            if ($listing) {
                $clean[$namespace] = $listing;
            }
        }

        return $clean;
    }

    private function listing(array $listing): array
    {
        $clean = [];
        $views = $listing['views'] ?? [];
        if (!is_array($views) || count($views) > self::MAX_VIEWS) {
            throw $this->reject();
        }
        foreach ($views as $id => $view) {
            $snapshot = is_array($view) ? $this->snapshots->normalise($view['snapshot'] ?? []) : null;
            $label = is_array($view) && is_string($view['label'] ?? null) ? trim($view['label']) : '';
            if (!is_string($id) || !preg_match(self::ID, $id) || !is_array($view)
                || array_diff_key($view, ['label' => true, 'snapshot' => true])
                || $snapshot === null || $label === '' || mb_strlen($label) > self::MAX_LABEL
            ) {
                throw $this->reject();
            }
            $clean['views'][$id] = ['label' => $label, 'snapshot' => $snapshot];
        }
        if (isset($listing['default'])) {
            if (!is_string($listing['default']) || !preg_match(self::REF, $listing['default'])) {
                throw $this->reject();
            }
            $clean['default'] = $listing['default'];
        }
        if (isset($listing['hidden'])) {
            $hidden = $listing['hidden'];
            if (!is_array($hidden) || !array_is_list($hidden) || count($hidden) > self::MAX_HIDDEN) {
                throw $this->reject();
            }
            foreach ($hidden as $ref) {
                // All can't be hidden: it is the way back to the whole list.
                if (!is_string($ref) || !preg_match(self::REF, $ref) || $ref === 'all') {
                    throw $this->reject();
                }
            }
            if ($hidden) {
                $clean['hidden'] = array_values(array_unique($hidden));
            }
        }
        if (isset($listing['imported'])) {
            if ($listing['imported'] !== true) {
                throw $this->reject();
            }
            $clean['imported'] = true;
        }

        return $clean;
    }

    private function reject(): LocalizedException
    {
        return new LocalizedException(__('These grid views can’t be saved.'));
    }
}
