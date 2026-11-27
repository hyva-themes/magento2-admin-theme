<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Block\Adminhtml\Product\Edit\Button\Save;
use Magento\ConfigurableProduct\Block\Adminhtml\Product\Edit\Button\Save as ConfigurableSave;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Ui\Component\Control\Container;

class SaveActions
{
    private const PRODUCT = ['product_form.product_form', 'save'];
    private const VARIATIONS = ['product_form.product_form.configurableVariations', 'saveFormHandler'];
    private const OPTIONS = ['save_and_new' => 'new', 'save_and_duplicate' => 'duplicate', 'save_and_close' => null];

    public function __construct(private readonly ButtonProviderFactory $providers)
    {
    }

    public function prepare(array $buttons): ?array
    {
        $provider = $buttons['save'] ?? null;
        if (!in_array($provider, [Save::class, ConfigurableSave::class], true)) {
            return null;
        }

        $data = $this->providers->create($provider)->getButtonData();
        $action = $this->getAction($data);
        $target = [$action['targetName'] ?? null, $action['actionName'] ?? null];
        if (($data['class_name'] ?? null) !== Container::SPLIT_BUTTON
            || !in_array($target, $provider === Save::class ? [self::PRODUCT] : [self::PRODUCT, self::VARIATIONS], true)
            || ($action['params'] ?? null) !== [false]
            || !is_array($data['options'] ?? null)
        ) {
            return null;
        }

        $options = [];
        foreach ($data['options'] as $option) {
            $id = $option['id_hard'] ?? '';
            $label = $option['label'] ?? null;
            if (!is_string($id) || !array_key_exists($id, self::OPTIONS) || isset($options[$id])
                || ((!is_string($label) && !$label instanceof Phrase) || (string) $label === '')
            ) {
                return null;
            }
            $back = self::OPTIONS[$id];
            $params = $back === null ? [true] : [true, ['back' => $back]];
            $prepared = $this->getAction($option);
            if ([$prepared['targetName'] ?? null, $prepared['actionName'] ?? null] !== $target
                || ($prepared['params'] ?? null) !== $params
            ) {
                return null;
            }
            $options[$id] = ['label' => (string) $label, 'back' => $back];
        }

        return $options;
    }

    private function getAction(array $button): ?array
    {
        $attributes = $button['data_attribute'] ?? null;
        $actions = $attributes['mage-init']['buttonAdapter']['actions'] ?? null;
        if (isset($button['url']) || isset($button['on_click']) || isset($button['aclResource'])
            || !is_array($actions) || count($actions) !== 1 || !is_array($actions[0] ?? null)
            || $attributes !== ['mage-init' => ['buttonAdapter' => ['actions' => $actions]]]
        ) {
            return null;
        }

        return $actions[0];
    }
}
