<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\GiftMessage\Helper\Message;
use Magento\GiftMessage\Model\ResourceModel\Message as MessageResource;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Controller\Adminhtml\Order\View\Giftmessage\Save;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

class OrderGiftMessageSave
{
    public const ORDER = 'hyva_admin_gift_order';
    public const PREVIOUS = 'hyva_admin_gift_previous';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly OrderRepositoryInterface $orders,
        private readonly ObjectManagerInterface $objects,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirect,
        private readonly LoggerInterface $logger
    ) {
    }

    public function aroundExecute(Save $controller, callable $proceed): mixed
    {
        $request = $controller->getRequest();
        if (!$request instanceof Http || $request->getParam(self::ORDER) === null) {
            return $proceed();
        }
        $post = $request->getPostValue();
        if (!$request->isPost() || !is_string($post['form_key'] ?? null) || !$this->formKey->validate($request)
            || !class_exists(Message::class) || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE)
        ) {
            throw new AuthorizationException(__('You are not allowed to change this gift message.'));
        }

        $order = null;
        try {
            $orderId = $this->id($post[self::ORDER] ?? null);
            if (!$orderId || !($order = $this->orders->get($orderId)) instanceof Order) {
                throw new LocalizedException(__('This order is no longer available.'));
            }
            [$entity, $previous, $values] = $this->target($request, $order, $post);
            $this->save($proceed, $order, $entity, $previous, $values);
        } catch (LocalizedException $error) {
            $this->messages->addErrorMessage($error->getMessage());
        } catch (\Exception $error) {
            $this->logger->warning('Cannot save the order gift message.', ['exception' => $error]);
            $this->messages->addErrorMessage(__('Something went wrong while saving the gift message.'));
        }
        $controller->getResponse()->setBody('');

        return $order instanceof Order
            ? $this->redirect->create()->setPath('sales/order/view', [
                'order_id' => $order->getId(), '_fragment' => 'hyva-order-gifts',
            ])
            : $this->redirect->create()->setPath('sales/order/index');
    }

    private function target(Http $request, Order $order, array $post): array
    {
        $type = $request->getParam('type');
        $id = $this->id($request->getParam('entity'));
        $previous = $this->id($post[self::PREVIOUS] ?? null);
        $posted = $post['giftmessage'] ?? null;
        if (!$id || $previous === null || !is_array($posted) || array_keys($posted) !== [$id]
            || $request->getParam('giftmessage') !== $posted || $request->getFiles()->toArray()
            || array_diff(array_keys($post), [self::ORDER, self::PREVIOUS, 'giftmessage', 'form_key'])
            || !is_array($values = $posted[$id])
            || count($values) !== 4 || array_diff(array_keys($values), ['type', 'sender', 'recipient', 'message'])
            || count(array_filter($values, 'is_string')) !== 4 || $values['type'] !== $type
        ) {
            throw new LocalizedException(__('The gift message form is invalid. Reload the order and try again.'));
        }

        $entity = match ($type) {
            'order' => $id === (int) $order->getId()
                && $this->objects->get(Message::class)->isMessagesAllowed('order', $order, $order->getStoreId())
                ? $order : null,
            'order_item' => $order->getItemById($id),
            default => null,
        };
        if (!$entity || ($entity instanceof Order\Item && ($entity->getParentItemId() || !$previous))) {
            throw new LocalizedException(__('This gift message is unavailable for the order.'));
        }
        if (!mb_check_encoding($values, 'UTF-8') || mb_strlen($values['sender']) > 255
            || mb_strlen($values['recipient']) > 255 || strlen($values['message']) > 65535
        ) {
            throw new LocalizedException(__('The gift message or names are too long or contain invalid text.'));
        }
        if (trim($values['message']) !== '' && (trim($values['sender']) === '' || trim($values['recipient']) === '')) {
            throw new LocalizedException(__('Enter a sender and recipient for the gift message.'));
        }

        unset($values['type']);
        return [$entity, $previous, $values];
    }

    private function save(callable $proceed, Order $order, Order|Order\Item $entity, int $previous, array $values): void
    {
        $resource = $entity->getResource();
        $gifts = $this->objects->get(MessageResource::class);
        $db = $resource->getConnection();
        if ($db !== $gifts->getConnection() || $db->getTransactionLevel() !== 0) {
            throw new LocalizedException(__('The gift message could not be verified for this order.'));
        }
        $select = $db->select()->from($resource->getMainTable(), 'gift_message_id')
            ->where($resource->getIdFieldName() . ' = ?', (int) $entity->getId())->forUpdate(true);
        if ($entity instanceof Order\Item) {
            $select->where('order_id = ?', (int) $order->getId())->where('parent_item_id IS NULL');
        }

        $db->beginTransaction();
        try {
            $row = $db->fetchRow($select);
            if (!$row || (int) $row['gift_message_id'] !== $previous) {
                throw new LocalizedException(__('This gift message changed. Review it and try again.'));
            }
            $errors = count($this->messages->getMessages()->getItemsByType(MessageInterface::TYPE_ERROR));
            $proceed();
            if (count($this->messages->getMessages()->getItemsByType(MessageInterface::TYPE_ERROR)) > $errors) {
                $db->rollBack();
                return;
            }

            $row = $db->fetchRow($select);
            $messageId = (int) ($row['gift_message_id'] ?? 0);
            $remove = trim($values['message']) === '';
            $saved = $messageId ? $db->fetchRow($db->select()->from($gifts->getMainTable(), array_keys($values))
                ->where('gift_message_id = ?', $messageId)) : [];
            if ($db->getTransactionLevel() !== 1 || !$row || ($remove ? $messageId !== 0 : $saved !== $values)) {
                throw new LocalizedException(__('Magento could not verify that the gift message was saved.'));
            }
            $db->commit();
        } catch (\Throwable $error) {
            while ($db->getTransactionLevel() > 0) {
                $db->rollBack();
            }
            throw $error;
        }

        $this->messages->addSuccessMessage($remove && $previous ? __('The gift message was removed.') : __('The gift message was saved.'));
    }

    private function id(mixed $value): ?int
    {
        return (is_int($value) || is_string($value)) && preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', (string) $value)
            ? (int) $value : null;
    }
}
