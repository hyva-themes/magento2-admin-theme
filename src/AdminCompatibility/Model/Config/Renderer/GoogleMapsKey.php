<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\PageBuilder\Controller\Adminhtml\GoogleMaps\ValidateApi;

class GoogleMapsKey implements FieldRendererInterface
{
    public function __construct(
        private readonly UrlInterface $url,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $definition = (array) $element->getOriginalData();
        if (empty($definition['source_field']) || empty($definition['button_label'])) {
            return null;
        }
        $allowed = $this->authorization->isAllowed(ValidateApi::ADMIN_RESOURCE);

        return array_replace($field, [
            'type' => 'action',
            'controlBlock' => 'googleMapsKey',
            'actionLabel' => (string) __($definition['button_label']),
            'widget' => [
                'kind' => 'googleMapsKey',
                'source' => $definition['source_field'],
                'url' => $allowed ? $this->url->getUrl('pagebuilder/googlemaps/validateapi') : '',
                'valid' => (string) __($definition['valid_label'] ?? 'Key is valid'),
                'invalid' => (string) __($definition['invalid_label'] ?? 'Key is invalid. Try a different key.'),
            ],
        ]);
    }
}
