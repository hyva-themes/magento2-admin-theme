<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class PreparedDisplayList implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        if (!$renderer instanceof Field || $element->getType() !== 'note' || $field['validation']) {
            return null;
        }

        $note = clone $element;
        $note->setCanUseWebsiteValue(false)->setCanUseDefaultValue(false)->setCanRestoreToDefault(false);
        $document = new DOMDocument();
        if (!$document->loadHTML(
            '<meta charset="UTF-8"><table>' . $renderer->render($note) . '</table>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        )) {
            return null;
        }
        $xpath = new DOMXPath($document);
        $rows = $xpath->query('/html/body/table/tr');
        $cells = $xpath->query('/html/body/table/tr/td');
        if ($rows->length !== 1 || $cells->length !== 3 || $xpath->query('/html/body/*')->length !== 1) {
            return null;
        }
        $value = $cells->item(1);
        $hint = $cells->item(2);
        if ($value->getAttribute('class') !== 'value' || $value->childElementCount !== 1
            || $hint->childElementCount || trim($hint->textContent) !== ''
        ) {
            return null;
        }
        $list = $value->firstElementChild;
        if ($list->tagName !== 'ul' || trim($value->textContent) !== trim($list->textContent)) {
            return null;
        }
        foreach ($list->attributes as $attribute) {
            if (!in_array($attribute->name, ['class', 'style'], true)) {
                return null;
            }
        }

        $items = [];
        foreach ($list->childNodes as $item) {
            if (!$item instanceof DOMElement && trim($item->textContent) === '') {
                continue;
            }
            if (!$item instanceof DOMElement || $item->tagName !== 'li' || $item->childElementCount || $item->hasAttributes()) {
                return null;
            }
            $items[] = $item->textContent;
        }

        return array_replace($field, [
            'type' => 'display',
            'controlBlock' => 'displayValue',
            'scopeLabel' => '',
            'canInherit' => false,
            'items' => $items,
        ]);
    }
}
