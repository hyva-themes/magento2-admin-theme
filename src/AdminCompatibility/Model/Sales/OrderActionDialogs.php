<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * What the order page's actions open instead of leaving the page (order-actions.js):
 *
 * - Invoice, Ship and Create credit memo open Magento's own new-document form in a dialog
 *   ({@see DocumentCreatePage::DIALOG_HEADER}); the form posts to Magento's save controller as the full page does.
 * - Changes without a form (Hold, Release hold, Cancel order, Send order email, the payment's Void, Accept and Deny,
 *   and another module's action that Magento confirms and posts) ask first in a confirmation dialog that says what
 *   happens, then send the request Magento's button sends.
 *
 * Anything else (Edit order, Reorder, another module's page) keeps opening its page. A document whose form holds what
 * the dialog cannot carry opens its full page too ({@see fallback()}).
 */
class OrderActionDialogs implements ArgumentInterface
{
    /**
     * @param array<string, string> $paymentBlocks Other modules' blocks beside the submit buttons that only concern
     *     orders paid with one payment provider: block name => the start of that provider's method codes. For an
     *     order paid otherwise the dialog leaves the block out (Mollie prints its partial-shipment warning on every
     *     shipment, with a script the order page's content security policy does not allow).
     */
    public function __construct(
        private readonly array $paymentBlocks = []
    ) {
    }

    public const DOCUMENTS = [
        'order_invoice' => 'invoice',
        'order_ship' => 'shipment',
        'order_creditmemo' => 'creditmemo',
    ];
    private const HOLD = ['order-view-hold-button', 'order_hold'];
    private const UNHOLD = ['order-view-unhold-button', 'order_unhold'];

    /**
     * The document a plain Invoice, Ship or Create credit memo link opens in a dialog, or null.
     *
     * @param array $action An action of the prepared order (OrderDetails).
     * @return string|null invoice, shipment or creditmemo.
     */
    public function document(array $action): ?string
    {
        if (!empty($action['post']) || isset($action['message']) || isset($action['assistance'])
            || !is_string($action['url'] ?? null) || $action['url'] === ''
        ) {
            return null;
        }

        return self::DOCUMENTS[$action['key'] ?? ''] ?? null;
    }

    /**
     * Why a new-document form opens its full page rather than the dialog: shipping labels and packages, another
     * module's refund fields or controls, content before the totals, or another module's block beside the submit
     * buttons that runs a script (the order page's content security policy does not allow the form's inline scripts).
     *
     * @param array $draft The prepared form (DocumentDraft).
     * @param string $beforeTotals The form's before_totals HTML.
     * @param string $refundFields Another module's refund fields' HTML.
     * @return string[] Empty when the dialog carries the whole form.
     */
    public function fallback(array $draft, string $beforeTotals = '', string $refundFields = ''): array
    {
        $scripted = false;
        foreach ($this->submitBlocks($draft) as $html) {
            $scripted = $scripted || stripos($html, '<script') !== false;
        }

        return array_keys(array_filter([
            'packaging' => !empty($draft['packaging']),
            'controls' => !empty($draft['controls']),
            'before-totals' => trim($beforeTotals) !== '',
            'refund-fields' => trim($refundFields) !== '',
            'submit-block-script' => $scripted,
        ]));
    }

    /**
     * Other modules' blocks beside the submit buttons that the dialog prints: where (submit_before or submit_after)
     * => name => HTML, without empty ones and those for another payment provider.
     *
     * @param array $draft The prepared form (DocumentDraft).
     * @return array<string, array<string, string>>
     */
    public function submitBlockGroups(array $draft): array
    {
        $method = (string) ($draft['paymentMethod'] ?? '');
        $groups = [];
        foreach ($draft['submitBlocks'] ?? [] as $where => $blocks) {
            foreach ((array) $blocks as $name => $html) {
                $html = (string) $html;
                $provider = $this->paymentBlocks[$name] ?? null;
                if (trim($html) === '' || ($provider !== null && $provider !== '' && !str_starts_with($method, $provider))) {
                    continue;
                }
                $groups[(string) $where][(string) $name] = $html;
            }
        }

        return $groups;
    }

    /**
     * @return iterable<string>
     */
    private function submitBlocks(array $draft): iterable
    {
        foreach ($this->submitBlockGroups($draft) as $blocks) {
            yield from $blocks;
        }
    }

    /**
     * The confirmation for an action that changes the order without a form, or null when it keeps Magento's way.
     *
     * @param array $action An action of the prepared order (OrderDetails).
     * @param array $order The prepared order: number, and email and tabs where known.
     * @return array{title: string, description: string, notes: string[], confirm: string, keep: string,
     *     destructive: bool, method: string, url: string}|null
     */
    public function confirmation(array $action, array $order): ?array
    {
        $key = (string) ($action['key'] ?? '');
        $url = $action['url'] ?? null;
        if (!is_string($url) || $url === '' || isset($action['assistance'])) {
            return null;
        }
        $post = !empty($action['post']);
        $message = isset($action['message']) ? (string) $action['message'] : '';
        $number = (string) ($order['number'] ?? '');
        $label = (string) ($action['label'] ?? '');
        $keep = (string) __('Cancel');
        $dialog = match (true) {
            in_array($key, self::HOLD, true) && $post => [
                __('Put order %1 on hold?', $number),
                __('Nothing can be invoiced, shipped or refunded until you release the hold.'),
                [],
                __('Hold'),
                false,
            ],
            in_array($key, self::UNHOLD, true) && $post => [
                __('Release the hold on order %1?', $number),
                __('The order can be invoiced, shipped and refunded again.'),
                [],
                __('Release hold'),
                false,
            ],
            $key === 'order-view-cancel-button' && $post => [
                __('Cancel order %1?', $number),
                __('This can’t be undone.'),
                $this->cancelNotes($order),
                __('Cancel order'),
                true,
            ],
            $key === 'send_notification' && $post => [
                __('Send the order email?'),
                ($order['email'] ?? '') !== ''
                    ? __('The order confirmation goes to %1 again.', $order['email'])
                    : __('The order confirmation goes to the customer again.'),
                [],
                __('Send email'),
                false,
            ],
            $key === 'void_payment' && $post => [
                __('Void the payment for order %1?', $number),
                __('The authorized amount is released and can no longer be captured. This can’t be undone.'),
                [],
                __('Void payment'),
                true,
            ],
            // Magento's payment review asks with a GET.
            $key === 'accept_payment' && $message !== '' => [
                __('Accept the payment for order %1?', $number),
                __('The payment leaves review and the order goes on.'),
                [],
                __('Accept payment'),
                false,
            ],
            $key === 'deny_payment' && $message !== '' => [
                __('Deny the payment for order %1?', $number),
                __('The payment is refused and the order is canceled. This can’t be undone.'),
                [],
                __('Deny payment'),
                true,
            ],
            // Another module's action that Magento confirms and posts: its own words.
            $post && $message !== '' && $label !== '' => [
                $label,
                $message,
                [],
                $label,
                empty($action['neutral']),
            ],
            default => null,
        };
        if ($dialog === null) {
            return null;
        }
        [$title, $description, $notes, $confirm, $destructive] = $dialog;
        if ($key === 'order-view-cancel-button') {
            $keep = (string) __('Keep the order');
        }

        return [
            'title' => (string) $title,
            'description' => (string) $description,
            'notes' => array_map('strval', $notes),
            'confirm' => (string) $confirm,
            'keep' => $keep,
            'destructive' => $destructive,
            'method' => $post ? 'post' : 'get',
            'url' => $url,
        ];
    }

    /**
     * What canceling does to the stock and the money, from the order's document counts.
     *
     * @param array $order
     * @return string[]
     */
    private function cancelNotes(array $order): array
    {
        $invoices = null;
        foreach ($order['tabs'] ?? [] as $tab) {
            if (($tab['kind'] ?? '') === 'invoice') {
                $invoices = (int) ($tab['count'] ?? 0);
            }
        }
        $notes = [(string) __('Items that have not shipped go back to stock.')];
        // Said only where the order lists its invoices (the role may not see them).
        if ($invoices !== null) {
            $notes[] = $invoices > 0
                ? (string) __('Canceling refunds nothing: refund what was invoiced with a credit memo.')
                : (string) __('Nothing has been invoiced, so there is nothing to refund.');
        }

        return $notes;
    }
}
