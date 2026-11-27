<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Controller\Adminhtml\System\Config\Validatevat\ValidateAdvanced;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;

class OrderDraftVat
{
    public const UPDATE_GROUP = 'order_vat_group';

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderReviewControls $controls,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls,
        private readonly StoreManagerInterface $stores,
        private readonly DesignInterface $design
    ) {
    }

    public function describe(Quote $quote, ThemeInterface $theme): ?array
    {
        if (!$this->authorization->isAllowed(ValidateAdvanced::ADMIN_RESOURCE)) {
            return null;
        }
        $group = $this->controls->prepareAccount($quote, $theme)['group_id'] ?? null;
        return [
            'url' => $this->urls->getUrl('customer/system_config_validatevat/validateAdvanced'),
            'store' => (int) $quote->getStoreId(),
            'currentGroup' => (string) ($group['value'] ?? ''),
            'groups' => array_column($group['options'] ?? [], 'label', 'value'),
        ];
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        $group = $raw['group'] ?? null;
        $current = $raw['current_group'] ?? null;
        if (!$raw || ($raw['operation'] ?? null) !== self::UPDATE_GROUP
            || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'group', 'current_group'])
            || !is_string($group) || !ctype_digit($group) || !is_string($current)
            || !$this->authorization->isAllowed(ValidateAdvanced::ADMIN_RESOURCE)
            || !($quote = $this->context->getQuote()) || !$quote->getAllVisibleItems()
            || (string) $quote->getCustomerGroupId() !== $current
        ) {
            return null;
        }

        $previousStore = $this->stores->getStore()->getId();
        try {
            $this->stores->setCurrentStore($quote->getStoreId());
            $account = $this->controls->prepareAccount($quote, $this->design->getDesignTheme());
            if (!$account || !isset($account['group_id']) || (string) $account['group_id']['value'] !== $current
                || !in_array($group, array_column($account['group_id']['options'], 'value'), true)
            ) {
                return null;
            }
            return [
                'form_key' => $raw['form_key'],
                'order' => ['account' => ['email' => $account['email']['value'], 'group_id' => $group]],
            ];
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }
    }
}
