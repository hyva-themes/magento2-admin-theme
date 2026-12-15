<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Draft;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;

/**
 * The checks a save plugin makes around Magento's own save action before it keeps or drops a draft.
 *
 * A plugin takes part only in a real form post (accepts()), takes a snapshot of the messages before the save, and reads
 * the outcome from the messages the save added: a new success message means the draft is done, a new error message
 * means the save was rejected. Messages that were already queued never count.
 */
class SaveGuard
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages
    ) {
    }

    /**
     * A POST by an admin user allowed to save, with a valid form key that came in the body (not the URL).
     */
    public function accepts(RequestInterface $request, string $resource): bool
    {
        return $request instanceof Http && $request->isPost() && $this->authorization->isAllowed($resource)
            && $this->formKey->validate($request) && $request->getPostValue('form_key') === $request->getParam('form_key');
    }

    public function snapshot(): array
    {
        return $this->messages->getMessages()->getItems();
    }

    public function succeeded(array $before): bool
    {
        return $this->added(MessageInterface::TYPE_SUCCESS, $before);
    }

    public function failed(array $before): bool
    {
        return $this->added(MessageInterface::TYPE_ERROR, $before);
    }

    private function added(string $type, array $before): bool
    {
        foreach ($this->messages->getMessages()->getItemsByType($type) as $message) {
            if (!in_array($message, $before, true)) {
                return true;
            }
        }

        return false;
    }
}
