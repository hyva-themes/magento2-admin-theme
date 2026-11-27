<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\AdvancedSearch\Block\Adminhtml\System\Config\TestConnection;
use Magento\AdvancedSearch\Controller\Adminhtml\Search\System\Config\TestConnection as TestAction;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;

class SearchConnection implements FieldRendererInterface
{
    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        if (!$renderer instanceof TestConnection) {
            return null;
        }
        $renderer = clone $renderer;
        $renderer->setTemplate('')->render(clone $element);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode the legacy value emitted by Magento.
        $mapping = json_decode(stripslashes((string) $renderer->getData('field_mapping')), true);
        if (!is_array($mapping) || !$mapping || !$renderer->getData('ajax_url')) {
            return null;
        }

        $allowed = $this->authorization->isAllowed(TestAction::ADMIN_RESOURCE);
        return array_replace($field, [
            'type' => 'action',
            'controlBlock' => 'searchConnection',
            'allowed' => $allowed,
            'canInherit' => false,
            'label' => (string) $renderer->getData('button_label'),
            'widget' => $allowed ? [
                'kind' => 'searchConnection',
                'url' => (string) $renderer->getData('ajax_url'),
                'fields' => $mapping,
                'success' => (string) __('Successful! Test again?'),
                'failure' => (string) __('Connection failed! Test again?'),
            ] : [],
        ]);
    }
}
