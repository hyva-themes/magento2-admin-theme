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
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Review\Controller\Adminhtml\Rating\Save;
use Magento\Review\Model\ResourceModel\Rating;
use Magento\Framework\Serialize\Serializer\Serialize;

class RatingDraft
{
    private const ROUTE = 'review/rating/';
    private const PROOF = 'hyva_admin_rating_draft';
    private const FLOW = 'hyva_admin_rating_flow';
    private const DISCARD = 'hyva_admin_rating_discard';

    private bool $tracking = false;
    private bool $saved = false;

    public function __construct(
        private readonly Serialize $serializer,
        private readonly DraftStore $drafts,
        private readonly SaveGuard $guard,
        private readonly Session $session,
        private readonly UrlInterface $urls
    ) {
    }

    public function editFlow(Http $request, int $id): ?string
    {
        return $this->flow($request, $id, 'edit');
    }

    public function prepare(Http $request, int $id, ?string $flow, array $editor): array
    {
        $flow ??= $this->drafts->newFlow();
        $slot = $this->slot($id, $flow);
        $editor['action'] = $this->url($id, $flow, 'save');
        $values = $slot->discardIfRequested($request, self::DISCARD) ? [] : $slot->values();
        if (!$values) {
            return $editor;
        }

        $editor['reset'] = $this->url($id, $flow, 'edit', [self::DISCARD => $slot->discardProof(self::DISCARD)]);
        // Values of a refused save: the form starts with unsaved changes.
        $editor['draft'] = true;
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $this->restore($field, $values);
            }
            unset($field);
        }
        unset($group);

        return $editor;
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$this->guard->accepts($request, Save::ADMIN_RESOURCE) || $request->isAjax()
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
        ) {
            return $proceed();
        }
        $id = filter_var($request->getParam('id', 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($id === false || ($flow = $this->flow($request, $id, 'save')) === null
            || ($values = $this->submitted($request)) === null
        ) {
            return $proceed();
        }

        $before = $this->guard->snapshot();
        $previous = $this->session->getRatingData();
        $this->tracking = true;
        try {
            $result = $proceed();
            $saved = $this->saved;
        } finally {
            $this->tracking = false;
            $this->saved = false;
        }

        $slot = $this->slot($id, $flow);
        if ($saved) {
            $slot->clear();
        } elseif ($result instanceof Redirect && $this->isEditRedirect($result, $id)
            && $this->session->getRatingData() === $request->getPostValue()
            && $this->guard->failed($before)
        ) {
            $slot->save($values);
            $this->session->setRatingData($previous);
            $result->setUrl($this->url($id, $flow, 'edit'));
        }

        return $result;
    }

    public function afterSave(Rating $resource, mixed $result): mixed
    {
        if ($this->tracking) {
            // Magento saves the rating before writing its individual options.
            $this->saved = true;
        }

        return $result;
    }

    private function submitted(Http $request): ?array
    {
        $post = $request->getPostValue();
        if (!is_array($post) || !isset($post['rating_code'], $post['position'], $post['form_key'])
            || array_diff(array_keys($post), ['rating_code', 'rating_codes', 'position', 'stores', 'is_active', 'option_title', 'form_key'])
        ) {
            return null;
        }
        foreach ($post as $name => $value) {
            if ($value !== $request->getParam($name)) {
                return null;
            }
        }
        $title = $post['rating_code'];
        $position = $post['position'];
        $active = $post['is_active'] ?? '';
        $titles = $post['rating_codes'] ?? [];
        $stores = $post['stores'] ?? [];
        $options = $post['option_title'] ?? [];
        if (!is_string($title) || strlen($title) > 4096 || !is_string($position) || strlen($position) > 64
            || !in_array($active, ['', '1'], true) || !is_array($titles) || !is_array($stores) || !is_array($options)
        ) {
            return null;
        }
        foreach ($titles as $store => $label) {
            if ((int) $store < 1 || (string) (int) $store !== (string) $store || !is_string($label) || strlen($label) > 4096) {
                return null;
            }
        }
        foreach ($stores as $store) {
            if (!is_string($store) || !ctype_digit($store)) {
                return null;
            }
        }

        foreach ($options as $key => $code) {
            if (!preg_match('/\A(?:add_)?[1-9][0-9]*\z/', (string) $key) || !is_string($code)) {
                return null;
            }
        }

        $values = [
            'rating_code' => $title,
            'position' => $position,
            'is_active' => $active,
            'rating_codes' => $titles,
            'stores' => $stores,
        ];

        return strlen($this->serializer->serialize($values)) <= 131072 ? $values : null;
    }

    private function restore(array &$field, array $values): void
    {
        if (!empty($field['disabled'])) {
            return;
        }
        $name = $field['name'] ?? '';
        if ($field['type'] === 'text') {
            if (in_array($name, ['rating_code', 'position'], true)) {
                $field['value'] = $values[$name];
            } elseif (preg_match('/\Arating_codes\[([1-9][0-9]*)\]\z/', $name, $store) && isset($values['rating_codes'][$store[1]])) {
                $field['value'] = $values['rating_codes'][$store[1]];
            }
        } elseif ($field['type'] === 'checkbox' && $name === 'is_active') {
            $field['value'] = $values[$name] === '1' ? $field['valueMap']['true'] : '';
        } elseif ($field['type'] === 'multiselect' && $name === 'stores') {
            $allowed = [];
            foreach (PickerConfig::optionGroups($field['options']) as $options) {
                foreach ($options as $option) {
                    if (!$option['disabled']) {
                        $allowed[] = (string) $option['value'];
                    }
                }
            }
            $field['value'] = array_values(array_intersect($values[$name], $allowed));
        }
    }

    private function isEditRedirect(Redirect $result, int $id): bool
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);

        return preg_match('~/review/rating/edit(?:/|$)~', $path)
            && (preg_match('~/id/([0-9]+)(?:/|$)~', $path, $target) ? (int) $target[1] : 0) === $id;
    }

    private function flow(Http $request, int $id, string $action): ?string
    {
        return $this->drafts->signedFlow($request, self::FLOW, self::PROOF, $action, self::PROOF, $id);
    }

    private function url(int $id, string $flow, string $action, array $query = []): string
    {
        return $this->urls->getUrl(self::ROUTE . $action, ($id ? ['id' => $id] : []) + [
            '_query' => [self::FLOW => $flow, self::PROOF => $this->slot($id, $flow)->sign($action)] + $query,
        ]);
    }

    private function slot(int $id, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $id, $flow);
    }
}
