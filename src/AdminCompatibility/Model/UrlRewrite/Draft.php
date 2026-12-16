<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\UrlRewrite;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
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
        private readonly DraftStore $drafts,
        private readonly SaveGuard $guard,
        private readonly Session $session,
        private readonly UrlInterface $urls,
        private readonly AuthorizationInterface $authorization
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
        $this->withRewriteData($prepare, $this->values($request, $this->slot($scope, $flow)));
    }

    public function prepare(Http $request, array $saveParams, array $form): array
    {
        $scope = array_filter(array_map('intval', $saveParams));
        $flow = $this->flow($request, $scope, 'edit') ?? $this->drafts->newFlow();
        $form['action'] = $this->urls->getUrl(self::ROUTE . 'save', $saveParams + $this->proof($scope, $flow, 'save'));
        $discard = $this->slot($scope, $flow)->discardProof(self::DISCARD);
        if ($discard !== null) {
            $reset = $scope + $this->proof($scope, $flow, 'edit');
            $reset['_query'][self::DISCARD] = $discard;
            $form['reset'] = $this->urls->getUrl(self::ROUTE . 'edit', $reset);
            // Values of a refused save: the form starts with unsaved changes.
            $form['draft'] = true;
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
        $slot = $this->slot($scope, $flow);
        if ($editing && $request->isGet()) {
            [$result] = $this->withRewriteData($proceed, $this->values($request, $slot));
            return $result;
        }
        if (!$action instanceof Save || !$this->guard->accepts($request, Rewrite::ADMIN_RESOURCE)
            || ($post = $this->submitted($request)) === null
        ) {
            return $proceed();
        }

        $before = $this->guard->snapshot();
        [$result, $failed] = $this->withRewriteData($proceed);
        if ($this->guard->succeeded($before)) {
            $slot->clear();
        } elseif ($action->getResponse()->isRedirect() && $failed === $post && $this->guard->failed($before)) {
            $slot->save(array_intersect_key($post, array_fill_keys(self::FIELDS, true)));
            $url = $this->urls->getUrl(self::ROUTE . 'edit', $scope + $this->proof($scope, $flow, 'edit'));
            $action->getResponse()->setRedirect($url, 303);
        } elseif ($failed) {
            $this->session->setUrlRewriteData($failed);
        }

        return $result;
    }

    private function values(Http $request, DraftSlot $slot): ?array
    {
        return $slot->discardIfRequested($request, self::DISCARD) ? null : $slot->entry()['values'] ?? null;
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
        return $this->drafts->signedFlow($request, self::FLOW, self::PROOF, $intent, self::PROOF, $this->scopeHash($scope));
    }

    private function proof(array $scope, string $flow, string $intent): array
    {
        return ['_query' => [self::FLOW => $flow, self::PROOF => $this->slot($scope, $flow)->sign($intent)]];
    }

    private function slot(array $scope, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $this->scopeHash($scope), $flow);
    }

    private function scopeHash(array $scope): string
    {
        ksort($scope);

        return hash('sha256', http_build_query($scope));
    }
}
