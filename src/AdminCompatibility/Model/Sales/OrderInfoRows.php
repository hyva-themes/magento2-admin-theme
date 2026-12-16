<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\AuthorizationInterface;
use Magento\Sales\Block\Adminhtml\Order\View\Info;
use Magento\Sales\Model\Order;

class OrderInfoRows
{
    private const INPUT_TYPES = ['hidden', 'text', 'number', 'email', 'url', 'tel', 'date', 'submit'];
    private const CHILDREN = '* | text()[normalize-space()]';
    private const CONTROLS = './/form | .//input | .//button | .//tr';
    private const ATTRIBUTES = [
        'tr' => ['id'], 'th' => ['id', 'scope'], 'td' => ['id'],
        'label' => ['for'], 'span' => [], 'strong' => [], 'em' => [], 'small' => [],
        'form' => ['method', 'action', 'id'],
        'input' => ['type', 'name', 'value', 'id', 'maxlength', 'required', 'placeholder', 'readonly'],
        'button' => ['type', 'name', 'value', 'id'],
    ];

    public function __construct(
        private readonly PreparedAdminAction $actions,
        private readonly AuthorizationInterface $authorization,
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    public function prepare(Info $info, Order $order): ?array
    {
        $layout = $info->getLayout();
        $info->setOrder($order);
        $rows = [];
        foreach ($layout->getChildNames($info->getNameInLayout()) as $name) {
            $html = trim((string) $layout->renderElement($name));
            if ($html === '') {
                continue;
            }
            $extra = $this->rows($html);
            if ($extra === null) {
                $this->diagnostics->record('sales-block-unsupported', [
                    'block' => $name, 'reason' => 'order-info-row',
                ]);
                return null;
            }
            foreach ($extra as $row) {
                $rows[] = ['block' => $name] + $row;
            }
        }
        return $rows;
    }

    private function table(string $html): ?DOMElement
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $errors = count(libxml_get_errors());
            $parsed = $document->loadHTML(
                '<html><head><meta charset="UTF-8"></head><body><table>' . $html . '</table></body></html>',
                LIBXML_NONET
            );
            if (!$parsed || count(libxml_get_errors()) !== $errors) {
                return null;
            }
        } finally {
            if (!$previous) {
                libxml_clear_errors();
            }
            libxml_use_internal_errors($previous);
        }
        $body = $document->getElementsByTagName('body')->item(0);
        $table = $body?->firstChild;
        if (!$table instanceof DOMElement || $table->tagName !== 'table' || $body->childNodes->length !== 1) {
            return null;
        }
        foreach ($table->getElementsByTagName('*') as $element) {
            $allowed = self::ATTRIBUTES[$element->tagName] ?? null;
            if ($allowed === null) {
                return null;
            }
            foreach ($element->attributes as $attribute) {
                if ($attribute->name !== 'class' && !in_array($attribute->name, $allowed, true)) {
                    return null;
                }
            }
        }

        return $table;
    }

    private function rows(string $html): ?array
    {
        $table = $this->table($html);
        if (!$table) {
            return null;
        }
        $xpath = new DOMXPath($table->ownerDocument);
        $rows = [];
        foreach ($xpath->query(self::CHILDREN, $table) as $row) {
            if ($row->nodeName !== 'tr') {
                return null;
            }
            $cells = $xpath->query(self::CHILDREN, $row);
            $heading = $cells->item(0);
            $value = $cells->item(1);
            if ($cells->length !== 2 || $heading->nodeName !== 'th' || $value->nodeName !== 'td'
                || $xpath->query(self::CONTROLS, $heading)->length
            ) {
                return null;
            }
            $data = ['label' => trim($heading->textContent)];
            if (!$xpath->query(self::CONTROLS, $value)->length) {
                $rows[] = $data + ['value' => trim($value->textContent)];
                continue;
            }
            $content = $xpath->query(self::CHILDREN, $value);
            $form = $content->item(0);
            if ($content->length !== 1 || $form->nodeName !== 'form' || !($post = $this->post($form, $xpath))) {
                return null;
            }
            $for = $xpath->evaluate('string(.//label/@for)', $heading);
            $rows[] = $data + [
                'form' => $post,
                'for' => in_array($for, array_column($post['fields'], 'id'), true) ? $for : '',
            ];
        }
        return $rows;
    }

    private function post(DOMElement $form, DOMXPath $xpath): ?array
    {
        if (strtolower($form->getAttribute('method')) !== 'post') {
            return null;
        }
        $action = $form->getAttribute('action');
        $target = $this->actions->adminTarget($action, 'POST');
        if (!$target || (isset($target['resource']) && !$this->authorization->isAllowed($target['resource']))) {
            return null;
        }
        $fields = [];
        foreach ($xpath->query(self::CHILDREN, $form) as $field) {
            if (!in_array($field->nodeName, ['input', 'button'], true)) {
                return null;
            }
            $button = $field->nodeName === 'button';
            $type = $field->hasAttribute('type')
                ? strtolower($field->getAttribute('type')) : ($button ? 'submit' : 'text');
            if ($button && ($type !== 'submit' || $xpath->query('.//*[not(self::span)]', $field)->length)) {
                return null;
            }
            if (!$button && !in_array($type, self::INPUT_TYPES, true)) {
                return null;
            }
            $attributes = [];
            foreach (self::ATTRIBUTES[$field->tagName] as $name) {
                if ($field->hasAttribute($name)) {
                    $attributes[$name] = $field->getAttribute($name);
                }
            }
            $fields[] = ['type' => $type, 'label' => $button ? trim($field->textContent) : null] + $attributes;
        }
        return $fields ? ['action' => $action, 'id' => $form->getAttribute('id'), 'fields' => $fields] : null;
    }
}
