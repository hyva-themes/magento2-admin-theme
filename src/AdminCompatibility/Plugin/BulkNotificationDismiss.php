<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Bulk\NotificationTasks;
use Magento\AsynchronousOperations\Controller\Adminhtml\Notification\Dismiss;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;

class BulkNotificationDismiss
{
    public function __construct(
        private readonly Validator $formKeys,
        private readonly NotificationTasks $tasks,
        private readonly JsonFactory $json
    ) {
    }

    public function aroundExecute(Dismiss $action, callable $proceed): Json
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || $request->getQueryValue(NotificationTasks::DISMISS) !== '1') {
            return $proceed();
        }

        $ids = $request->getPostValue('uuid');
        if (!$request->isPost() || !$this->formKeys->validate($request)
            || $ids !== $request->getParam('uuid') || !is_array($ids) || !array_is_list($ids) || !$ids
        ) {
            return $this->json->create()->setHttpResponseCode(400)->setData(['error' => 1]);
        }

        $allowed = $this->tasks->dismissibleIds($this->tasks->rows());
        foreach ($ids as $id) {
            $index = array_search($id, $allowed, true);
            if ($index === false) {
                return $this->json->create()->setHttpResponseCode(400)->setData(['error' => 1]);
            }
            unset($allowed[$index]);
        }

        return $proceed();
    }
}
