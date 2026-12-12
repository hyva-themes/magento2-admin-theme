<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Scope;

use Hyva\AdminCompatibility\ViewModel\ScopeContext;
use Magento\Backend\Block\Store\Switcher as StoreSwitcher;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/**
 * The store view switcher: one trigger and menu for every page that picks a store view, website or the default
 * scope. A page hands over its own options, or names a route and the switcher lists Magento's store views for it.
 *
 * What a pick does depends on the data the block gets:
 * - select_id: sets that select and fires its change event, so the page's own handler (unsaved changes, previews)
 *   still decides;
 * - name: sets a hidden form field of that name and fires change, and submits the form when submit is true; a
 *   required field keeps its form from submitting until a scope is picked;
 * - neither: each option is a link to its value; link_attributes adds attributes such as data-grid-request.
 * Before any of these the root fires a cancelable hyva-admin:scope-select event with the value, for scripts that
 * handle the pick themselves.
 *
 * Options: [['level' => 'all'|'default'|'website'|'group'|'view', 'id' => …, 'value' => URL or form value,
 * 'current' => bool, 'label' => optional title, 'offered' => false to only name the current scope], …]. Other data: route, param and levels (when there are no
 * options), label (the menu's accessible name), variant (inline or quiet), placeholder, search (true, false or
 * null for automatic) and id.
 */
class Switcher extends Template
{
    public const VARIANTS = ['inline', 'quiet'];

    /** @var string */
    protected $_template = 'Hyva_AdminCompatibility::scope/switcher.phtml';

    private ?array $prepared = null;

    public function __construct(
        Context $context,
        private readonly ScopeContext $scopeContext,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return array<string, mixed>|null Null when there is nothing to switch between.
     */
    public function getSwitcher(): ?array
    {
        if ($this->prepared !== null) {
            return $this->prepared ?: null;
        }

        $options = $this->getData('options');
        $options = is_array($options) ? $options : $this->routeOptions();
        ['rows' => $rows, 'current' => $current, 'views' => $views] = $this->scopeContext->rows($options);
        $selectable = array_filter($rows, static fn (array $row): bool => $row['type'] !== 'heading');
        if (count($selectable) < 2 && !$this->getData('always')) {
            $this->prepared = [];
            return null;
        }

        $id = (string) ($this->getData('id') ?: 'hyva-scope-' . substr(hash('sha256', (string) $this->getNameInLayout()
            . (string) $this->getData('select_id') . (string) $this->getData('name') . json_encode(array_column($options, 'value'))), 0, 8));
        $search = $this->getData('search');
        $variant = (string) $this->getData('variant');
        $label = (string) ($this->getData('label') ?: __('Store view'));
        $attributes = array_filter(
            (array) $this->getData('link_attributes'),
            static fn ($name): bool => is_string($name) && preg_match('/\A[a-z][a-z0-9-]*\z/', $name) === 1
        );

        return $this->prepared = [
            'id' => preg_replace('/[^A-Za-z0-9_-]/', '-', $id),
            'rows' => $rows,
            'current' => $current,
            'views' => $views,
            'search' => is_bool($search) ? $search : $views >= 5,
            'select' => (string) $this->getData('select_id'),
            'name' => (string) $this->getData('name'),
            'value' => (string) ($current['value'] ?? ''),
            'submit' => (bool) $this->getData('submit'),
            'linkAttributes' => array_values($attributes),
            'label' => $label,
            // Shown and announced when a form with a required, unpicked switcher is submitted.
            'requiredMessage' => (string) ($this->getData('required_message') ?: __('%1 is required.', $label)),
            'placeholder' => (string) ($this->getData('placeholder') ?: __('Choose a store view')),
            'variant' => in_array($variant, self::VARIANTS, true) ? $variant : 'inline',
            'disabled' => (bool) $this->getData('disabled'),
            'required' => (bool) $this->getData('required'),
        ];
    }

    /**
     * Options from Magento's report-style scope keys: '' (all), website:1, group:1 and store:1, each with its label.
     * The key is the value the switcher hands back.
     *
     * @param array<string, string> $labels Key => label, in menu order.
     * @return array<int, array<string, mixed>>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- A pure conversion for templates.
    public static function keyedOptions(array $labels, string $current, string $all = ScopeContext::ALL): array
    {
        $options = [];
        foreach ($labels as $key => $label) {
            [$prefix, $id] = array_pad(explode(':', (string) $key, 2), 2, null);
            $level = match ($prefix) {
                'website' => ScopeContext::WEBSITE,
                'group' => ScopeContext::GROUP,
                '' => $all,
                default => ScopeContext::VIEW,
            };
            $options[] = [
                'level' => $level,
                'id' => $id === null ? null : (int) $id,
                // Stores name their own websites, stores and store views; the page's label stays for the rest.
                'label' => in_array($level, [ScopeContext::ALL, ScopeContext::DEFAULT], true) ? (string) $label : '',
                'fallback' => (string) $label,
                'value' => (string) $key,
                'current' => (string) $key === $current,
            ];
        }

        return $options;
    }

    /**
     * Magento's store views for a route, read through Magento's own switcher so permission modules narrow them.
     *
     * @return array<int, array<string, mixed>>
     */
    private function routeOptions(): array
    {
        $param = (string) ($this->getData('param') ?: 'store');
        $route = (string) ($this->getData('route') ?: '*/*/*');
        $levels = (array) ($this->getData('levels') ?: [ScopeContext::ALL, ScopeContext::VIEW]);
        $websiteParam = (string) ($this->getData('website_param') ?: 'website');
        $current = (string) $this->getRequest()->getParam($param, '');
        $currentWebsite = in_array(ScopeContext::WEBSITE, $levels, true)
            ? (string) $this->getRequest()->getParam($websiteParam, '') : '';
        $url = fn (array $params): string => $this->getUrl($route, ['_current' => true] + $params);
        /** @var StoreSwitcher $switcher */
        $switcher = $this->getLayout()->createBlock(StoreSwitcher::class);
        // Single-store mode: Magento's own switcher hides itself, and so does this one.
        if (!$switcher->isShow()) {
            return [];
        }

        $options = [];
        // Magento's switcher leaves out the default scope for a role limited to websites (hasDefaultOption()).
        if ((in_array(ScopeContext::ALL, $levels, true) || in_array(ScopeContext::DEFAULT, $levels, true))
            && $switcher->hasDefaultOption()
        ) {
            $options[] = [
                'level' => in_array(ScopeContext::ALL, $levels, true) ? ScopeContext::ALL : ScopeContext::DEFAULT,
                'value' => $url([$param => null, $websiteParam => null]),
                'current' => ($current === '' || $current === '0') && $currentWebsite === '',
            ];
        }
        foreach ($switcher->getWebsites() as $website) {
            if (in_array(ScopeContext::WEBSITE, $levels, true)) {
                $options[] = [
                    'level' => ScopeContext::WEBSITE,
                    'id' => (int) $website->getId(),
                    'value' => $url([$param => null, $websiteParam => $website->getId()]),
                    'current' => $current === '' && $currentWebsite === (string) $website->getId(),
                ];
            }
            foreach ($switcher->getStoreGroups($website) as $group) {
                foreach ($switcher->getStores($group) as $store) {
                    $options[] = [
                        'level' => ScopeContext::VIEW,
                        'id' => (int) $store->getId(),
                        // _current keeps the request's website; a store view URL names only the store view.
                        'value' => $url([$param => $store->getId(), $websiteParam => null]),
                        'current' => $current === (string) $store->getId() || $current === (string) $store->getCode(),
                    ];
                }
            }
        }

        return $options;
    }
}
