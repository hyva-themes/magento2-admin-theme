<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\ViewModel\ScopeContext;
use Magento\Backend\Block\Store\Switcher;
use Magento\Framework\Data\Form;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * Magento's store switcher beside a PHP form, as the native scope switcher above the form.
 *
 * Each option opens the same page with the parameter Magento's switcher sets (`store`, or `website` for a website
 * switcher, unless the block names others) and the request's other parameters, as Magento's switch URL does. In
 * single-store mode Magento's switcher prints nothing, and neither does this one.
 */
class StoreSwitcherCompanion implements LegacyCompanionInterface
{
    private const TEMPLATE = 'Magento_Backend::store/switcher.phtml';

    public function scripts(AbstractBlock $block): array
    {
        return [];
    }

    public function apply(AbstractBlock $block, array $prepared, Form $form): array
    {
        $class = $block instanceof \Magento\Framework\Interception\InterceptorInterface ? get_parent_class($block) : $block::class;
        if (!$block instanceof Switcher || $class !== Switcher::class || $block->getTemplate() !== self::TEMPLATE
            || $block->getData('switch_url') || $block->isStoreGroupSwitchEnabled() || $block->getData('is_using_iframe')
            || (!$block->isWebsiteSwitchEnabled() && !$block->isStoreSwitchEnabled())
        ) {
            throw new LegacyFormRejected('form.legacy.layout_companions', [
                'block' => (string) $block->getNameInLayout(), 'class' => (string) $class,
            ]);
        }
        if (!$block->isShow()) {
            return $prepared;
        }

        $store = $block->getStoreVarName();
        $website = $block->getWebsiteVarName();
        $group = $block->getStoreGroupVarName();
        $currentStore = (string) $block->getRequest()->getParam($store, '');
        $currentWebsite = (string) $block->getRequest()->getParam($website, '');
        $url = static fn (array $params): string => $block->getUrl('*/*/*', ['_current' => true, $store => null, $group => null, $website => null] + $params);
        $options = [];
        if ($block->hasDefaultOption()) {
            $label = (string) $block->getDefaultSelectionName();
            $all = $label === (string) __('All Store Views');
            $options[] = [
                'level' => $all ? ScopeContext::ALL : ScopeContext::DEFAULT,
                'label' => $all ? '' : $label,
                'value' => $url([]),
                'current' => $currentStore === '' && $currentWebsite === '',
            ];
        }
        foreach ($block->getWebsites() as $site) {
            if ($block->isWebsiteSwitchEnabled()) {
                $options[] = [
                    'level' => ScopeContext::WEBSITE,
                    'id' => (int) $site->getId(),
                    'value' => $url([$website => $site->getId()]),
                    'current' => $currentWebsite === (string) $site->getId(),
                ];
            }
            if (!$block->isStoreSwitchEnabled()) {
                continue;
            }
            foreach ($block->getStoreGroups($site) as $storeGroup) {
                foreach ($block->getStores($storeGroup) as $view) {
                    $options[] = [
                        'level' => ScopeContext::VIEW,
                        'id' => (int) $view->getId(),
                        'value' => $url([$store => $view->getId()]),
                        'current' => $currentStore === (string) $view->getId(),
                    ];
                }
            }
        }

        $prepared['scopeSwitcher'] = [
            'options' => $options,
            'label' => $block->isStoreSwitchEnabled() ? __('Store view') : __('Scope'),
            'variant' => 'quiet',
        ];
        return $prepared;
    }
}
