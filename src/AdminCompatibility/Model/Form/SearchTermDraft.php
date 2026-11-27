<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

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
use Magento\Search\Controller\Adminhtml\Term\Edit;
use Magento\Search\Controller\Adminhtml\Term\Save;

class SearchTermDraft
{
    private const ROUTE = 'search/term/';
    private const FLOW = 'hyva_admin_search_term_flow';
    private const PROOF = 'hyva_admin_search_term_draft';
    private const DISCARD = 'hyva_admin_search_term_discard';
    private const FIELDS = ['query_text', 'store_id', 'num_results', 'popularity', 'redirect', 'display_in_terms'];

    public function __construct(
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

    public function prepare(Http $request, int $id, array $editor): array
    {
        $flow = $this->flow($request, $id, 'edit') ?? bin2hex(random_bytes(16));
        $key = $this->key($id, $flow);
        $editor['action'] = $this->urls->getUrl(self::ROUTE . 'save', $this->parameters($id, $flow, 'save'));
        if (!is_array($draft = $this->data->get($key))) {
            return $editor;
        }

        $proof = $this->sign($id, $flow, self::DISCARD . ':' . $draft['revision']);
        $discard = $request->getQueryValue(self::DISCARD);
        if (is_string($discard) && hash_equals($proof, $discard)) {
            $this->data->clear($key);
            return $editor;
        }

        if ($editor['reset']) {
            $reset = $this->parameters($id, $flow, 'edit');
            $reset['_query'][self::DISCARD] = $proof;
            $editor['reset'] = $this->urls->getUrl(self::ROUTE . 'edit', $reset);
        }
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $this->restore($field, $draft['values']);
            }
            unset($field);
        }
        unset($group);

        return $editor;
    }

    public function aroundExecute(Edit|Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || $request->isAjax() || !$this->authorization->isAllowed('Magento_Search::search')
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), [1, '1'], true)
        ) {
            return $proceed();
        }
        $editing = $action instanceof Edit;
        $rawId = $editing ? $request->getParam('id') : $request->getPostValue('query_id');
        $id = $rawId === null ? 0 : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || ($flow = $this->flow($request, $id, $editing ? 'edit' : 'save')) === null) {
            return $proceed();
        }
        if (!$editing && (!$request->isPost() || !$this->validator->validate($request) || ($post = $this->submitted($request)) === null)) {
            return $proceed();
        }

        $previous = $this->session->getPageData();
        $messages = $this->messages->getMessages();
        $errors = $messages->getCountByType(MessageInterface::TYPE_ERROR);
        $successes = $messages->getCountByType(MessageInterface::TYPE_SUCCESS);
        $this->session->unsPageData();
        try {
            $result = $proceed();
            $failed = $this->session->getPageData();
        } finally {
            $this->session->setPageData($previous);
        }
        if ($editing) {
            return $result;
        }

        $key = $this->key($id, $flow);
        if ($messages->getCountByType(MessageInterface::TYPE_SUCCESS) > $successes) {
            $this->data->clear($key);
        } elseif ($result instanceof Redirect && $failed === $post && $messages->getCountByType(MessageInterface::TYPE_ERROR) > $errors) {
            $this->data->set($key, [
                'revision' => bin2hex(random_bytes(16)),
                'values' => array_intersect_key($post, array_fill_keys(self::FIELDS, true)),
            ]);
            $result->setUrl($this->urls->getUrl(self::ROUTE . 'edit', $this->parameters($id, $flow, 'edit')));
        } elseif ($failed) {
            $this->session->setPageData($failed);
        }

        return $result;
    }

    private function submitted(Http $request): ?array
    {
        $post = $request->getPostValue();
        if (!is_array($post) || !isset($post['query_text'], $post['store_id'])
            || array_diff(array_keys($post), [...self::FIELDS, 'query_id', 'form_key'])
        ) {
            return null;
        }
        foreach ($post as $name => $value) {
            if (!is_string($value) || $value !== $request->getParam($name) || strlen($value) > 4096) {
                return null;
            }
        }

        return $post;
    }

    private function restore(array &$field, array $values): void
    {
        $name = $field['name'];
        if ($field['disabled'] || !isset($values[$name])) {
            return;
        }
        $value = $values[$name];
        if ($field['type'] === 'text') {
            $field['value'] = $value;
        } elseif ($field['type'] === 'select') {
            foreach (PickerConfig::optionGroups($field['options']) as $options) {
                foreach ($options as $option) {
                    if (!$option['disabled'] && (string) $option['value'] === $value) {
                        $field['value'] = $value;
                        return;
                    }
                }
            }
            $field['notice'] = trim($field['notice'] . ' ' . __('The submitted option is no longer available.'));
        }
    }

    private function flow(Http $request, int $id, string $intent): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);
        $proof = $request->getQueryValue(self::PROOF);

        return is_string($flow) && preg_match('/\A[a-f0-9]{32}\z/', $flow)
            && is_string($proof) && hash_equals($this->sign($id, $flow, $intent), $proof) ? $flow : null;
    }

    private function parameters(int $id, string $flow, string $intent): array
    {
        return ['_query' => [self::FLOW => $flow, self::PROOF => $this->sign($id, $flow, $intent)]]
            + ($id && $intent === 'edit' ? ['id' => $id] : []);
    }

    private function key(int $id, string $flow): string
    {
        return self::PROOF . '_' . $id . '_' . $flow;
    }

    private function sign(int $id, string $flow, string $intent): string
    {
        return $this->encryptor->hash($this->key($id, $flow) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
