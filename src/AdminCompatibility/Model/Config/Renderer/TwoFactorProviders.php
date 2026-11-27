<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Framework\Data\Form\Element\AbstractElement;

class TwoFactorProviders implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): array
    {
        $field['required'] = true;
        $field['widget'] = [
            'kind' => 'twoFactorProviders',
            'duoFields' => [
                'twofactorauth_duo_client_id',
                'twofactorauth_duo_client_secret',
                'twofactorauth_duo_api_hostname',
                'twofactorauth_duo_integration_key',
                'twofactorauth_duo_secret_key',
            ],
            'confirm' => (string) __('Are you sure you want to disable all currently active providers? All admin users will be required to configure an available method before they can log in.'),
        ];

        return $field;
    }
}
