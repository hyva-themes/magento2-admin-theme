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
use Magento\Security\Block\Config\Backend\Session\SessionSize as MagentoSessionSize;

class SessionSize implements FieldRendererInterface
{
    private const RECOMMENDED_BYTES = 256000;

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        $data = $element->getOriginalData();
        $path = $data['modal_content_body_path'] ?? null;
        $title = $data['modal_title_text'] ?? null;
        if (!$renderer instanceof MagentoSessionSize || $field['type'] !== 'text'
            || !is_string($path) || !is_string($title)
        ) {
            return null;
        }
        $message = $renderer->fetchView($renderer->getTemplateFile($path));
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
        $message = html_entity_decode(strip_tags($message), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return array_replace($field, [
            'controlBlock' => 'sessionSize',
            'widget' => ['kind' => 'sessionSize', 'minimum' => self::RECOMMENDED_BYTES],
            'confirmation' => [
                'title' => __($title),
                'message' => preg_replace('/\s+/', ' ', trim($message)),
            ],
        ]);
    }
}
