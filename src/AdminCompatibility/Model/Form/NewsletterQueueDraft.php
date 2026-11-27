<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Newsletter\Controller\Adminhtml\Queue\Save;
use Magento\Newsletter\Controller\Adminhtml\Template;

class NewsletterQueueDraft
{
    private const ROUTE = 'newsletter/queue/';
    private const FLOW = 'hyva_admin_queue_flow';
    private const PROOF = 'hyva_admin_queue_draft';
    private const DISCARD = 'hyva_admin_queue_discard';
    private const CONTENT = ['subject', 'sender_name', 'sender_email', 'text', 'styles'];

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly UrlInterface $urls,
        private readonly FormKey $formKey,
        private readonly Validator $validator,
        private readonly EncryptorInterface $encryptor,
        private readonly AuthorizationInterface $authorization,
        private readonly ManagerInterface $messages,
        private readonly NewsletterQueueFields $fields
    ) {
    }

    public function prepare(Http $request, array $entry, array $editor): array
    {
        if ($editor['action'] !== $this->urls->getUrl(self::ROUTE . 'save', $entry)) {
            return $editor;
        }

        $flow = $this->flow($request, $entry, 'edit') ?? bin2hex(random_bytes(16));
        $key = $this->key($entry, $flow);
        $reset = $this->parameters($entry, $flow, 'edit');
        $draft = $this->data->get($key);
        if (is_array($draft)) {
            $discard = $request->getQueryValue(self::DISCARD);
            if (is_string($discard) && hash_equals($draft['revision'], $discard)) {
                $this->data->clear($key);
                $draft = null;
            } else {
                $reset['_query'][self::DISCARD] = $draft['revision'];
            }
        }

        $editor['action'] = $this->urls->getUrl(self::ROUTE . 'save', $this->parameters($entry, $flow, 'save'));
        $editor['reset'] = $this->urls->getUrl(self::ROUTE . 'edit', $reset);
        if ($draft) {
            foreach ($editor['groups'] as &$group) {
                foreach ($group['fields'] as &$field) {
                    $field = $this->restore($field, $draft['values']);
                }
                unset($field);
            }
            unset($group);
        }

        return $editor;
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$request->isPost() || $request->isAjax()
            || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed(Template::ADMIN_RESOURCE)
            || !$this->validator->validate($request) || $request->getPostValue('form_key') !== $request->getParam('form_key')
            || !($entry = $this->entry($request)) || ($flow = $this->flow($request, $entry, 'save')) === null
        ) {
            return $proceed();
        }

        $values = $this->submitted($request);
        $start = $request->getParam('start_at');
        if ($start !== null && (!is_string($start) || $this->fields->localDate($start) === null)) {
            $this->messages->addErrorMessage(__('Enter a valid newsletter start date and time.'));
            return $this->recover($action, $entry, $flow, $values);
        }

        $messages = $this->messages->getMessages();
        $successes = $messages->getCountByType(MessageInterface::TYPE_SUCCESS);
        $errors = $messages->getCountByType(MessageInterface::TYPE_ERROR);
        $result = $proceed();
        if ($messages->getCountByType(MessageInterface::TYPE_SUCCESS) > $successes) {
            $this->data->clear($this->key($entry, $flow));
        } elseif ($result === null && $action->getResponse()->isRedirect()
            && $messages->getCountByType(MessageInterface::TYPE_ERROR) > $errors
        ) {
            return $this->recover($action, $entry, $flow, $values);
        }

        return $result;
    }

    private function entry(Http $request): ?array
    {
        $entry = [];
        foreach (['id', 'template_id'] as $name) {
            $value = $request->getUserParam($name);
            if ($request->getParam($name) !== $value || $request->getPostValue($name) !== null) {
                return null;
            }
            if ($value !== null) {
                if (!is_scalar($value) || !preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value)) {
                    return null;
                }
                $entry[$name] = (int) $value;
            }
        }

        return count($entry) === 1 ? $entry : null;
    }

    private function submitted(Http $request): array
    {
        $post = $request->getPostValue();
        $values = array_filter(array_intersect_key($post, array_fill_keys([...self::CONTENT, 'start_at'], true)), 'is_string');
        $stores = $post['stores'] ?? [];
        $values['stores'] = is_array($stores)
            ? array_values(array_filter($stores, static fn ($id): bool => is_string($id) && ctype_digit($id)))
            : [];

        return $values;
    }

    private function restore(array $field, array $values): array
    {
        $name = $field['name'];
        if ($field['disabled'] || !isset($values[$name])) {
            return $field;
        }
        $value = $values[$name];
        if ($name === 'start_at') {
            $local = $this->fields->localDate($value);
            $field['localValue'] = $local ?? '';
            $field['invalidDate'] = $local === null;
        } elseif ($name === 'stores') {
            $available = [];
            foreach (PickerConfig::optionGroups($field['options']) as $group) {
                foreach ($group as $option) {
                    if (!$option['disabled']) {
                        $available[] = (string) $option['value'];
                    }
                }
            }
            $value = array_values(array_unique(array_intersect($value, $available)));
        }
        $field['value'] = $value;

        return $field;
    }

    private function recover(Save $action, array $entry, string $flow, array $values): mixed
    {
        $this->data->set($this->key($entry, $flow), ['revision' => bin2hex(random_bytes(16)), 'values' => $values]);

        return $action->getResponse()->setRedirect($this->urls->getUrl(self::ROUTE . 'edit', $this->parameters($entry, $flow, 'edit')), 303);
    }

    private function flow(Http $request, array $entry, string $intent): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);
        $proof = $request->getQueryValue(self::PROOF);

        return is_string($flow) && preg_match('/\A[a-f0-9]{32}\z/', $flow)
            && is_string($proof) && hash_equals($this->sign($entry, $flow, $intent), $proof) ? $flow : null;
    }

    private function parameters(array $entry, string $flow, string $intent): array
    {
        return $entry + ['_query' => [self::FLOW => $flow, self::PROOF => $this->sign($entry, $flow, $intent)]];
    }

    private function sign(array $entry, string $flow, string $intent): string
    {
        return $this->encryptor->hash($this->key($entry, $flow) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }

    private function key(array $entry, string $flow): string
    {
        return self::PROOF . '_' . (int) $this->session->getUser()?->getId() . '_' . array_key_first($entry) . '_' . reset($entry) . '_' . $flow;
    }
}
