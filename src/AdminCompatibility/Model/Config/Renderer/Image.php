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
use Magento\Config\Block\System\Config\Form\Field\Image as ImageElement;
use Magento\Framework\Data\Form\Element\AbstractElement;

class Image implements FieldRendererInterface
{
    public function __construct(private readonly UrlInterface $url)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $base = $element->getFieldConfig()['base_url'] ?? [];
        $value = $field['value'];
        if (!$element instanceof ImageElement || $field['validation']
            || ($value !== null && !is_scalar($value)) || !isset($base['value'])
        ) {
            return null;
        }

        $field['controlBlock'] = 'image';
        $field['imageUrl'] = (string) $value === '' ? ''
            : $this->url->getBaseUrl(['_type' => ($base['type'] ?? '') ?: UrlInterface::URL_TYPE_LINK])
                . $base['value'] . '/' . $value;

        return $field;
    }
}
