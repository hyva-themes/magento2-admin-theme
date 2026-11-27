<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\IntegrationDraft;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Integration\Controller\Adminhtml\Integration\Save;

class IntegrationSave
{
    private const SAVE_REVIEW = 'hyva_admin_integration_save_review';

    public function __construct(
        private readonly IntegrationDraft $drafts,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages,
        private readonly IntegrationCreation $creation
    ) {
    }

    public function aroundExecute(Save $controller, callable $proceed): mixed
    {
        $request = $controller->getRequest();
        if (!$request instanceof Http || !$request->isPost() || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE)
            || !$this->formKey->validate($request)
        ) {
            return $proceed();
        }

        $post = $request->getPostValue();
        $id = $post['id'] ?? null;
        $owner = $id === null ? $this->drafts->flow($request) : $this->drafts->id($id);
        $isReview = $request->isXmlHttpRequest();
        if ($owner === null || $id !== $request->getParam('id')
            || ($post['form_key'] ?? null) !== $request->getParam('form_key')
            || ($isReview && ($post[self::SAVE_REVIEW] ?? null) !== '1')
            || !$this->drafts->matches($request, $owner)
        ) {
            return $proceed();
        }

        if (is_string($owner) && ($created = $this->drafts->created($owner))) {
            $this->reopenCreated($controller, $created, $isReview);
            return null;
        }

        $previous = $this->session->getIntegrationData();
        $messages = $this->messages->getMessages();
        $errors = $messages->getCountByType(MessageInterface::TYPE_ERROR);
        $successes = $messages->getCountByType(MessageInterface::TYPE_SUCCESS);
        try {
            [$result, $created] = is_int($owner) ? [$proceed(), null] : $this->creation->track($proceed);
            $response = $controller->getResponse();
            $json = $isReview ? json_decode($response->getBody(), true) : null;
            $header = $response->getHeader('Location');
            $redirect = $isReview ? ($json['_redirect'] ?? null) : ($header ? $header->getFieldValue() : null);
            $savedId = $this->drafts->id($json['integrationId'] ?? null);
            $success = $isReview ? ($savedId !== null && (!is_int($owner) || $owner === $savedId))
                : ($this->isDestination($redirect, $controller->getUrl('adminhtml/integration/index'))
                    && $messages->getCountByType(MessageInterface::TYPE_SUCCESS) > $successes);
            if ($success) {
                if (is_string($owner) && $created && (!$isReview || $created['id'] === $savedId)) {
                    $this->drafts->bindCreated($owner, $created);
                }
                $this->drafts->complete($owner);
            } elseif ($messages->getCountByType(MessageInterface::TYPE_ERROR) > $errors
                && $this->isDestination($redirect, $this->drafts->editUrl($owner))
            ) {
                $target = $this->recoverTarget($owner, $created);
                $this->drafts->remember($target, $post);
                $this->redirect($controller, $this->drafts->editUrl($target), $json);
            }

            return $result;
        } finally {
            // Magento’s rejected POST can include the current password.
            $this->session->setIntegrationData($previous);
        }
    }

    public function afterExecute(Save $controller, mixed $result): mixed
    {
        $request = $controller->getRequest();
        if (!$request instanceof Http || !$request->isPost() || !$request->isXmlHttpRequest()
            || $request->getPostValue(self::SAVE_REVIEW) !== '1'
        ) {
            return $result;
        }
        $response = $controller->getResponse();
        $data = json_decode($response->getBody(), true);
        $id = $data['integrationId'] ?? null;
        if ((!is_string($id) && !is_int($id)) || !preg_match('/\A[1-9]\d{0,9}\z/', (string) $id)) {
            return $result;
        }

        // Use the current session's signed URL after the stock password check.
        $data['reviewUrl'] = $controller->getUrl('adminhtml/integration/edit', [
            'id' => (int) $id, '_query' => ['hyva_admin_integration_review' => 1],
        ]);
        $response->representJson(json_encode($data, JSON_THROW_ON_ERROR));

        return $result;
    }

    private function isDestination(mixed $redirect, string $url): bool
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        return is_string($redirect) && parse_url($redirect, PHP_URL_PATH) === parse_url($url, PHP_URL_PATH);
    }

    private function recoverTarget(int|string $owner, ?array $created): int|string
    {
        if (!is_string($owner) || !$created || !$this->creation->exists($created, true)) {
            return $owner;
        }

        $this->drafts->bindCreated($owner, $created, true);
        $this->drafts->clear($owner);
        $this->messages->addNoticeMessage(__('Magento saved this integration before the error. Review the permissions and save before activating it.'));

        return $created['id'];
    }

    private function reopenCreated(Save $controller, array $created, bool $isReview): void
    {
        if ($this->creation->exists($created)) {
            $url = $this->drafts->editUrl($created['id']);
            $this->messages->addNoticeMessage(__('This form already created an integration. Continue editing that integration.'));
        } else {
            $url = $controller->getUrl('adminhtml/integration/index');
            $this->messages->addNoticeMessage(__('The integration created by this form is no longer available. Open a new form to add an integration.'));
        }

        $this->redirect($controller, $url, $isReview ? [] : null);
    }

    private function redirect(Save $controller, string $url, ?array $json): void
    {
        $response = $controller->getResponse();
        if ($json === null) {
            $response->setRedirect($url);
        } else {
            $json['_redirect'] = $url;
            $response->representJson(json_encode($json, JSON_THROW_ON_ERROR));
        }
    }
}
