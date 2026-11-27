<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\CartPriceRule\CouponDraft;
use Hyva\AdminCompatibility\Model\CartPriceRule\FormDraft;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\SalesRule\Controller\Adminhtml\Promo\Quote;
use Magento\SalesRule\Controller\Adminhtml\Promo\Quote\Edit;
use Magento\SalesRule\Controller\Adminhtml\Promo\Quote\Save;

class CartPriceRuleDraft
{
    private const STOCK_KEY = 'sale_rule';

    public function __construct(
        private readonly FormDraft $draft,
        private readonly CouponDraft $coupons,
        private readonly Session $session,
        private readonly DataPersistorInterface $data,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages
    ) {
    }

    public function aroundExecute(Edit|Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || $request->isAjax() || !$this->authorization->isAllowed(Quote::ADMIN_RESOURCE)
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
        ) {
            return $proceed();
        }
        $editing = $action instanceof Edit;
        $raw = $editing ? $request->getParam('id') : $request->getPostValue('rule_id');
        $id = $raw === null ? 0 : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return $proceed();
        }
        if ($editing) {
            return $request->isGet() && $this->draft->flow($request, $id, 'edit') !== null
                ? $this->withoutStockDraft($proceed) : $proceed();
        }
        $back = $request->getUserParam('back');
        $post = $request->getPostValue();
        if (!$request->isPost() || !$this->formKey->validate($request) || $request->getParam('rule_id') !== $raw
            || !in_array($back, [null, 'edit'], true) || $request->getParam('back') !== $back
            || !is_array($post) || !is_string($post['name'] ?? null)
            || !is_array($post['rule']['conditions'] ?? null) || !is_array($post['rule']['actions'] ?? null)
            || ($flow = $this->draft->flow($request, $id, $back === 'edit' ? 'continue' : 'save')) === null
        ) {
            return $proceed();
        }

        return $this->save($action, $proceed, $id, $flow, $post);
    }

    private function save(Save $action, callable $proceed, int $id, string $flow, array $post): mixed
    {
        $before = $this->messages->getMessages()->getItems();
        [$result, $attempt, $failed, $persisted] = $this->withoutStockDraft(function () use ($proceed, $id, $post): array {
            return $this->coupons->isolate(function () use ($proceed, $id, $post): array {
                $result = $proceed();
                $failed = $this->session->getPageData();
                $persisted = $this->data->get(self::STOCK_KEY);
                $attempt = is_array($failed) && $persisted === $failed
                    && (int) ($failed['rule_id'] ?? 0) === $id && ($failed['name'] ?? null) === $post['name']
                    && ($failed['rule'] ?? null) === $post['rule'] ? $failed : $this->coupons->restore($id, $failed);

                return [$result, $attempt, $failed, $persisted];
            });
        });

        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($id, $flow);
        } elseif ($attempt !== null && $this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)
            && $this->returnsToEditor($action, $id)
        ) {
            $this->draft->remember($id, $flow, $attempt);
            $action->getResponse()->setRedirect($this->draft->editUrl($id, $flow));
        } else {
            if ($failed) {
                $this->session->setPageData($failed);
            }
            if ($persisted !== null) {
                $this->data->set(self::STOCK_KEY, $persisted);
            }
        }

        return $result;
    }

    private function withoutStockDraft(callable $work): mixed
    {
        $pageData = $this->session->getPageData();
        $persisted = $this->data->get(self::STOCK_KEY);
        $this->session->unsPageData();
        $this->data->clear(self::STOCK_KEY);
        try {
            return $work();
        } finally {
            $this->session->setPageData($pageData);
            if ($persisted === null) {
                $this->data->clear(self::STOCK_KEY);
            } else {
                $this->data->set(self::STOCK_KEY, $persisted);
            }
        }
    }

    private function returnsToEditor(Save $action, int $id): bool
    {
        $location = $action->getResponse()->getHeader('Location');
        if (!$location) {
            return false;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = parse_url($location->getFieldValue(), PHP_URL_PATH);
        $edit = $action->getUrl('sales_rule/promo_quote/edit', $id ? ['id' => $id] : []);
        $new = $action->getUrl('sales_rule/promo_quote/new');

        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        return $path === parse_url($edit, PHP_URL_PATH) || (!$id && $path === parse_url($new, PHP_URL_PATH));
    }

    private function hasNewMessage(string $type, array $before): bool
    {
        foreach ($this->messages->getMessages()->getItemsByType($type) as $message) {
            if (!in_array($message, $before, true)) {
                return true;
            }
        }

        return false;
    }
}
