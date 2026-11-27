<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;

final class FormAction
{
    public function __construct(
        private readonly UrlInterface $url,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function prepare(
        array $field,
        string $route,
        string $resource,
        string|Phrase $label,
        array $fields,
        array $params = [],
        array $requiredFields = []
    ): array {
        $allowed = $this->authorization->isAllowed($resource);
        return array_replace($field, [
            'type' => 'action',
            'controlBlock' => 'formAction',
            'allowed' => $allowed,
            'canInherit' => false,
            'label' => $label,
            'widget' => $allowed ? [
                'kind' => 'formAction',
                'url' => $this->url->getUrl($route, $params),
                'fields' => $fields,
                'requiredFields' => array_map('strval', $requiredFields),
                'success' => (string) __('Completed.'),
                'failure' => (string) __('The action could not be completed.'),
            ] : [],
        ]);
    }
}
