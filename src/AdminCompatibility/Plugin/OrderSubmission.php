<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Sales\OrderAddressesPage;
use Hyva\AdminCompatibility\Model\Sales\OrderQuotePickup;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteProducts;
use Hyva\AdminCompatibility\Model\Sales\OrderReviewDraft;
use Hyva\AdminCompatibility\Model\Sales\OrderReviewPage;
use Magento\Backend\Model\Session\Quote;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Sales\Controller\Adminhtml\Order\Create\Save;
use Magento\Sales\Model\ResourceModel\Order;
use Psr\Log\LoggerInterface;

class OrderSubmission
{
    public function __construct(
        private readonly Http $request,
        private readonly Quote $session,
        private readonly OrderQuoteProducts $context,
        private readonly OrderReviewPage $review,
        private readonly DesignInterface $design,
        private readonly Validator $formKey,
        private readonly LockManagerInterface $locks,
        private readonly Order $orders,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirect,
        private readonly LoggerInterface $logger,
        private readonly OrderReviewDraft $draft
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $raw = $this->request->getPostValue();
        if (!array_key_exists(OrderReviewPage::TOKEN, $raw)) {
            return $proceed();
        }
        $quoteId = (int) $this->session->getQuoteId();
        if (!$this->request->isPost() || !$quoteId || !$this->context->available()
            || !$this->context->matchesAction($this->request, 'save')
            || !is_string($raw['form_key'] ?? null) || !$this->formKey->validate($this->request)
            || !is_string($raw[OrderReviewPage::TOKEN])
            || array_diff(array_keys($this->request->getUserParams() + $this->request->getQuery()->toArray()), ['key'])
        ) {
            return $this->reload(__('Reopen the order draft before submitting.'));
        }

        $source = $this->context->replacementId();
        $lock = $source ? 'hyva_admin_order_replace_' . $source : 'hyva_admin_order_submit_' . $quoteId;
        if (!$this->locks->lock($lock, 0)) {
            return $this->reload(__('This order is already being submitted.'));
        }
        try {
            try {
                if ($this->orderExists($quoteId)) {
                    $this->messages->addNoticeMessage(__('An order already exists for this draft.'));
                    return $this->redirect->create()->setPath('sales/order/index');
                }
                $review = $this->review->prepare($this->design->getDesignTheme());
                $payload = $review && $review['ready'] && $review['quote'] === $quoteId
                    && hash_equals($review['reviewToken'], $raw[OrderReviewPage::TOKEN])
                    ? $this->payload($raw, $review) : null;
            } catch (\Throwable $error) {
                $this->logger->warning('Cannot verify native order submission.', ['exception' => $error]);
                $payload = null;
            }
            if ($payload === null) {
                return $this->reload(__('Review the current draft details before submitting.'));
            }
            $route = $this->context->route();
            $this->request->setPostValue($payload);
            try {
                $result = $proceed();
                if ($result instanceof Redirect && (int) $this->session->getQuoteId() === $quoteId) {
                    $this->returnDraft($result, $route, $quoteId, $payload);
                }
                return $result;
            } finally {
                $this->request->setPostValue($raw);
            }
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function orderExists(int $quoteId): bool
    {
        $db = $this->orders->getConnection();
        return (bool) $db->fetchOne($db->select()->from($this->orders->getMainTable(), ['entity_id'])
            ->where('quote_id = ?', $quoteId)->limit(1));
    }

    private function returnDraft(Redirect $result, string $route, int $quoteId, array $payload): void
    {
        try {
            if (!$this->orderExists($quoteId)) {
                $this->draft->remember($payload);
                $result->setPath($route, [OrderAddressesPage::PARAM => 'review']);
            }
        } catch (\Throwable $error) {
            $this->logger->warning('Cannot restore rejected order review.', ['exception' => $error]);
        }
    }

    private function payload(array $raw, array $review): ?array
    {
        if (array_diff(array_keys($raw), ['form_key', OrderReviewPage::TOKEN, 'order', 'giftmessage'])
            || !is_array($raw['order'] ?? null)
            || array_diff(array_keys($raw['order']), ['comment', 'send_confirmation'])
        ) {
            return null;
        }
        $order = $raw['order'];
        $comment = $order['comment'] ?? null;
        $send = $order['send_confirmation'] ?? null;
        if (!is_array($comment) || array_diff(array_keys($comment), ['customer_note', 'customer_note_notify'])
            || !$this->text($comment['customer_note'] ?? null, 65535)
            || ($send !== null && ($send !== '1' || !$review['emailEnabled']))
        ) {
            return null;
        }
        $notify = $comment['customer_note_notify'] ?? null;
        if ($notify !== null && ($notify !== '1' || ($review['emailEnabled'] && $send !== '1'))) {
            return null;
        }

        $gifts = $raw['giftmessage'] ?? [];
        if (!is_array($gifts) || array_diff_key($gifts, $review['gifts']) || array_diff_key($review['gifts'], $gifts)) {
            return null;
        }
        foreach ($gifts as $id => $gift) {
            if (!is_array($gift) || array_diff(array_keys($gift), ['type', 'sender', 'recipient', 'message'])
                || ($gift['type'] ?? null) !== $review['gifts'][$id]['type'] || !$this->text($gift['message'] ?? null, 65535)
                || !$this->text($gift['sender'] ?? null, 255) || !$this->text($gift['recipient'] ?? null, 255)
                || (trim($gift['message']) !== '' && (trim($gift['sender']) === '' || trim($gift['recipient']) === ''))
            ) {
                return null;
            }
        }

        $order['account'] = $this->review->accountPayload($review['account']);
        return ['form_key' => $raw['form_key'], 'order' => $order, 'payment' => $review['submissionPayment']]
            + ($review['pickup'] ? [OrderQuotePickup::PARAM => $review['pickup']['code']] : [])
            + ($gifts ? ['giftmessage' => $gifts] : [])
            // The original form posts the saved order gift wrapping with the order, and Magento saves it again.
            + ($review['wrappingSubmission'] ?? []);
    }

    private function text(mixed $value, int $limit): bool
    {
        return is_string($value) && strlen($value) <= $limit
            && mb_check_encoding($value, 'UTF-8') && !str_contains($value, "\0");
    }

    private function reload(\Magento\Framework\Phrase $message): Redirect
    {
        $this->messages->addErrorMessage($message);
        return $this->session->getQuoteId()
            ? $this->redirect->create()->setPath($this->context->route(), [OrderAddressesPage::PARAM => 'review'])
            : $this->redirect->create()->setPath('sales/order/index');
    }
}
