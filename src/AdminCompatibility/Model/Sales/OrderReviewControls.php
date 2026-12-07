<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\GiftMessage\Helper\Message;
use Magento\Quote\Model\Quote;
use Magento\Sales\Block\Adminhtml\Order\Create\Comment;
use Magento\Sales\Block\Adminhtml\Order\Create\Form\Account;
use Magento\Sales\Block\Adminhtml\Order\Create\Giftmessage;
use Magento\Sales\Block\Adminhtml\Order\Create\Giftmessage\Form as GiftForm;
use Magento\Sales\Block\Adminhtml\Order\Create\Totals;

class OrderReviewControls
{
    private const BLOCKS = [
        'form_account' => [Account::class, 'form/account'],
        'totals' => [Totals::class, 'totals'],
        'comment' => [Comment::class, 'comment'],
        'giftmessage' => [Giftmessage::class, 'giftmessage'],
    ];
    /**
     * The gift areas of the order data and the stock blocks in them. Another module's gift option there keeps the
     * original page unless the gift wrapping translation declares it.
     */
    private const GIFT_AREAS = [
        'gift_options' => ['giftmessage'],
        'order_item_extra_info' => ['gift_options_link'],
        'gift_options_link' => ['gift_options_item_data'],
        'popup_window' => ['gift_options_form'],
    ];

    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly CheckoutAccountFields $fields,
        private readonly OrderQuoteGiftWrapping $wrapping,
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    public function prepare(Quote $quote, ThemeInterface $theme): ?array
    {
        $layout = $this->layout($theme, array_keys(self::BLOCKS), OrderReviewPage::HANDLE);
        foreach (self::BLOCKS as $name => [$class, $path]) {
            if (!$this->matches($layout, $name, $class, $path)) {
                return null;
            }
        }
        $data = $this->wrapping->layout($theme, OrderReviewPage::HANDLE . '_gifts');
        foreach (self::GIFT_AREAS as $area => $children) {
            foreach (array_diff($data->getChildNames($area), $children, $this->wrapping->names($area)) as $name) {
                $this->diagnostics->record('order-gift-block-unsupported', ['block' => (string) $name]);
                return null;
            }
        }
        $account = $this->account($layout->getBlock('form_account'), $quote);
        $gifts = $this->gifts($layout, $layout->getBlock('giftmessage')->getData('giftMessageHelper'), $quote);
        $wrapping = $this->wrapping->prepare($data, $quote);
        if ($account === null || $gifts === null || $wrapping === null) {
            return null;
        }
        $totals = $layout->getBlock('totals');

        return [
            'account' => $account, 'gifts' => $gifts, 'wrapping' => $wrapping,
            'wrappingSubmission' => $this->wrapping->submission($wrapping),
            'comment' => (string) $layout->getBlock('comment')->getCommentNote(),
            'emailEnabled' => (bool) $totals->canSendNewOrderConfirmationEmail(),
            'notify' => (bool) $totals->getNoteNotify(),
        ];
    }

    public function prepareAccount(Quote $quote, ThemeInterface $theme): ?array
    {
        $layout = $this->layout($theme, ['form_account'], OrderReviewPage::HANDLE . '_account');
        return $this->matches($layout, 'form_account', ...self::BLOCKS['form_account'])
            ? $this->account($layout->getBlock('form_account'), $quote) : null;
    }

    private function layout(ThemeInterface $theme, array $names, string $cacheSuffix): LegacyLayout
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => $cacheSuffix]);
        $update->load(['admin-1column', 'default', ...array_map(
            static fn (string $name): string => 'sales_order_create_load_block_' . $name,
            $names
        )]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        return $layout;
    }

    private function matches(LegacyLayout $layout, string $name, string $class, string $path): bool
    {
        $block = $layout->getBlock($name);
        return $block instanceof $class && in_array($block::class, [$class, $class . '\\Interceptor'], true)
            && $block->getTemplate() === "Magento_Sales::order/create/$path.phtml" && !$layout->getChildNames($name);
    }

    private function account(Account $block, Quote $quote): ?array
    {
        $form = $block->getForm();
        $email = $form->getElement('email');
        if ($email?->getClass() === 'validate-email admin__control-text') {
            $email->setClass('validate-email');
        }
        $translated = $this->fields->translate($form);
        if (!$translated || count($translated['groups']) !== 1 || $translated['hidden']) {
            return null;
        }
        $account = [];
        foreach ($translated['groups'][0]['fields'] as $field) {
            if (!preg_match('/\Aorder\[account\]\[([a-zA-Z0-9_]+)\]\z/', $field['name'], $matches)
                || $field['disabled'] || !in_array($field['type'], [
                    'text', 'email', 'textarea', 'select', 'multiselect', 'date', 'address_multiline',
                ], true)
                || array_diff_key($field['validation'], ['max_text_length' => true, 'min_text_length' => true])
            ) {
                return null;
            }
            $name = $matches[1];
            if (isset($account[$name])) {
                return null;
            }
            if ($name === 'group_id') {
                $field['value'] = $field['value'] !== '' ? $field['value'] : (string) $quote->getCustomerGroupId();
                $field['required'] = true;
            }
            if ($name === 'email') {
                $field['validation']['max_text_length'] = 255;
                $field['autocomplete'] = 'email';
            }
            $field['name'] = 'account[' . $name . ']';
            $field['value'] = $this->accountValue($field, $field['value']);
            if ($field['value'] === null) {
                return null;
            }
            $field['omitEmptySentinel'] = false;
            $account[$name] = $field;
        }
        if (($account['email']['type'] ?? null) !== 'email'
            || ($quote->getCustomerIsGuest() ? isset($account['group_id']) : ($account['group_id']['type'] ?? null) !== 'select')
        ) {
            return null;
        }

        $standard = ['email' => $account['email']];
        if (isset($account['group_id'])) {
            $standard['group_id'] = $account['group_id'];
        }
        return $standard + $account;
    }

    public function accountValue(array $field, mixed $value): string|array|null
    {
        if (!is_scalar($value) && $value !== null && (!is_array($value) || count(array_filter($value, 'is_scalar')) !== count($value))) {
            return null;
        }
        if ($field['type'] === 'address_multiline') {
            $lines = explode("\n", is_array($value) ? implode("\n", $value) : (string) $value);
            return count($lines) > $field['lineCount'] ? null : array_pad($lines, $field['lineCount'], '');
        }
        if ($field['type'] === 'multiselect') {
            $values = array_map('strval', is_array($value) ? $value : explode(',', (string) $value));
            return array_values(array_filter($values, static fn (string $option): bool => $option !== ''));
        }
        return is_array($value) ? null : (string) $value;
    }

    public function acceptsAccountValue(array $field, mixed $value): bool
    {
        if ($field['type'] === 'address_multiline') {
            if (!is_array($value) || !array_is_list($value) || count($value) !== $field['lineCount']) {
                return false;
            }
            foreach ($value as $index => $line) {
                if (!$this->acceptsAccountValue(['type' => 'text', 'required' => $index === 0 && $field['required']] + $field, $line)
                    || str_contains($line, "\n") || str_contains($line, "\r")
                ) {
                    return false;
                }
            }
            return true;
        }
        if (in_array($field['type'], ['select', 'multiselect'], true)) {
            if ($field['type'] === 'multiselect') {
                if (!is_array($value) || !array_is_list($value) || (!$value && $field['required'])) {
                    return false;
                }
            } else {
                $value = [$value];
            }
            $options = [];
            foreach (PickerConfig::optionGroups($field['options']) as $group) {
                foreach ($group as $option) {
                    if (empty($option['disabled'])) {
                        $options[] = (string) $option['value'];
                    }
                }
            }
            foreach ($value as $entry) {
                if (!is_string($entry) || !in_array($entry, $options, true)
                    || ($entry === '' && ($field['required'] || $field['type'] === 'multiselect'))
                ) {
                    return false;
                }
            }
            return true;
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            return false;
        }
        if ($value === '') {
            return !$field['required'];
        }
        if ($field['type'] === 'date') {
            return $this->fields->validDate($field, $value);
        }
        $length = mb_strlen($value);
        return $length >= ($field['validation']['min_text_length'] ?? 0)
            && $length <= ($field['validation']['max_text_length'] ?? 65535)
            && (!isset($field['pattern']) || preg_match('/\A(?:' . $field['pattern'] . ')\z/', $value))
            && ($field['type'] !== 'email' || filter_var($value, FILTER_VALIDATE_EMAIL) !== false);
    }

    public function accountPayload(array $fields, array $values): array
    {
        foreach ($fields as $name => $field) {
            $values[$name] = $this->fields->submissionValue($field, $values[$name]);
        }
        return $values;
    }

    private function gifts(LegacyLayout $layout, mixed $helper, Quote $quote): ?array
    {
        if (!$helper instanceof Message) {
            return null;
        }
        $entities = [];
        if ($helper->isMessagesAllowed('main', $quote, $quote->getStoreId())) {
            $entities[$quote->getId()] = [$quote, 'main', __('Entire order')];
        }
        foreach ($quote->getAllVisibleItems() as $item) {
            if (!$helper->isMessagesAllowed('item', $item, $quote->getStoreId())) {
                continue;
            }
            if (isset($entities[$item->getId()])) {
                return null;
            }
            $entities[$item->getId()] = [$item, 'item', $item->getName()];
        }
        $limit = (int) ini_get('max_input_vars');
        if ($limit > 0 && count($entities) * 4 + 6 > $limit) {
            return null;
        }
        $gifts = [];
        foreach ($entities as $id => [$entity, $type, $label]) {
            $form = $layout->createBlock(GiftForm::class);
            if (!$form || !in_array($form::class, [GiftForm::class, GiftForm::class . '\\Interceptor'], true)) {
                return null;
            }
            $form->setEntity($entity)->setEntityType($type);
            $message = $form->getMessage();
            $gifts[$id] = [
                'type' => $type, 'label' => (string) $label,
                'sender' => (string) ($message->getSender() ?: $form->getDefaultSender()),
                'recipient' => (string) ($message->getRecipient() ?: $form->getDefaultRecipient()),
                'message' => (string) $message->getMessage(),
            ];
        }
        return $gifts;
    }
}
