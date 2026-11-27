<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Store\FormDraft;
use Magento\Backend\Controller\Adminhtml\System\Store\Save;
use Magento\Backend\Model\Session;
use Magento\Framework\Controller\Result\Redirect;

class StoreFormSave
{
    public function __construct(
        private readonly Session $session,
        private readonly FormDraft $drafts
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $draft = $this->drafts->trusted($action->getRequest()->getPostValue());
        if ($draft === null) {
            return $proceed();
        }

        $type = $draft['type'];
        $mode = $draft['action'];
        $id = $draft['id'];
        $previous = $this->drafts->trusted($this->session->getPostData());
        if ($previous && $previous['type'] === $type && $previous['action'] === $mode && $previous['id'] === $id) {
            $this->session->unsPostData();
        }

        $result = $proceed();
        if ($this->session->getPostData() === $draft['post']) {
            $this->drafts->save($draft);
            if ($result instanceof Redirect) {
                [$route, $params] = $this->drafts->entry($type, $mode, $id);
                $result->setPath($route, $params);
            }
        } else {
            $this->drafts->clear($type, $mode, $id);
        }

        return $result;
    }
}
