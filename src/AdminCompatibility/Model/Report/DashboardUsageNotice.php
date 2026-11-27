<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Report;

use Magento\AdminAnalytics\Controller\Adminhtml\Config\DisableAdminUsage;
use Magento\AdminAnalytics\Controller\Adminhtml\Config\EnableAdminUsage;
use Magento\AdminAnalytics\Ui\DataProvider\AdminUsageNotificationDataProvider;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Form;

class DashboardUsageNotice
{
    public const COMPONENT = 'admin_usage_notification';

    public function __construct(
        private readonly UiComponentFactory $components,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls
    ) {
    }

    public function prepare(): ?array
    {
        if (!$this->authorization->isAllowed(DisableAdminUsage::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed(EnableAdminUsage::ADMIN_RESOURCE)
        ) {
            return null;
        }

        $form = $this->components->create(self::COMPONENT);
        $provider = $form->getContext()->getDataProvider();
        $children = $form->getChildComponents();
        $modal = $children['notification_modal_1'] ?? null;
        $fieldset = $modal?->getChildComponents()['notification_fieldset'] ?? null;
        $text = $fieldset?->getChildComponents()['notification_text'] ?? null;
        $config = $modal?->getData('config') ?? [];
        $options = $config['options'] ?? [];
        if (!$form instanceof Form || !$provider instanceof AdminUsageNotificationDataProvider
            || count($children) !== 2 || !isset($children[self::COMPONENT . '_data_source'])
            || array_keys($modal?->getChildComponents() ?? []) !== ['notification_fieldset']
            || array_keys($fieldset?->getChildComponents() ?? []) !== ['notification_text']
            || $text->getChildComponents()
            || ($config['component'] ?? null) !== 'Magento_AdminAnalytics/js/modal/component'
            || ($config['state'] ?? null) !== true || ($options['autoOpen'] ?? null) !== true
            || ($options['type'] ?? null) !== 'popup' || ($options['clickableOverlay'] ?? null) !== false
            || ($text->getData('config')['template'] ?? null) !== 'ui/form/components/complex'
        ) {
            return null;
        }

        $title = $options['title'] ?? null;
        $message = $text->getData('config')['text'] ?? null;
        $buttons = $options['buttons'] ?? [];
        if (!$this->hasText($title) || !$this->hasText($message) || !is_array($buttons)
            || array_column($buttons, 'actions') !== [['disableAdminUsage'], ['enableAdminUsage']]
            || !$this->hasText($buttons[0]['text'] ?? null) || !$this->hasText($buttons[1]['text'] ?? null)
        ) {
            return null;
        }

        $actions = $provider->getConfigData()['data'] ?? [];
        if (($actions['disableLogAction'] ?? null) !== $this->urls->getUrl('adminAnalytics/config/disableAdminUsage')
            || ($actions['enableLogAction'] ?? null) !== $this->urls->getUrl('adminAnalytics/config/enableAdminUsage')
        ) {
            return null;
        }

        return [
            'title' => $title,
            'message' => $message,
            'decline' => ['label' => $buttons[0]['text'], 'url' => $actions['disableLogAction']],
            'allow' => ['label' => $buttons[1]['text'], 'url' => $actions['enableLogAction']],
        ];
    }

    private function hasText(mixed $value): bool
    {
        return (is_string($value) || $value instanceof \Stringable) && trim((string) $value) !== '';
    }
}
