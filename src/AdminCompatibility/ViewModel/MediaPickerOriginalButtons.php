<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Psr\Log\LoggerInterface;

/**
 * Buttons that modules add to Magento's media gallery picker listing and that only an original Magento page offers,
 * such as "Search Adobe Stock". The native picker links to that page in a new tab, so the edited form stays open.
 */
class MediaPickerOriginalButtons implements ArgumentInterface
{
    /**
     * @param array $buttons name => ['provider' => button provider class, 'route' => admin route, 'query' => array,
     *        'aclResource' => resource the page requires]
     */
    public function __construct(
        private readonly ButtonProviderFactory $buttonProviders,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger,
        private readonly array $buttons = []
    ) {
    }

    /**
     * The buttons Magento would show (the provider returns data and its ACL resource is allowed).
     *
     * @return array<int, array{name: string, label: string, url: string}>
     */
    public function getButtons(): array
    {
        $buttons = [];
        foreach ($this->buttons as $name => $button) {
            $provider = $button['provider'] ?? null;
            $route = $button['route'] ?? null;
            $resource = $button['aclResource'] ?? null;
            if (!is_string($provider) || !is_string($route) || !class_exists($provider)
                || ($resource !== null && !$this->authorization->isAllowed((string) $resource))
            ) {
                continue;
            }
            try {
                $data = $this->buttonProviders->create($provider)->getButtonData();
            } catch (\Exception $exception) {
                $this->logger->debug('Cannot prepare a media picker button.', ['exception' => $exception]);
                continue;
            }
            $label = (string) ($data['label'] ?? '');
            if (!$data || $label === ''
                || (isset($data['aclResource']) && !$this->authorization->isAllowed($data['aclResource']))
            ) {
                continue;
            }
            $buttons[] = [
                'name' => (string) $name,
                'label' => $label,
                'url' => $this->urls->getUrl($route, ['_query' => (array) ($button['query'] ?? [])]),
            ];
        }

        return $buttons;
    }
}
