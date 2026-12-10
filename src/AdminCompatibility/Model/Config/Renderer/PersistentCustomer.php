<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Config\RendererRegistry;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\PersistentHistory\Block\Adminhtml\System\Config\Customer;

/**
 * Persistent customer group and segmentation: Magento locks the field at Yes while the persistent shopping cart is
 * enabled, and its backend model then ignores the value.
 */
class PersistentCustomer implements FieldRendererInterface
{
    public function __construct(private readonly RendererRegistry $renderers)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $configuration = (array) $element->getFieldConfig();
        unset($configuration['frontend_model']);
        $standard = $element->getRenderer() instanceof Customer ? $this->renderers->resolve($configuration) : null;
        $prefix = substr($field['id'], 0, -strlen((string) ($configuration['id'] ?? '')));
        $sources = [$prefix . 'enabled', $prefix . 'shopping_cart'];
        if ($standard === null || $field['type'] !== 'select' || !str_ends_with($field['id'], '_customer')
            || count(array_filter($sources, static fn (string $id): bool => (bool) $form->getForm()->getElement($id))) !== 2
        ) {
            return null;
        }

        $field['widget'] = [
            'kind' => 'lockedValue',
            'value' => '1',
            'when' => array_map(static fn (string $id): array => ['id' => $id, 'values' => ['1']], $sources),
        ];

        return $standard->translate($element, $form, $field);
    }
}
