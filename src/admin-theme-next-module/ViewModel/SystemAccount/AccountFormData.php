<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\ViewModel\SystemAccount;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\Locale\OptionInterface;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;

class AccountFormData implements ArgumentInterface
{
    public function __construct(
        private readonly AuthSession $authSession,
        private readonly UserFactory $userFactory,
        private readonly OptionInterface $deployedLocales
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function getUserData(): array
    {
        $userId = (int) $this->authSession->getUser()->getId();
        /**
 * @var User $user
*/
        $user = $this->userFactory->create()->load($userId);

        return [
            'user_id' => (string) $userId,
            'username' => (string) $user->getUserName(),
            'firstname' => (string) $user->getFirstName(),
            'lastname' => (string) $user->getLastName(),
            'email' => (string) $user->getEmail(),
            'interface_locale' => (string) $user->getInterfaceLocale(),
        ];
    }

    /**
     * @return array<int, array{value:string, label:string}>
     */
    public function getInterfaceLocales(): array
    {
        $locales = [];
        foreach ($this->deployedLocales->getTranslatedOptionLocales() as $option) {
            if (!is_array($option)) {
                continue;
            }

            $locales[] = [
                'value' => (string) ($option['value'] ?? ''),
                'label' => (string) ($option['label'] ?? ''),
            ];
        }

        return $locales;
    }
}
