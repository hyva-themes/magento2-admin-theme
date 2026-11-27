<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\TwoFactorAuth\Ui\Component\Form\User\DataProvider;
use Magento\Ui\Component\Form;
use Magento\User\Model\User;

class AdminUserMfa
{
    public const COMPONENT = 'tfa_edit_user_form';

    public function __construct(
        private readonly Manager $modules,
        private readonly AuthorizationInterface $authorization,
        private readonly UiComponentFactory $components
    ) {
    }

    public function prepare(User $user, bool $hasComponent): ?array
    {
        if ($this->modules->isEnabled('Magento_TwoFactorAuth') !== $hasComponent) {
            return null;
        }
        if (!$hasComponent || !$this->authorization->isAllowed('Magento_TwoFactorAuth::tfa')) {
            return [];
        }
        $form = $this->components->create(self::COMPONENT);
        $provider = $form->getContext()->getDataProvider();
        $children = $form->getChildComponents();
        if (!$form instanceof Form || !$provider instanceof DataProvider
            || array_diff(array_keys($children), ['base_fieldset', 'reset_fieldset', 'tfa_edit_user_form_data_source'])
            || !$this->hasField($children['base_fieldset'] ?? null, 'tfa_providers', 'providers')
            || !$this->hasField($children['reset_fieldset'] ?? null, 'tfa_reset_providers', 'reset_providers')
        ) {
            return null;
        }
        $config = $provider->getMeta()['base_fieldset']['children']['tfa_providers']['arguments']['data']['config'] ?? [];
        if (empty($config['enabled_providers'])) {
            return [];
        }
        $values = $user->getId() ? ($form->getDataSourceData()['data'] ?? []) : [];
        $selected = $user->getData('tfa_providers') ?? $values['tfa_providers'] ?? [];
        $providers = [];
        foreach ($config['enabled_providers'] as $option) {
            $code = (string) $option['value'];
            $providers[$code] = [
                'label' => $option['label'],
                'checked' => is_array($selected) && in_array($code, $selected, true),
            ];
        }

        return [
            'forced' => $config['forced_providers'] ?? [],
            'providers' => $providers,
            'reset' => $values['reset_providers'] ?? [],
        ];
    }

    private function hasField(mixed $fieldset, string $name, string $component): bool
    {
        $children = $fieldset?->getChildComponents() ?? [];

        return array_keys($children) === [$name]
            && ($children[$name]->getData('config')['component'] ?? null) === 'Magento_TwoFactorAuth/js/form/element/' . $component;
    }
}
