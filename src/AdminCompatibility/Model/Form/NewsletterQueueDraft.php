<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Message\ManagerInterface;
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
        private readonly DraftStore $drafts,
        private readonly SaveGuard $guard,
        private readonly UrlInterface $urls,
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

        $flow = $this->flow($request, $entry, 'edit') ?? $this->drafts->newFlow();
        $slot = $this->slot($entry, $flow);
        $reset = $this->parameters($entry, $flow, 'edit');
        $draft = $slot->discardIfRequested($request, self::DISCARD) ? [] : $slot->values();
        if ($draft) {
            $reset['_query'][self::DISCARD] = $slot->discardProof(self::DISCARD);
        }

        $editor['action'] = $this->urls->getUrl(self::ROUTE . 'save', $this->parameters($entry, $flow, 'save'));
        $editor['reset'] = $this->urls->getUrl(self::ROUTE . 'edit', $reset);
        if ($draft) {
            // Values of a refused save: the form starts with unsaved changes.
            $editor['draft'] = true;
            foreach ($editor['groups'] as &$group) {
                foreach ($group['fields'] as &$field) {
                    $field = $this->restore($field, $draft);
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
        if (!$this->guard->accepts($request, Save::ADMIN_RESOURCE) || $request->isAjax()
            || !$this->authorization->isAllowed(Template::ADMIN_RESOURCE)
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

        $before = $this->guard->snapshot();
        $result = $proceed();
        if ($this->guard->succeeded($before)) {
            $this->slot($entry, $flow)->clear();
        } elseif ($result === null && $action->getResponse()->isRedirect() && $this->guard->failed($before)) {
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
        $this->slot($entry, $flow)->save($values);

        return $action->getResponse()->setRedirect($this->urls->getUrl(self::ROUTE . 'edit', $this->parameters($entry, $flow, 'edit')), 303);
    }

    private function flow(Http $request, array $entry, string $intent): ?string
    {
        return $this->drafts->signedFlow(
            $request,
            self::FLOW,
            self::PROOF,
            $intent,
            self::PROOF,
            (string) array_key_first($entry),
            (string) reset($entry)
        );
    }

    private function parameters(array $entry, string $flow, string $intent): array
    {
        return $entry + ['_query' => [self::FLOW => $flow, self::PROOF => $this->slot($entry, $flow)->sign($intent)]];
    }

    private function slot(array $entry, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, (string) array_key_first($entry), (string) reset($entry), $flow);
    }
}
