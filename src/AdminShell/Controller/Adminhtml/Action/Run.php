<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Controller\Adminhtml\Action;

use Hyva\AdminShell\Model\Attention\Action\Post;
use Hyva\AdminShell\Model\Attention\ActionHandlerInterface;
use Hyva\AdminShell\Model\Attention\ActionResult;
use Hyva\AdminShell\Model\Attention\ItemPool;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

/**
 * Runs a Needs attention Post action that has no route of its own.
 *
 * The item and action are looked up again on the server, so the browser can only name an action the current
 * admin was shown; its ACL resource and the form key are checked before the provider's handler runs.
 */
class Run extends Action implements HttpPostActionInterface
{
    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Validator $formKeyValidator,
        private readonly ItemPool $pool,
        private readonly LoggerInterface $logger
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
            return $this->answer($result, 403, ActionResult::failure(__('Your session has expired. Reload the page and try again.')));
        }

        $id = (string) $request->getPostValue('item');
        $item = $id === '' ? null : $this->pool->getItem($id);
        if ($item === null) {
            // Fixed elsewhere in the meantime, or no longer shown to this admin: take it out of the panel.
            return $this->answer($result, 404, new ActionResult(false, __('This no longer needs attention.'), refresh: true));
        }

        $action = $item->getAction((string) $request->getPostValue('action'));
        $provider = $this->pool->getProvider($id);
        if ($action === null || !$action->target instanceof Post || $action->target->route !== ''
            || !$provider instanceof ActionHandlerInterface
        ) {
            return $this->answer($result, 400, ActionResult::failure(__('This action is not available.')));
        }
        if (!$this->_authorization->isAllowed((string) $action->aclResource)) {
            return $this->answer($result, 403, ActionResult::failure(__('You are not allowed to do this.')));
        }

        try {
            $outcome = $provider->handle($item, $action, $action->target->params);
        } catch (LocalizedException $exception) {
            return $this->answer($result, 422, ActionResult::failure($exception->getMessage()));
        } catch (\Throwable $exception) {
            $this->logger->error(
                sprintf('Needs attention action "%s" on "%s" failed.', $action->id, $item->id),
                ['exception' => $exception]
            );
            return $this->answer($result, 500, ActionResult::failure(__('Something went wrong. The system log has the details.')));
        }

        return $this->answer($result, $outcome->ok ? 200 : 422, $outcome);
    }

    private function answer(Json $result, int $status, ActionResult $outcome): Json
    {
        return $result->setHttpResponseCode($status)->setData($outcome->toArray());
    }
}
