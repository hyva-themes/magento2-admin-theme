<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Widget\FormDraft;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Widget\Controller\Adminhtml\Widget\Instance\Save;

class WidgetSave
{
    public function __construct(private readonly FormDraft $drafts, private readonly ManagerInterface $messages)
    {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || ($entry = $this->drafts->entry($request)) === null
            || ($draft = $this->drafts->submitted($request, $entry)) === null
        ) {
            return $proceed();
        }

        $messages = $this->messages->getMessages();
        $errors = count($messages->getErrors());
        $successes = count($messages->getItemsByType(MessageInterface::TYPE_SUCCESS));
        $result = $proceed();
        $messages = $this->messages->getMessages();
        if (count($messages->getErrors()) > $errors) {
            $response = $action->getResponse();
            $location = $response->getHeader('Location');
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
            if ($location && preg_match('~/widget_instance/edit(?:/|$)~', (string) parse_url($location->getFieldValue(), PHP_URL_PATH))) {
                $this->drafts->save($entry, $draft);
                $response->setRedirect($action->getUrl('adminhtml/widget_instance/edit', $entry + [
                    '_query' => [FormDraft::RETRY => '1'],
                ]), 303);
            }
        } elseif (count($messages->getItemsByType(MessageInterface::TYPE_SUCCESS)) > $successes) {
            $this->drafts->clear($entry);
        }

        return $result;
    }
}
