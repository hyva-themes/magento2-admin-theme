<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\VirtualThemeDraft;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Theme\Controller\Adminhtml\System\Design\Theme\Save;
use Magento\Theme\Model\ThemeFactory;

class VirtualThemeSaveDraft
{
    public function __construct(
        private readonly VirtualThemeDraft $draft,
        private readonly Session $session,
        private readonly ThemeFactory $themes,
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
        if (!is_array($post['theme'] ?? null) || !$this->matchesPost($request, $post)) {
            return $proceed();
        }
        $id = filter_var($post['theme']['theme_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $flow = $id === false ? null : $this->draft->signedFlow($request, $id);
        if ($flow === null) {
            return $proceed();
        }

        $previous = [$this->session->getThemeData(), $this->session->getThemeCustomCssData()];
        $before = $this->messages->getMessages()->getItems();
        $result = $proceed();
        $location = $response->getHeader('Location');
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = $location ? (string) parse_url($location->getFieldValue(), PHP_URL_PATH) : '';
        if ($response->getHttpResponseCode() !== 302) {
            return $result;
        }
        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($id, $flow);
        } elseif (preg_match('~/system_design_theme/edit/id/' . $id . '(?:/|$)~i', $path)
            && $this->session->getThemeData() === $post['theme']
            && $this->session->getThemeCustomCssData() === ($post['custom_css_content'] ?? null)
            && $this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)
        ) {
            $theme = $this->themes->create()->load($id);
            if ((int) $theme->getId() === $id && $theme->getArea() === Area::AREA_FRONTEND
                && $theme->isVirtual() && $theme->isEditable()
            ) {
                $preview = $request->getFiles('preview');
                $this->draft->remember($id, $flow, $post, is_array($preview) && ($preview['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
                $this->session->setThemeData($previous[0])->setThemeCustomCssData($previous[1]);
                $response->setRedirect($this->draft->editUrl($id, $flow));
            }
        }

        return $result;
    }

    private function matchesPost(Http $request, array $post): bool
    {
        foreach (['theme', 'custom_css_content', 'js_order', 'js_removed_files'] as $field) {
            if (($post[$field] ?? null) !== $request->getParam($field)) {
                return false;
            }
        }

        return true;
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
