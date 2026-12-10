<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Customer\Api\CustomerNameGenerationInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Throwable;

/**
 * Who a new order is for and where, from the admin order session, as stock Magento's order entry title names them
 * ("Create New Order for Jane Doe in Default Store View"). Edited orders name their source order instead.
 */
class OrderDraftParty implements ArgumentInterface
{
    public function __construct(
        private readonly QuoteSession $session,
        private readonly CustomerRepositoryInterface $customers,
        private readonly CustomerNameGenerationInterface $names
    ) {
    }

    public function describe(): string
    {
        try {
            if ($this->session->getOrder()->getId()) {
                return '';
            }
            $customerId = (int) $this->session->getCustomerId();
            $customer = $customerId > 0 ? $this->names->getCustomerName($this->customers->getById($customerId)) : '';
            $store = $this->session->getStoreId() ? (string) $this->session->getStore()->getName() : '';
        } catch (Throwable) {
            return '';
        }

        return (string) match (true) {
            $customer !== '' && $store !== '' => __('For %1 in %2', $customer, $store),
            $customer !== '' => __('For %1', $customer),
            $store !== '' => __('For a new customer in %1', $store),
            default => '',
        };
    }
}
