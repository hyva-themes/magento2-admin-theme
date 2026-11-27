<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\UrlRewrite;

use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\UrlRewrite\Controller\Adminhtml\Url\Rewrite;
use Magento\UrlRewrite\Controller\Adminhtml\Url\Rewrite\Edit;
use Magento\UrlRewrite\Controller\Adminhtml\Url\Rewrite\Save;

class Draft
{
    private const ROUTE = 'adminhtml/url_rewrite/';
    private const FLOW = 'hyva_admin_rewrite_flow';
    private const PROOF = 'hyva_admin_rewrite_draft';
    private const DISCARD = 'hyva_admin_rewrite_discard';
    private const IDS = ['id', 'product', 'category', 'cms_page'];
    private const FIELDS = ['request_path', 'target_path', 'redirect_type', 'store_id', 'description'];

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

    public function prepareFields(Http $request, array $saveParams, callable $prepare): void
    {
        $scope = array_filter(array_map('intval', $saveParams));
        $flow = $this->flow($request, $scope, 'edit');
        if ($flow === null) {
            $prepare();
            return;
        }

        // Theme selection can prepare this form before the Edit controller executes.
        $this->withRewriteData($prepare, $this->values($request, $this->key($scope, $flow)));
    }

    public function prepare(Http $request, array $saveParams, array $form): array
    {
        $scope = array_filter(array_map('intval', $saveParams));
        $flow = $this->flow($request, $scope, 'edit') ?? bin2hex(random_bytes(16));
        $form['action'] = $this->urls->getUrl(self::ROUTE . 'save', $saveParams + $this->proof($scope, $flow, 'save'));
        $draft = $this->data->get($this->key($scope, $flow));
        if (is_array($draft)) {
            $reset = $scope + $this->proof($scope, $flow, 'edit');
            $reset['_query'][self::DISCARD] = $draft['revision'];
            $form['reset'] = $this->urls->getUrl(self::ROUTE . 'edit', $reset);
        }

        return $form;
    }

    public function aroundExecute(Edit|Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || $request->isAjax() || !$this->authorization->isAllowed(Rewrite::ADMIN_RESOURCE)
            || ($scope = $this->scope($request)) === null
        ) {
            return $proceed();
        }
        $editing = $action instanceof Edit;
        $flow = $this->flow($request, $scope, $editing ? 'edit' : 'save');
        if ($flow === null) {
            return $proceed();
        }
        $key = $this->key($scope, $flow);
        if ($editing && $request->isGet()) {
            [$result] = $this->withRewriteData($proceed, $this->values($request, $key));
            return $result;
        }
        if (!$action instanceof Save || !$request->isPost() || !$this->validator->validate($request)
            || ($post = $this->submitted($request)) === null
        ) {
            return $proceed();
        }

        $messages = $this->messages->getMessages();
        $errors = $messages->getCountByType(MessageInterface::TYPE_ERROR);
        $successes = $messages->getCountByType(MessageInterface::TYPE_SUCCESS);
        [$result, $failed] = $this->withRewriteData($proceed);
        if ($messages->getCountByType(MessageInterface::TYPE_SUCCESS) > $successes) {
            $this->data->clear($key);
        } elseif ($action->getResponse()->isRedirect() && $failed === $post
            && $messages->getCountByType(MessageInterface::TYPE_ERROR) > $errors
        ) {
            $this->data->set($key, [
                'revision' => bin2hex(random_bytes(16)),
                'values' => array_intersect_key($post, array_fill_keys(self::FIELDS, true)),
            ]);
            $url = $this->urls->getUrl(self::ROUTE . 'edit', $scope + $this->proof($scope, $flow, 'edit'));
            $action->getResponse()->setRedirect($url, 303);
        } elseif ($failed) {
            $this->session->setUrlRewriteData($failed);
        }

        return $result;
    }

    private function values(Http $request, string $key): ?array
    {
        $draft = $this->data->get($key);
        $discard = $request->getQueryValue(self::DISCARD);
        if (is_array($draft) && is_string($discard) && hash_equals($draft['revision'], $discard)) {
            $this->data->clear($key);
            return null;
        }

        return $draft['values'] ?? null;
    }

    private function withRewriteData(callable $proceed, ?array $values = null): array
    {
        $previous = $this->session->getUrlRewriteData();
        $this->session->setUrlRewriteData($values);
        try {
            $result = $proceed();
            return [$result, $this->session->getUrlRewriteData()];
        } finally {
            $this->session->setUrlRewriteData($previous);
        }
    }

    private function submitted(Http $request): ?array
    {
        $post = $request->getPostValue();
        if (!is_array($post) || !isset($post['request_path'], $post['store_id'])
            || array_diff(array_keys($post), [...self::FIELDS, 'entity_id', 'entity_type', 'form_key'])
        ) {
            return null;
        }
        foreach ($post as $name => $value) {
            if (!is_string($value) || $value !== $request->getParam($name) || strlen($value) > 65535) {
                return null;
            }
        }

        return $post;
    }

    private function scope(Http $request): ?array
    {
        $scope = [];
        foreach (self::IDS as $name) {
            $value = $request->getUserParam($name);
            if ($request->getParam($name) !== $value || $request->getPostValue($name) !== null
                || ($value !== null && (!is_scalar($value) || !preg_match('/\A\d{1,10}\z/', (string) $value)))
            ) {
                return null;
            }
            if ((int) $value) {
                $scope[$name] = (int) $value;
            }
        }

        return $scope;
    }

    private function flow(Http $request, array $scope, string $intent): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);
        $proof = $request->getQueryValue(self::PROOF);

        return is_string($flow) && preg_match('/\A[a-f0-9]{32}\z/', $flow)
            && is_string($proof) && hash_equals($this->sign($scope, $flow, $intent), $proof) ? $flow : null;
    }

    private function proof(array $scope, string $flow, string $intent): array
    {
        return ['_query' => [self::FLOW => $flow, self::PROOF => $this->sign($scope, $flow, $intent)]];
    }

    private function key(array $scope, string $flow): string
    {
        ksort($scope);

        return self::PROOF . '_' . hash('sha256', http_build_query($scope)) . '_' . $flow;
    }

    private function sign(array $scope, string $flow, string $intent): string
    {
        return $this->encryptor->hash($this->key($scope, $flow) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
