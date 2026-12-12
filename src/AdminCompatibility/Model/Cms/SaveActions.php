<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Ui\Component\Control\Container;

class SaveActions
{
    public function __construct(private readonly ButtonProviderFactory $providers)
    {
    }

    public function prepare(string $provider, string $namespace, string $kind): ?array
    {
        $data = $this->providers->create($provider)->getButtonData();
        $target = $namespace . '.' . $namespace;
        $primary = $kind === 'page' ? [false] : [true, ['back' => 'continue']];
        if (($data['class_name'] ?? null) !== Container::SPLIT_BUTTON
            || !$this->matches($data, $target, $primary)
            || !is_array($data['options'] ?? null)
            || !$this->hasLabel($data['label'] ?? null)
            || !$this->hasLabel($data['dropdown_button_aria_label'] ?? null)
        ) {
            return null;
        }

        $backValues = ['save_and_duplicate' => 'duplicate', 'save_and_close' => $kind === 'page' ? null : 'close'];
        $options = [];
        foreach ($data['options'] as $option) {
            $id = $option['id_hard'] ?? '';
            $label = $option['label'] ?? null;
            if (!is_string($id) || !array_key_exists($id, $backValues) || isset($options[$id])
                || !$this->hasLabel($label)
            ) {
                return null;
            }
            $back = $backValues[$id];
            if (!$this->matches($option, $target, $back === null ? [true] : [true, ['back' => $back]])) {
                return null;
            }
            $options[$id] = ['label' => (string) $label, 'back' => $back];
        }

        return [
            'label' => (string) $data['label'],
            // Magento's page Save submits without a redirect, which its form client sends as "back/edit" in the URL;
            // the block's Save sends back=continue.
            'back' => $kind === 'page' ? null : 'continue',
            'optionsLabel' => (string) $data['dropdown_button_aria_label'],
            'options' => $options,
        ];
    }

    private function matches(array $button, string $target, array $params): bool
    {
        $actions = [[
            'targetName' => $target,
            'actionName' => 'save',
            'params' => $params,
        ]];

        return !isset($button['url']) && !isset($button['on_click']) && !isset($button['aclResource'])
            && ($button['data_attribute'] ?? null) === ['mage-init' => ['buttonAdapter' => ['actions' => $actions]]];
    }

    private function hasLabel(mixed $label): bool
    {
        return (is_string($label) || $label instanceof Phrase) && (string) $label !== '';
    }
}
