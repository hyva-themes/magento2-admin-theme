<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\HttpFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\LoginAsCustomerAdminUi\Ui\Customer\Component\ConfirmationPopup\Options;
use Magento\LoginAsCustomerApi\Api\ConfigInterface;

class Assistance
{
    public const TOKEN = 'hyva_customer_assistance';
    private const ROUTE = 'loginascustomer/login/login';

    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly HttpFactory $requests,
        private readonly UrlInterface $urls,
        private readonly Escaper $escaper,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function prepare(int $customer, array $button): ?array
    {
        $label = (string) ($button['label'] ?? '');
        if ($label === '' || !interface_exists(ConfigInterface::class) || !class_exists(Options::class)) {
            return null;
        }
        if (($button['on_click'] ?? '') === 'window.lacNotAllowedPopup()') {
            return ['label' => $label, 'allowed' => false];
        }

        $url = $this->urls->getUrl(self::ROUTE, ['customer_id' => $customer]);
        $expected = 'window.lacConfirmationPopup("' . $this->escaper->escapeHtml($this->escaper->escapeJs($url)) . '")';
        if (($button['on_click'] ?? '') !== $expected) {
            return null;
        }

        $manual = $this->objects->get(ConfigInterface::class)->isStoreManualChoiceEnabled();
        return [
            'label' => $label, 'allowed' => true, 'manual' => $manual, 'url' => $url,
            'token' => $this->token($customer), 'stores' => $manual ? $this->stores($customer) : [],
        ];
    }

    public function accepts(int $customer, string $token, mixed $store): bool
    {
        if (!interface_exists(ConfigInterface::class) || !class_exists(Options::class)) {
            return false;
        }
        $config = $this->objects->get(ConfigInterface::class);
        if (!$config->isEnabled() || !hash_equals($this->token($customer), $token)) {
            return false;
        }
        if (!$config->isStoreManualChoiceEnabled()) {
            return $store === null;
        }
        foreach ($this->stores($customer) as $group) {
            foreach ($group['value'] as $option) {
                if (!$option['disabled'] && (string) $option['value'] === $store) {
                    return true;
                }
            }
        }

        return false;
    }

    private function token(int $customer): string
    {
        return $this->encryptor->hash(self::TOKEN . ':' . $this->formKey->getFormKey() . ':' . $customer);
    }

    private function stores(int $customer): array
    {
        $request = $this->requests->create()->setParam('id', $customer);
        return $this->objects->create(Options::class, ['request' => $request])->toOptionArray();
    }
}
