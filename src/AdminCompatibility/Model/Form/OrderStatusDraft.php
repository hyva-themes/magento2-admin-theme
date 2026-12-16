<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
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
        private readonly DraftStore $drafts,
        private readonly SaveGuard $guard,
        private readonly Session $session,
        private readonly UrlInterface $urls
    ) {
    }

    public function afterExecute(Save|AssignPost $subject, mixed $result): mixed
    {
        $request = $subject->getRequest();
        if (!$result instanceof Redirect || !$this->guard->accepts($request, StatusAction::ADMIN_RESOURCE)) {
            return $result;
        }
        $post = $request->getPostValue();
        if (!is_array($post)) {
            return $result;
        }
        $kind = $subject instanceof AssignPost ? 'assign' : ($request->getParam('is_new') ? 'new' : 'edit');
        $target = $kind === 'edit' ? $request->getUserParam('status') : $this->drafts->flow($request, self::FLOW);
        if (!is_string($target) || $target === '' || ($kind === 'edit' && $target !== $request->getParam('status'))) {
            return $result;
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        $slot = $this->slot($kind, $target);
        if (preg_match('~/sales/order_status/index(?:/|$)~i', $path)) {
            $slot->clear();
            return $result;
        }
        if (!preg_match('~/sales/order_status/' . $kind . '(?:/|$)~i', $path)
            || !$slot->verifies(self::PROOF, $request->getQueryValue(self::PROOF))
        ) {
            return $result;
        }
        $values = $kind === 'assign' ? $this->assignmentValues($post) : $this->stockValues($kind);
        if ($values === null) {
            return $result;
        }
        $slot->save($values);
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
        $target = $params['status'] ?? $this->drafts->flow($request, self::FLOW) ?? $this->drafts->newFlow();
        $query = $kind === 'edit' ? [] : [self::FLOW => $target];
        $slot = $this->slot($kind, $target);
        $editor['action'] = $this->urls->getUrl(self::ROUTE . $save, $params + [
            '_query' => $query + [self::PROOF => $slot->sign(self::PROOF)],
        ]);
        $draft = $slot->discardIfRequested($request, self::DISCARD) ? [] : $slot->values();
        if ($draft) {
            $query[self::DISCARD] = $slot->discardProof(self::DISCARD);
        }
        $editor['reset'] = $this->urls->getUrl(self::ROUTE . $kind, $params + ['_query' => $query]);
        if (!$draft) {
            return $editor;
        }
        // Values of a refused save: the form starts with unsaved changes.
        $editor['draft'] = true;
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $value = $draft[$field['name'] ?? ''] ?? null;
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

    private function slot(string $kind, string $target): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $kind, hash('sha256', $target));
    }
}
