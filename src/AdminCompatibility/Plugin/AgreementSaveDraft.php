<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Hyva\AdminCompatibility\Model\Form\AgreementDraft;
use Magento\Backend\Model\Session;
use Magento\CheckoutAgreements\Controller\Adminhtml\Agreement\Save;
use Magento\CheckoutAgreements\Model\Agreement;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\ObjectManagerInterface;

class AgreementSaveDraft
{
    public function __construct(
        private readonly AgreementDraft $draft,
        private readonly Session $session,
        private readonly ObjectManagerInterface $objects,
        private readonly SaveGuard $guard
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        $response = $action->getResponse();
        if (!$this->guard->accepts($request, Save::ADMIN_RESOURCE) || !$response instanceof HttpInterface
        ) {
            return $proceed();
        }

        $post = $request->getPostValue();
        $id = array_key_exists('agreement_id', $post)
            ? filter_var($post['agreement_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0;
        $flow = $id === false ? null : $this->draft->signedFlow($request, $id);
        if ($flow === null) {
            return $proceed();
        }

        $previous = $this->session->getAgreementData();
        $before = $this->guard->snapshot();
        $result = $proceed();
        $location = $response->getHeader('Location');
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = $location ? (string) parse_url($location->getFieldValue(), PHP_URL_PATH) : '';
        if ($response->getHttpResponseCode() !== 302
            || !preg_match('~/checkout/agreement(?:/?$|/(?:index|edit|new)(?:/|$))~i', $path)
        ) {
            return $result;
        }

        if ($this->guard->succeeded($before)) {
            $this->draft->clear($id, $flow);
        } elseif ($this->session->getAgreementData() === $post && $this->guard->failed($before)
            && (!$id || (int) $this->objects->create(Agreement::class)->load($id)->getId() === $id)
        ) {
            $this->draft->remember($id, $flow, $post);
            $this->session->setAgreementData($previous);
            $response->setRedirect($this->draft->editUrl($id, $flow));
        }

        return $result;
    }
}
