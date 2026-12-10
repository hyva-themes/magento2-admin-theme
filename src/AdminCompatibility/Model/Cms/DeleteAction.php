<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Controller\Adminhtml\Block\Delete as BlockDelete;
use Magento\Cms\Controller\Adminhtml\Page\Delete as PageDelete;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;

class DeleteAction
{
    public function __construct(
        private readonly ButtonProviderFactory $providers,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $url,
        private readonly Escaper $escaper
    ) {
    }

    public function prepare(?string $provider, string $kind, int $id): ?array
    {
        $resource = $kind === 'page' ? PageDelete::ADMIN_RESOURCE : BlockDelete::ADMIN_RESOURCE;
        if (!$id || !$provider || !$this->authorization->isAllowed($resource)) {
            return [];
        }

        $data = $this->providers->create($provider)->getButtonData();
        if (!$data || (isset($data['aclResource']) && !$this->authorization->isAllowed($data['aclResource']))) {
            return [];
        }

        $label = $data['label'] ?? null;
        // Magento's button provider builds the URL on the current route, which Adobe Commerce serves from adminhtml.
        $url = $this->url->getUrl('*/*/delete', [$kind . '_id' => $id]);
        $message = __('Are you sure you want to do this?');
        $escaped = $this->escaper->escapeJs($this->escaper->escapeHtml($message));
        $action = sprintf('deleteConfirm(\'%s\', \'%s\', {"data": {}})', $escaped, $url);
        if ((!is_string($label) && !$label instanceof Phrase) || (string) $label === ''
            || isset($data['data_attribute']) || isset($data['url']) || !empty($data['disabled'])
            || ($data['on_click'] ?? '') !== $action
        ) {
            return null;
        }

        return ['label' => $label, 'url' => $url, 'message' => $message];
    }
}
