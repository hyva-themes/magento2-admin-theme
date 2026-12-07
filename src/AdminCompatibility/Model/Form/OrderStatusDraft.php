<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\RedirectTarget;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Sales\Controller\Adminhtml\Order\Status as StatusAction;
use Magento\Sales\Controller\Adminhtml\Order\Status\AssignPost;
use Magento\Sales\Controller\Adminhtml\Order\Status\Save;

class OrderStatusDraft
{
    private const PROOF = 'hyva_admin_status_draft';
    private const FLOW = 'hyva_admin_status_flow';
    private const DISCARD = 'hyva_admin_status_discard';
    private const ROUTE = 'sales/order_status/';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly AuthSession $auth,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly Validator $validator,
        private readonly EncryptorInterface $encryptor,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls
    ) {
    }

    public function afterExecute(Save|AssignPost $subject, mixed $result): mixed
    {
        $request = $subject->getRequest();
        if (!$result instanceof Redirect || !$request instanceof Http || !$request->isPost()) {
            return $result;
        }
        $post = $request->getPostValue();
        if (!is_array($post)) {
            return $result;
        }
        $kind = $subject instanceof AssignPost ? 'assign' : ($request->getParam('is_new') ? 'new' : 'edit');
        $target = $kind === 'edit' ? $request->getUserParam('status') : $this->flow($request);
        if (!is_string($target) || $target === '' || ($kind === 'edit' && $target !== $request->getParam('status'))
            || !is_string($post['form_key'] ?? null) || $post['form_key'] !== $request->getParam('form_key')
            || !$this->authorization->isAllowed(StatusAction::ADMIN_RESOURCE) || !$this->validator->validate($request)
        ) {
            return $result;
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        $key = $this->key($kind, $target);
        if (preg_match('~/sales/order_status/index(?:/|$)~i', $path)) {
            $this->data->clear($key);
            return $result;
        }
        $proof = $request->getQueryValue(self::PROOF);
        if (!preg_match('~/sales/order_status/' . $kind . '(?:/|$)~i', $path)
            || !is_string($proof) || !hash_equals($this->sign($kind, $target, self::PROOF), $proof)
        ) {
            return $result;
        }
        $values = $kind === 'assign' ? $this->assignmentValues($post) : $this->stockValues($kind);
        if ($values === null) {
            return $result;
        }
        $this->data->set($key, ['revision' => bin2hex(random_bytes(16)), 'fields' => $values]);
        if ($kind !== 'assign') {
            $this->session->unsFormData();
        }
        if ($kind !== 'edit') {
            $result->setPath(self::ROUTE . $kind, ['_query' => [self::FLOW => $target]]);
        }

        return $result;
    }

    public function restore(Http $request, string $kind, string $save, array $params, array $editor): array
    {
        $target = $params['status'] ?? $this->flow($request) ?? bin2hex(random_bytes(16));
        $query = $kind === 'edit' ? [] : [self::FLOW => $target];
        $key = $this->key($kind, $target);
        $draft = $this->data->get($key);
        $editor['action'] = $this->urls->getUrl(self::ROUTE . $save, $params + [
            '_query' => $query + [self::PROOF => $this->sign($kind, $target, self::PROOF)],
        ]);
        if (is_array($draft)) {
            $discard = $request->getQueryValue(self::DISCARD);
            $proof = $this->sign($kind, $target, self::DISCARD . ':' . $draft['revision']);
            if (is_string($discard) && hash_equals($proof, $discard)) {
                $this->data->clear($key);
                $draft = null;
            } else {
                $query[self::DISCARD] = $proof;
            }
        }
        $editor['reset'] = $this->urls->getUrl(self::ROUTE . $kind, $params + ['_query' => $query]);
        if (!$draft) {
            return $editor;
        }
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $value = $draft['fields'][$field['name'] ?? ''] ?? null;
                if ($value === null || $field['disabled']) {
                    continue;
                }
                if ($field['type'] === 'text'
                    || ($field['type'] === 'checkbox' && in_array($value, array_map('strval', $field['valueMap']), true))
                    || ($field['type'] === 'select' && $this->hasOption($field['options'], $value))
                ) {
                    $field['value'] = $value;
                }
            }
            unset($field);
        }
        unset($group);

        return $editor;
    }

    private function stockValues(string $kind): ?array
    {
        $stock = $this->session->getFormData();
        if (!is_array($stock) || !is_string($stock['label'] ?? null)
            || ($kind === 'new') !== (($stock['is_new'] ?? null) === '1')
        ) {
            return null;
        }
        $fields = ['label' => $stock['label']];
        if ($kind === 'new' && is_string($stock['status'] ?? null)) {
            $fields['status'] = $stock['status'];
        }
        $storeLabels = $stock['store_labels'] ?? null;
        foreach (is_array($storeLabels) ? $storeLabels : [] as $store => $label) {
            if (is_int($store) && is_string($label)) {
                $fields['store_labels[' . $store . ']'] = $label;
            }
        }

        return $fields;
    }

    private function assignmentValues(array $post): array
    {
        return array_filter(array_intersect_key($post, ['status' => true, 'state' => true]), 'is_string') + [
            'is_default' => ($post['is_default'] ?? null) === '1' ? '1' : '',
            'visible_on_front' => ($post['visible_on_front'] ?? null) === '1' ? '1' : '',
        ];
    }

    private function hasOption(array $options, string $value): bool
    {
        foreach (PickerConfig::optionGroups($options) as $group) {
            foreach ($group as $option) {
                if (!$option['disabled'] && (string) $option['value'] === $value) {
                    return true;
                }
            }
        }

        return false;
    }

    private function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[0-9a-f]{32}\z/', $flow) ? $flow : null;
    }

    private function key(string $kind, string $target): string
    {
        return self::PROOF . '_' . (int) $this->auth->getUser()?->getId() . '_' . $kind . '_' . hash('sha256', $target);
    }

    private function sign(string $kind, string $target, string $intent): string
    {
        return $this->encryptor->hash($this->key($kind, $target) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
