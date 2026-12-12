<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Hyva\AdminCompatibility\Model\Form\TaxRuleDraft;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Backend\Model\Session;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Tax\Api\TaxRuleRepositoryInterface;
use Magento\Tax\Controller\Adminhtml\Rule\Save;

class TaxRuleSaveDraft
{
    public function __construct(
        private readonly TaxRuleDraft $draft,
        private readonly Session $session,
        private readonly TaxRuleRepositoryInterface $rules,
        private readonly SaveGuard $guard
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$this->guard->accepts($request, Save::ADMIN_RESOURCE)) {
            return $proceed();
        }

        $post = $request->getPostValue();
        $id = array_key_exists('tax_calculation_rule_id', $post)
            ? filter_var($post['tax_calculation_rule_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : 0;
        $flow = $id !== false ? $this->draft->signedFlow($request, $id) : null;
        if ($flow === null) {
            return $proceed();
        }

        $previous = $this->session->getRuleData();
        $before = $this->guard->snapshot();
        $result = $proceed();
        if (!$result instanceof Redirect) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        if (!preg_match('~/tax/rule(?:/?$|/(?:index|edit|new)(?:/|$))~i', $path)) {
            return $result;
        }

        if ($this->guard->succeeded($before)) {
            $this->draft->clear($id, $flow);
            return $result;
        }

        $post['calculate_subtotal'] = $request->getParam('calculate_subtotal', 0);
        if ($this->session->getRuleData() !== $post || !$this->guard->failed($before)) {
            return $result;
        }

        if ($id > 0) {
            try {
                $this->rules->get($id);
            } catch (NoSuchEntityException) {
                $this->draft->clear($id, $flow);
                return $result;
            }
        }

        $this->draft->remember($id, $flow, $post);
        $this->session->setRuleData($previous);
        $result->setUrl($this->draft->editUrl($id, $flow));

        return $result;
    }
}
