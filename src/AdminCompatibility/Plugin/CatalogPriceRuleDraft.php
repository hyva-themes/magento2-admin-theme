<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\CatalogPriceRule\FormDraft;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Session;
use Magento\CatalogRule\Controller\Adminhtml\Promo\Catalog;
use Magento\CatalogRule\Controller\Adminhtml\Promo\Catalog\Edit;
use Magento\CatalogRule\Controller\Adminhtml\Promo\Catalog\Save;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;

class CatalogPriceRuleDraft
{
    private const STOCK_KEY = 'catalog_rule';

    public function __construct(
        private readonly FormDraft $draft,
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
        if (!$request instanceof Http || $request->isAjax() || !$this->authorization->isAllowed(Catalog::ADMIN_RESOURCE)) {
            return $proceed();
        }
        $editing = $action instanceof Edit;
        $raw = $editing ? $request->getParam('id') : $request->getPostValue('rule_id');
        $id = $raw === null || (!$editing && $raw === '') ? 0
            : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return $proceed();
        }
        if ($editing) {
            $context = $this->draft->enter($request, $id);
            return $request->isGet() && $context['owned'] ? $this->withStockDraft($proceed, $context['values']) : $proceed();
        }

        $back = $request->getUserParam('back');
        $post = $request->getPostValue();
        if (!$request->isPost() || !$this->formKey->validate($request) || $request->getParam('rule_id') !== $raw
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
            || !in_array($back, [null, 'edit'], true) || $request->getParam('back') !== $back
            || $request->getParam('auto_apply') !== ($post['auto_apply'] ?? null)
            || !is_array($post) || !is_string($post['name'] ?? null) || !is_array($post['rule']['conditions'] ?? null)
            || ($flow = $this->draft->flow($request, $id, $back === 'edit' ? 'continue' : 'save')) === null
        ) {
            return $proceed();
        }

        return $this->save($action, $proceed, $id, $flow, $post);
    }

    private function save(Save $action, callable $proceed, int $id, string $flow, array $post): mixed
    {
        $before = $this->messages->getMessages()->getItems();
        [$result, $failed, $persisted] = $this->withStockDraft(fn (): array => [
            $proceed(), $this->session->getPageData(), $this->data->get(self::STOCK_KEY),
        ]);
        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($id, $flow);
        } elseif (is_array($failed) && $persisted === $failed && (int) ($failed['rule_id'] ?? 0) === $id
            && ($failed['name'] ?? null) === $post['name']
            && ($failed['rule']['conditions'] ?? $failed['conditions'] ?? null) === $post['rule']['conditions']
            && $this->hasNewMessage(MessageInterface::TYPE_ERROR, $before) && $this->returnsToEditor($action, $id)
        ) {
            $this->draft->remember($id, $flow, $failed);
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

    private function withStockDraft(callable $work, array $values = []): mixed
    {
        $pageData = $this->session->getPageData();
        $persisted = $this->data->get(self::STOCK_KEY);
        $this->session->setPageData($values ?: null);
        if ($values) {
            $this->data->set(self::STOCK_KEY, $values);
        } else {
            $this->data->clear(self::STOCK_KEY);
        }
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
        $edit = $action->getUrl('catalog_rule/promo_catalog/edit', $id ? ['id' => $id] : []);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        return $location && parse_url($location->getFieldValue(), PHP_URL_PATH) === parse_url($edit, PHP_URL_PATH);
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
