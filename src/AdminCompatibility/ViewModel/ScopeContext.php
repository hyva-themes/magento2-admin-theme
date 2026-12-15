<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\Routing\AdminGwsRole;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Throwable;

/**
 * Where a scoped page stands in Default › Website › Store view, in Magento's fixed words, for the Scene, the
 * Aside and the store view switcher (Hum Backstage scope components).
 */
class ScopeContext implements ArgumentInterface
{
    public const ALL = 'all';
    public const DEFAULT = 'default';
    public const WEBSITE = 'website';
    public const GROUP = 'group';
    public const VIEW = 'view';

    /** Whether this response has built a Scene, which carries the scope context scope.js reads. */
    private bool $scenePrinted = false;

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly RequestInterface $request,
        private readonly UrlInterface $url,
        private readonly AdminGwsRole $gwsRole
    ) {
    }

    /**
     * The Aside's state for a field with an inherit checkbox, as scope.js first renders it from the Scene's context
     * (stateOf, parentKind, fromConfig and renderAside there), so the tag paints in its final shape and size. Null
     * when the page has no Scene, where scope.js leaves the tag naming the field's scope.
     *
     * @param string $inheritLabel The checkbox's label, e.g. "Use Website".
     * @param string $inheritName The checkbox's name.
     * @return array{state: string, word: string}|null
     */
    public function asideState(string $inheritLabel, string $inheritName, bool $checked, bool $disabled): ?array
    {
        if ($this->storeManager->isSingleStoreMode()) {
            return null;
        }
        $text = mb_strtolower(trim($inheritLabel));
        $has = static fn (array $labels): bool => array_filter(
            $labels,
            static fn ($label): bool => str_contains($text, mb_strtolower((string) $label))
        ) !== [];
        $from = match (true) {
            $has([__('Use Website')]) => self::WEBSITE,
            $has([__('Use Default'), __('Use Default Value')]) => self::DEFAULT,
            $has([__('Use system value')]) => 'system',
            default => self::DEFAULT,
        };
        $words = [
            self::DEFAULT => __('Default'),
            self::WEBSITE => __('Website'),
            'system' => __('System value'),
        ];
        if ($disabled) {
            return ['state' => 'locked', 'word' => (string) $words[$from]];
        }
        if (!$checked) {
            return ['state' => 'own', 'word' => (string) __('Overridden')];
        }
        $config = preg_match('/(^|[[_])use_config[[_]/', $inheritName) === 1 || $has([__('Use Config Settings')]);

        return ['state' => 'inherited', 'word' => (string) ($config ? __('Configuration') : $words[$from])];
    }

    /**
     * The Aside's state for a field without an inherit checkbox on a page whose values fall straight back to the
     * default (products and categories), as scope.js renders it: locked where the field's scope is wider than the
     * store view being edited ("Global", "Website"), otherwise null (the tag keeps naming the field's scope).
     *
     * @param string $kind The field's scope: global, website, store or view (scope/hint.phtml).
     * @return array{state: string, word: string}|null
     */
    public function rankState(string $kind): ?array
    {
        if ($this->storeManager->isSingleStoreMode() || !$this->currentStore()) {
            return null;
        }
        return match ($kind) {
            'global' => ['state' => 'locked', 'word' => (string) __('Global')],
            'website' => ['state' => 'locked', 'word' => (string) __('Website')],
            default => null,
        };
    }

    /**
     * Whether a Scene was printed earlier in this response (editors print it above their fields). Its fields then
     * print their inherit checkbox hidden, as scope.js leaves it: the field's scope tag takes its place.
     */
    public function scenePrinted(): bool
    {
        return $this->scenePrinted;
    }

    /**
     * The Scene for the current request, or null when the installation has one store view.
     *
     * @param string $route Route of the page, e.g. catalog/product/edit.
     * @param array<string, scalar> $params Route params without the scope (store and website).
     * @param bool $websiteLevel Whether values can be set per website (configuration) or fall straight back to
     *                           the default from a store view (products and categories).
     * @return array<string, mixed>|null
     */
    public function scene(string $route, array $params, bool $websiteLevel): ?array
    {
        if ($this->storeManager->isSingleStoreMode()) {
            return null;
        }

        $store = $this->currentStore();
        $website = $store ? null : $this->currentWebsite($websiteLevel);
        $level = $store ? self::VIEW : ($website ? self::WEBSITE : self::DEFAULT);
        $defaultUrl = $this->url->getUrl($route, $params + ($websiteLevel ? [] : ['store' => 0]));
        $chain = [[
            'level' => self::DEFAULT,
            'kind' => (string) __('Default'),
            'name' => (string) __('Default configuration'),
            'current' => $level === self::DEFAULT,
            // A role limited to websites cannot open the default scope: Magento's switcher does not offer it.
            'url' => $level === self::DEFAULT || $this->gwsRole->isRestricted() ? null : $defaultUrl,
        ]];

        $websiteModel = $website ?? ($store ? $this->storeManager->getWebsite($store->getWebsiteId()) : null);
        if ($websiteModel && $websiteLevel) {
            $chain[] = [
                'level' => self::WEBSITE,
                'kind' => (string) __('Website'),
                'name' => (string) $websiteModel->getName(),
                'current' => $level === self::WEBSITE,
                'url' => $level === self::WEBSITE ? null
                    : $this->url->getUrl($route, $params + ['website' => $websiteModel->getId()]),
            ];
        }

        $where = '';
        if ($store) {
            $group = $this->storeManager->getGroup($store->getStoreGroupId());
            $where = (string) __('in %1 › %2', $websiteModel?->getName(), $group->getName());
            $chain[] = [
                'level' => self::VIEW,
                'kind' => (string) __('Store view'),
                'name' => (string) $store->getName(),
                'current' => true,
                'url' => null,
            ];
        }

        $current = end($chain);
        $this->scenePrinted = true;

        return [
            'level' => $level,
            'websiteLevel' => $websiteLevel,
            'kind' => $current['kind'],
            'name' => $current['name'],
            'where' => $where,
            'chain' => $chain,
            'say' => $this->reach($level, $websiteModel?->getId(), $websiteLevel),
            'parent' => $this->parentWord($level, $websiteLevel),
        ];
    }

    /**
     * Store view switcher rows from a page's own scope options, grouped by website and store. A page passes the
     * options its own switcher offers, so permission modules that narrow those also narrow the menu.
     *
     * Each option has a level (all, default, website, group or view), the website, store or store view id for the
     * last three, the value the switcher hands to the page (a URL, or a form value), and whether it is current. A
     * label replaces the level's own title; a fallback is the title when the store no longer exists. An option with
     * offered false is left out of the rows and only names the current scope (Magento's switcher does not offer it).
     *
     * @param array<int, array{level: string, id?: int|string|null, label?: string, fallback?: string, value?: string,
     *     url?: string, current?: bool, offered?: bool}> $options
     * @return array{rows: array<int, array<string, mixed>>, current: array<string, mixed>|null, views: int}
     */
    public function rows(array $options): array
    {
        $rows = [];
        $current = null;
        $views = 0;
        $lastHeading = null;
        foreach ($options as $option) {
            $level = (string) ($option['level'] ?? self::VIEW);
            $label = (string) ($option['label'] ?? '');
            $row = [
                'type' => $level,
                'value' => (string) ($option['value'] ?? $option['url'] ?? ''),
                'current' => !empty($option['current']),
                'title' => $label,
                'sub' => '',
                'search' => '',
            ];
            try {
                if ($level === self::WEBSITE) {
                    $website = $this->storeManager->getWebsite($option['id']);
                    $count = 0;
                    foreach ($website->getGroups() as $group) {
                        $count += count($group->getStores());
                    }
                    $row['title'] = $label !== '' ? $label : (string) $website->getName();
                    $row['sub'] = $count === 1
                        ? (string) __('Website · its 1 store view')
                        : (string) __('Website · all %1 store views', $count);
                    $row['search'] = $row['title'] . ' ' . $website->getCode();
                } elseif ($level === self::GROUP) {
                    $group = $this->storeManager->getGroup($option['id']);
                    $website = $this->storeManager->getWebsite($group->getWebsiteId());
                    $count = count($group->getStores());
                    // A selectable store heads its own store views.
                    $heading = $website->getId() . '/' . $group->getId();
                    if ($heading !== $lastHeading) {
                        $rows[] = ['type' => 'heading', 'website' => $website->getName(), 'group' => $group->getName()];
                        $lastHeading = $heading;
                    }
                    $row['title'] = $label !== '' ? $label : (string) $group->getName();
                    $row['sub'] = $count === 1
                        ? (string) __('Store · its 1 store view')
                        : (string) __('Store · all %1 store views', $count);
                    $row['search'] = implode(' ', [$row['title'], $group->getCode(), $website->getName()]);
                } elseif ($level === self::VIEW && isset($option['id'])) {
                    $store = $this->storeManager->getStore($option['id']);
                    $website = $this->storeManager->getWebsite($store->getWebsiteId());
                    $group = $this->storeManager->getGroup($store->getStoreGroupId());
                    $heading = $website->getId() . '/' . $group->getId();
                    if ($heading !== $lastHeading) {
                        $rows[] = ['type' => 'heading', 'website' => $website->getName(), 'group' => $group->getName()];
                        $lastHeading = $heading;
                    }
                    $row['title'] = $label !== '' ? $label : (string) $store->getName();
                    $row['sub'] = implode(' · ', array_filter([(string) $store->getCode(), $this->address($store)]));
                    $row['search'] = implode(' ', [
                        $row['title'], $store->getName(), $row['sub'], $group->getName(), $website->getName(),
                    ]);
                    $views++;
                } elseif ($level === self::ALL) {
                    $row['title'] = $label !== '' ? $label : (string) __('All store views');
                    $row['sub'] = (string) __('Every website and store view');
                } elseif ($level === self::DEFAULT) {
                    // Magento's "All Store Views" or "Default Config": the design system's one name on scoped pages.
                    $row['title'] = (string) __('Default configuration');
                    $row['sub'] = (string) __('The starting point for every store view');
                } else {
                    $views++;
                }
            // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock.DetectedCatch
            } catch (NoSuchEntityException) {
                // A store that no longer exists keeps the page's own label.
            }
            $row['title'] = $row['title'] !== '' ? $row['title'] : (string) ($option['fallback'] ?? '');
            if ($row['title'] === '') {
                continue;
            }
            $row['search'] = mb_strtolower($row['search'] !== '' ? $row['search'] : $row['title']);
            if ($row['current'] && $current === null) {
                $current = $row;
            }
            // An option the page's own switcher does not offer only names the current scope.
            if (($option['offered'] ?? true) === false) {
                continue;
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'current' => $current, 'views' => $views];
    }

    private function currentStore(): ?StoreInterface
    {
        $id = $this->request->getParam('store');
        if ($id === null || $id === '' || $id === '0' || !is_scalar($id)) {
            return null;
        }
        try {
            $store = $this->storeManager->getStore($id);
        } catch (NoSuchEntityException) {
            return null;
        }

        return (int) $store->getId() === Store::DEFAULT_STORE_ID ? null : $store;
    }

    private function currentWebsite(bool $websiteLevel): ?WebsiteInterface
    {
        $id = $this->request->getParam('website');
        if (!$websiteLevel || $id === null || $id === '' || !is_scalar($id)) {
            return null;
        }
        try {
            return $this->storeManager->getWebsite($id);
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /** One sentence of reach, in the voice of a colleague. */
    private function reach(string $level, int|string|null $websiteId, bool $websiteLevel): string
    {
        if ($level === self::VIEW) {
            return (string) __('Changes here reach this store view only. Anything you leave alone stays inherited.');
        }
        if ($level === self::DEFAULT) {
            return $websiteLevel
                ? (string) __('Every shop starts from these values.')
                : (string) __('Every store view starts from these values, unless it sets its own.');
        }

        $names = [];
        foreach ($this->storeManager->getWebsite($websiteId)->getGroups() as $group) {
            foreach ($group->getStores() as $store) {
                $names[] = (string) $store->getName();
            }
        }
        $reach = match (true) {
            count($names) === 1 => $names[0],
            count($names) <= 3 => (string) __('%1 and %2', implode(', ', array_slice($names, 0, -1)), end($names)),
            default => (string) __('all %1 store views', count($names)),
        };

        return (string) __('Changes here reach %1 in this website, unless a store view overrides them.', $reach);
    }

    private function parentWord(string $level, bool $websiteLevel): string
    {
        return match ($level) {
            self::VIEW => $websiteLevel ? (string) __('Website') : (string) __('Default'),
            self::WEBSITE => (string) __('Default'),
            default => '',
        };
    }

    private function address(StoreInterface $store): string
    {
        try {
            $url = (string) $store->getBaseUrl(UrlInterface::URL_TYPE_LINK);
            return rtrim((string) preg_replace('~^https?://(www\.)?~', '', $url), '/');
        } catch (Throwable) {
            return (string) $store->getCode();
        }
    }
}
