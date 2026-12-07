<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;

class DocumentFormDraft
{
    private const ADJUSTMENTS = ['shipping_amount', 'adjustment_positive', 'adjustment_negative'];
    private const PACKAGE_FIELDS = [
        'container', 'size', 'weight', 'weight_units', 'customs_value', 'length', 'width', 'height', 'dimension_units',
        'girth', 'girth_dimension_units', 'content_type', 'content_type_other', 'delivery_confirmation',
    ];

    public function __construct(
        private readonly DataPersistorInterface $drafts,
        private readonly ScopeConfigInterface $config,
        private readonly array $additionalAdjustments = []
    ) {
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Document templates and the recovery plugin share this field name.
    public static function formField(string $type): string
    {
        return 'hyva_admin_' . $type . '_form';
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Document URLs, plugins, and templates share this retry parameter name.
    public static function retryParam(string $type): string
    {
        return 'hyva_admin_' . $type . '_retry';
    }

    public function entry(Http $request, string $type): ?array
    {
        $order = $this->id($request->getParam('order_id'));
        $invoice = $request->getParam('invoice_id');
        if (!$order || $request->getParam('creditmemo_id') || $request->getParam('shipment_id')) {
            return null;
        }
        if (in_array($invoice, [null, '', 0, '0'], true)) {
            return ['order_id' => $order];
        }
        $id = $this->id($invoice);

        return $type === 'creditmemo' && $id ? ['order_id' => $order, 'invoice_id' => $id] : null;
    }

    public function remember(
        string $type,
        array $entry,
        array $post,
        array $tracks = [],
        ?string $source = null,
        array $packages = []
    ): string {
        $items = [];
        foreach (is_array($post['items'] ?? null) ? $post['items'] : [] as $id => $item) {
            if (!$this->id($id) || ($type === 'creditmemo' && !is_array($item))) {
                continue;
            }
            $qty = $type === 'creditmemo' ? ($item['qty'] ?? null) : $item;
            if (is_string($qty) && is_numeric($qty) && is_finite((float) $qty) && (float) $qty >= 0) {
                if ($type === 'creditmemo') {
                    $items[$id]['qty'] = $qty;
                } else {
                    $items[$id] = $qty;
                }
            }
            if ($type === 'creditmemo' && ($item['back_to_stock'] ?? null) === '1') {
                $items[$id]['back_to_stock'] = '1';
            }
        }
        $adjustments = [];
        $flags = [];
        foreach (self::ADJUSTMENTS as $name) {
            if (is_string($post[$name] ?? null)) {
                $adjustments[$name] = $post[$name];
            }
        }
        if ($type === 'creditmemo') {
            $controls = $this->controlState($post);
            $flags = $controls['flags'];
            $adjustments += $controls['adjustments'];
        }
        $token = bin2hex(random_bytes(16));
        $capture = $post['capture_case'] ?? null;
        $this->drafts->set($this->key($type, $entry), [
            'token' => $token,
            'items' => $items,
            'adjustments' => $adjustments,
            'flags' => $flags,
            'comment' => is_string($post['comment_text'] ?? null) ? $post['comment_text'] : '',
            'notify' => ($post['comment_customer_notify'] ?? null) === '1',
            'sendEmail' => ($post['send_email'] ?? null) === '1',
            'captureCase' => in_array($capture, ['online', 'offline', 'not_capture'], true) ? $capture : null,
            'createShipment' => ($post['do_shipment'] ?? null) === '1',
            'tracks' => $this->tracks($tracks),
            'sourceCode' => $source,
            'packages' => $this->packages($packages),
        ]);

        return $token;
    }

    /**
     * The credit memo controls other modules add (refund to store credit, reward points) as the form posted them.
     */
    public function controlState(array $post): array
    {
        $flags = [];
        $adjustments = [];
        foreach ((array) $this->config->getValue('admin/hyva_admin/creditmemo_flags') as $name => $enabled) {
            if ($enabled && in_array($post[$name] ?? null, ['0', '1'], true)) {
                $flags[$name] = $post[$name];
            }
        }
        foreach ($this->additionalAdjustments as $name) {
            $value = $post[$name] ?? null;
            if (is_string($value) && is_numeric($value) && is_finite((float) $value) && (float) $value >= 0) {
                $adjustments[$name] = $value;
            }
        }

        return ['flags' => $flags, 'adjustments' => $adjustments];
    }

    public function forRequest(Http $request, string $type): ?array
    {
        $reallocated = $type === 'shipment' && $request->isPost() && !$request->isAjax()
            && $request->getFullActionName() === DocumentCreatePage::SHIPMENT;
        $token = $reallocated ? $request->getPostValue(self::retryParam($type)) : $request->getQuery(self::retryParam($type));
        $entry = $this->entry($request, $type);
        if ((!$request->isGet() && !$reallocated) || !$entry || $request->getParam($type) !== null) {
            return null;
        }
        $draft = $this->get($type, $entry, $token);
        return $draft !== null ? $draft + ['reallocated' => $reallocated] : null;
    }

    public function get(string $type, array $entry, mixed $token): ?array
    {
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/', $token)) {
            return null;
        }
        $draft = $this->drafts->get($this->key($type, $entry));

        return is_array($draft) && is_string($draft['token'] ?? null) && hash_equals($draft['token'], $token)
            ? $draft : null;
    }

    public function clear(string $type, array $entry): void
    {
        $this->drafts->clear($this->key($type, $entry));
    }

    private function tracks(array $tracks): array
    {
        $result = [];
        foreach ($tracks as $track) {
            if (is_array($track) && is_string($track['carrier_code'] ?? null)
                && is_string($track['title'] ?? null) && is_string($track['number'] ?? null)
            ) {
                $result[] = array_intersect_key($track, array_flip(['carrier_code', 'title', 'number']));
            }
        }

        return $result;
    }

    private function packages(array $packages): array
    {
        $result = [];
        foreach ($packages as $package) {
            if (!is_array($package) || !is_array($package['params'] ?? null) || !is_array($package['items'] ?? null)) {
                return [];
            }
            $fields = array_intersect_key($package['params'], array_fill_keys(self::PACKAGE_FIELDS, true));
            if (array_filter($fields, static fn ($field): bool => !is_string($field))) {
                return [];
            }
            $items = [];
            foreach ($package['items'] as $id => $item) {
                if (!is_array($item)) {
                    return [];
                }
                $qty = $item['qty'] ?? null;
                $customs = $item['customs_value'] ?? null;
                if (!$this->id($id) || !$this->packageAmount($qty) || (float) $qty <= 0 || !$this->packageAmount($customs)) {
                    return [];
                }
                $items[$id] = ['qty' => $qty, 'customs_value' => $customs];
            }
            if (!$items) {
                return [];
            }
            $result[] = ['params' => $fields, 'items' => $items];
        }
        return $result;
    }

    private function packageAmount(mixed $value): bool
    {
        return is_string($value) && is_numeric($value) && is_finite((float) $value) && (float) $value >= 0;
    }

    private function key(string $type, array $entry): string
    {
        return self::formField($type) . '_' . implode('_', $entry);
    }

    private function id(mixed $value): int|false
    {
        return is_string($value) || is_int($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
    }
}
