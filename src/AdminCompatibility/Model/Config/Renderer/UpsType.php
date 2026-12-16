<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\ObjectManagerInterface;
use Magento\Ups\Helper\Config;

class UpsType implements FieldRendererInterface
{
    public function __construct(private readonly ObjectManagerInterface $objects)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if ($field['type'] !== 'select' || !class_exists(Config::class)) {
            return null;
        }

        $ups = $this->objects->get(Config::class);
        $methods = [];
        foreach ($ups->getCode('originShipment') + ['default' => $ups->getCode('method')] as $origin => $codes) {
            foreach ($codes as $code => $name) {
                $methods[$origin][] = ['value' => (string) $code, 'label' => (string) $name];
            }
        }
        $common = ['username', 'password', 'origin_shipment', 'negotiated_active', 'shipper_number',
            'mode_xml', 'include_taxes'];
        $allowed = $form->getForm()->getElement('carriers_ups_allowed_methods')?->getValue();
        $field['widget'] = [
            'kind' => 'upsType',
            'prefix' => 'carriers_ups_',
            'methods' => $methods,
            'selectedMethods' => is_array($allowed) ? array_map('strval', $allowed) : explode(',', (string) $allowed),
            'selectedFreeMethod' => (string) $form->getForm()->getElement('carriers_ups_free_method')?->getValue(),
            'emptyLabel' => (string) __('None'),
            'fields' => [
                'UPS' => ['gateway_url'],
                'UPS_XML' => ['gateway_xml_url', 'tracking_url', 'access_license_number', ...$common],
                'UPS_REST' => ['gateway_rest_url', 'tracking_rest_url', ...$common],
            ],
            'required' => [
                'UPS' => ['gateway_url'],
                'UPS_XML' => ['gateway_xml_url', 'username', 'password', 'access_license_number'],
                'UPS_REST' => ['gateway_rest_url', 'username', 'password'],
            ],
            'hideInactiveXml' => ['username', 'password', 'access_license_number'],
        ];
        return $field;
    }
}
