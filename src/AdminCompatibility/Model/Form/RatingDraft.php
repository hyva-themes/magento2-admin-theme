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
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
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
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly Validator $validator,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls,
        private readonly AuthorizationInterface $authorization,
        private readonly ManagerInterface $messages
    ) {
    }

    public function editFlow(Http $request, int $id): ?string
    {
        return $this->flow($request, $id, 'edit');
    }

    public function prepare(Http $request, int $id, ?string $flow, array $editor): array
    {
        $flow ??= bin2hex(random_bytes(16));
        $key = $this->key($id, $flow);
        $editor['action'] = $this->url($id, $flow, 'save');
        if (!is_array($draft = $this->data->get($key))) {
            return $editor;
        }

        $proof = $this->sign($id, $flow, self::DISCARD . ':' . $draft['revision']);
        $discard = $request->getQueryValue(self::DISCARD);
        if (is_string($discard) && hash_equals($proof, $discard)) {
            $this->data->clear($key);
            return $editor;
        }

        $editor['reset'] = $this->url($id, $flow, 'edit', [self::DISCARD => $proof]);
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $this->restore($field, $draft['values']);
            }
            unset($field);
        }
        unset($group);

        return $editor;
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$request->isPost() || $request->isAjax()
            || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE) || !$this->validator->validate($request)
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

        $before = $this->messages->getMessages()->getCountByType(MessageInterface::TYPE_ERROR);
        $previous = $this->session->getRatingData();
        $this->tracking = true;
        try {
            $result = $proceed();
            $saved = $this->saved;
        } finally {
            $this->tracking = false;
            $this->saved = false;
        }

        $key = $this->key($id, $flow);
        if ($saved) {
            $this->data->clear($key);
        } elseif ($result instanceof Redirect && $this->isEditRedirect($result, $id)
            && $this->session->getRatingData() === $request->getPostValue()
            && $this->messages->getMessages()->getCountByType(MessageInterface::TYPE_ERROR) > $before
        ) {
            $this->data->set($key, ['revision' => bin2hex(random_bytes(16)), 'values' => $values]);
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
        $flow = $request->getQueryValue(self::FLOW);
        $proof = $request->getQueryValue(self::PROOF);

        return is_string($flow) && preg_match('/\A[a-f0-9]{32}\z/', $flow)
            && is_string($proof) && hash_equals($this->sign($id, $flow, $action), $proof) ? $flow : null;
    }

    private function url(int $id, string $flow, string $action, array $query = []): string
    {
        return $this->urls->getUrl(self::ROUTE . $action, ($id ? ['id' => $id] : []) + [
            '_query' => [self::FLOW => $flow, self::PROOF => $this->sign($id, $flow, $action)] + $query,
        ]);
    }

    private function key(int $id, string $flow): string
    {
        return self::PROOF . '_' . $id . '_' . $flow;
    }

    private function sign(int $id, string $flow, string $action): string
    {
        return $this->encryptor->hash($this->key($id, $flow) . ':' . $action . ':' . $this->formKey->getFormKey());
    }
}
