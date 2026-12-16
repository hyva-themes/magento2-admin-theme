<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Controller\Adminhtml\Customer\InvalidateToken;
use Magento\Customer\Controller\Adminhtml\Index\Delete;
use Magento\Customer\Controller\Adminhtml\Index\ResetPassword;
use Magento\Customer\Controller\Adminhtml\Locks\Unlock;
use Magento\Customer\Controller\RegistryConstants;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\LoginAsCustomerAdminUi\Controller\Adminhtml\Login\Login;

class FormActions
{
    private const SAVE_EVENTS = ['save' => 'save', 'save_and_continue' => 'saveAndContinueEdit'];
    private const RECORD_ACTIONS = [
        'unlock' => ['customer/locks/unlock', 'customer_id', Unlock::ADMIN_RESOURCE],
        'resetPassword' => ['customer/index/resetPassword', 'customer_id', ResetPassword::ADMIN_RESOURCE],
        'invalidateToken' => ['customer/customer/invalidateToken', 'customer_id', InvalidateToken::ADMIN_RESOURCE],
        'delete' => ['customer/index/delete', 'id', Delete::ADMIN_RESOURCE],
    ];

    public function __construct(
        private readonly ButtonProviderFactory $providers,
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls,
        private readonly Escaper $escaper,
        private readonly Assistance $assistance,
        private readonly array $navigationButtons = []
    ) {
    }

    /**
     * Toolbar buttons modules add that only open another page: name => button provider class.
     */
    public function navigationButtons(): array
    {
        return array_filter(array_map(
            static fn (mixed $button): ?string => is_array($button) && is_string($button['class'] ?? null) ? $button['class'] : null,
            $this->navigationButtons
        ));
    }

    public function prepare(array $buttons, int $id): ?array
    {
        $key = RegistryConstants::CURRENT_CUSTOMER_ID;
        $registered = $this->registry->registry($key);
        if ($registered !== null && (int) $registered !== $id) {
            return null;
        }

        $temporary = $id && $registered === null;
        if ($temporary) {
            $this->registry->register($key, $id);
        }

        try {
            return $this->actions($buttons, $id);
        } finally {
            if ($temporary) {
                $this->registry->unregister($key);
            }
        }
    }

    private function actions(array $buttons, int $id): ?array
    {
        $actions = ['record' => []];
        foreach (self::SAVE_EVENTS as $name => $event) {
            $data = isset($buttons[$name]) ? $this->providers->create($buttons[$name])->getButtonData() : [];
            if (!$data) {
                continue;
            }
            if (empty($data['label']) || isset($data['url']) || isset($data['on_click'])
                || ($data['data_attribute']['mage-init'] ?? null) !== ['button' => ['event' => $event]]
            ) {
                return null;
            }
            $actions[$name] = (string) $data['label'];
        }

        foreach (self::RECORD_ACTIONS as $name => [$route, $identifier, $resource]) {
            if (!$id || !isset($buttons[$name]) || !$this->authorization->isAllowed($resource)) {
                continue;
            }
            $data = $this->providers->create($buttons[$name])->getButtonData();
            if (!$data || (isset($data['aclResource']) && !$this->authorization->isAllowed($data['aclResource']))) {
                continue;
            }
            $action = $this->recordAction($name, $data, $this->urls->getUrl($route, [$identifier => $id]));
            if ($action === null) {
                return null;
            }
            $actions['record'][] = $action;
        }

        foreach ($this->navigationButtons() as $name => $class) {
            if (!$id || ($buttons[$name] ?? null) !== $class) {
                continue;
            }
            $data = $this->providers->create($class)->getButtonData();
            if (!$data) {
                continue;
            }
            $config = $this->navigationButtons[$name];
            $url = $this->urls->getUrl((string) ($config['route'] ?? ''), [(string) ($config['identifier'] ?? 'id') => $id]);
            $action = $this->recordAction($name, $data, $url);
            if ($action === null) {
                return null;
            }
            $actions['record'][] = $action;
        }

        if ($id && isset($buttons['login_as_customer']) && class_exists(Login::class)
            && $this->authorization->isAllowed(Login::ADMIN_RESOURCE)
        ) {
            $button = $this->providers->create($buttons['login_as_customer'])->getButtonData();
            if ($button) {
                $action = $this->assistance->prepare($id, $button);
                if ($action === null) {
                    return null;
                }
                array_unshift($actions['record'], ['label' => $action['label'], 'assistance' => $action]);
            }
        }

        return $actions;
    }

    private function recordAction(string $name, array $data, string $url): ?array
    {
        $label = (string) ($data['label'] ?? '');
        $onclick = $data['on_click'] ?? '';
        if ($label === '') {
            return null;
        }
        $action = ['label' => $label, 'url' => $url];
        if ($name === 'delete') {
            return $onclick === '' && ($data['data_attribute'] ?? null) === ['url' => $url]
                ? $action + ['post' => true, 'message' => __('Are you sure you want to delete this customer?')]
                : null;
        }
        if ($name === 'invalidateToken') {
            $message = __("Are you sure you want to revoke the customer's tokens?");
            $escaped = $this->escaper->escapeJs($this->escaper->escapeHtml($message));
            return $onclick === 'deleteConfirm("' . $escaped . '", "' . $url . '")'
                ? $action + ['message' => $message] : null;
        }

        return $onclick === "location.href = '$url';" ? $action : null;
    }
}
