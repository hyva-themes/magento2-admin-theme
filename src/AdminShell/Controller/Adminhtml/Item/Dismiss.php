<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Controller\Adminhtml\Item;

use Hyva\AdminShell\Model\Attention\ActionResult;
use Hyva\AdminShell\Model\Attention\Dismissals;
use Hyva\AdminShell\Model\Attention\ItemPool;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;

/**
 * Hides a dismissible Needs attention item from the current admin user.
 */
class Dismiss extends Action implements HttpPostActionInterface
{
    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Validator $formKeyValidator,
        private readonly ItemPool $pool,
        private readonly Dismissals $dismissals
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return $this->_auth->isLoggedIn();
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        if (!$this->formKeyValidator->validate($request)) {
            return $result->setHttpResponseCode(403)
                ->setData(ActionResult::failure(__('Your session has expired. Reload the page and try again.'))->toArray());
        }

        $id = (string) $request->getPostValue('item');
        $item = $id === '' ? null : $this->pool->getItem($id);
        if ($item !== null && !$item->dismissible) {
            return $result->setHttpResponseCode(400)
                ->setData(ActionResult::failure(__('This item can’t be dismissed.'))->toArray());
        }
        if ($item !== null) {
            $this->dismissals->dismiss($item->id);
        }
        return $result->setData((new ActionResult(true, '', true))->toArray());
    }
}
