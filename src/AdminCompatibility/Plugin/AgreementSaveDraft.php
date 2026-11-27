<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\AgreementDraft;
use Magento\Backend\Model\Session;
use Magento\CheckoutAgreements\Controller\Adminhtml\Agreement\Save;
use Magento\CheckoutAgreements\Model\AgreementFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;

class AgreementSaveDraft
{
    public function __construct(
        private readonly AgreementDraft $draft,
        private readonly Session $session,
        private readonly AgreementFactory $agreements,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        $response = $action->getResponse();
        if (!$request instanceof Http || !$request->isPost() || !$response instanceof HttpInterface
            || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE) || !$this->formKey->validate($request)
            || $request->getPostValue('form_key') !== $request->getParam('form_key')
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
        $before = $this->messages->getMessages()->getItems();
        $result = $proceed();
        $location = $response->getHeader('Location');
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = $location ? (string) parse_url($location->getFieldValue(), PHP_URL_PATH) : '';
        if ($response->getHttpResponseCode() !== 302
            || !preg_match('~/checkout/agreement(?:/?$|/(?:index|edit|new)(?:/|$))~i', $path)
        ) {
            return $result;
        }

        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($id, $flow);
        } elseif ($this->session->getAgreementData() === $post && $this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)
            && (!$id || (int) $this->agreements->create()->load($id)->getId() === $id)
        ) {
            $this->draft->remember($id, $flow, $post);
            $this->session->setAgreementData($previous);
            $response->setRedirect($this->draft->editUrl($id, $flow));
        }

        return $result;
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
