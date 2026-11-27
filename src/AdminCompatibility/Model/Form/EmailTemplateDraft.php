<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Model\Session;
use Magento\Email\Controller\Adminhtml\Email\Template\Save;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;

class EmailTemplateDraft
{
    public const FLOW = 'hyva_admin_email_flow';
    public const DISCARD = 'hyva_admin_email_discard';
    public const STOCK = 'email_template_form_data';

    private const NATIVE = 'hyva_admin_email_template';
    private const FIELDS = [
        'template_code', 'template_subject', 'template_text', 'template_styles',
        'orig_template_code', 'orig_template_variables', 'template_variables', '_change_type_flag',
    ];

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $validator,
        private readonly ManagerInterface $messages,
        private readonly array $extraFields = []
    ) {
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        if (!$request instanceof Http || !$request->isPost() || $request->isAjax()
            || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE) || !$this->validator->validate($request)
            || $request->getPostValue('form_key') !== $request->getParam('form_key')
        ) {
            return $proceed();
        }
        $value = $request->getParam('id');
        $id = is_scalar($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value) ? (int) $value : 0;
        $owner = $value === null ? $this->flow($request->getPostValue(self::FLOW)) : ($id ?: null);
        if ($owner === null) {
            return $proceed();
        }

        $post = $request->getPostValue();
        if (!is_array($post)) {
            return $proceed();
        }
        $successes = $this->messages->getMessages()->getCountByType(MessageInterface::TYPE_SUCCESS);
        $result = $proceed();
        if ($this->messages->getMessages()->getCountByType(MessageInterface::TYPE_SUCCESS) > $successes) {
            $this->data->clear($this->key($owner));
            return $result;
        }
        if ($request->getFullActionName() !== 'adminhtml_email_template_new'
            || $request->getBeforeForwardInfo('route_name') !== 'adminhtml'
            || $request->getBeforeForwardInfo('controller_name') !== 'email_template'
            || $request->getBeforeForwardInfo('action_name') !== 'save'
            || !$this->session->getData(self::STOCK) || ($values = $this->values($post)) === null
        ) {
            return $result;
        }

        $this->data->set($this->key($owner), ['values' => $values, 'discard' => bin2hex(random_bytes(16))]);
        $this->session->unsetData(self::STOCK);
        $request->setDispatched(true);

        return $subject->getResponse()->setRedirect($subject->getUrl('adminhtml/email_template/edit', $this->route($owner)), 303);
    }

    public function owner(int $id, mixed $flow): int|string
    {
        return $id ?: ($this->flow($flow) ?? bin2hex(random_bytes(16)));
    }

    public function route(int|string $owner, ?string $discard = null): array
    {
        $route = is_int($owner) ? ['id' => $owner] : ['_query' => [self::FLOW => $owner]];
        if ($discard !== null) {
            $route['_query'][self::DISCARD] = $discard;
        }

        return $route;
    }

    public function get(int|string $owner, mixed $discard): ?array
    {
        $key = $this->key($owner);
        $draft = $this->data->get($key);
        if (!is_array($draft)) {
            return null;
        }
        if (is_string($discard) && hash_equals($draft['discard'], $discard)) {
            $this->data->clear($key);
            return null;
        }

        return $draft;
    }

    private function values(array $post): ?array
    {
        $fields = [...self::FIELDS, ...$this->extraFields];
        if (($post[self::NATIVE] ?? null) !== '1'
            || array_diff(array_keys($post), [...$fields, self::NATIVE, self::FLOW, 'form_key', 'variables'])
            || !in_array($post['_change_type_flag'] ?? null, ['', '1'], true)
            || array_diff(['template_code', 'template_subject', 'template_text'], array_keys($post))
        ) {
            return null;
        }
        $values = array_intersect_key($post, array_flip($fields));

        return array_filter($values, static fn (mixed $value): bool => !is_string($value)) ? null : $values;
    }

    private function flow(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{32}\z/', $value) ? $value : null;
    }

    private function key(int|string $owner): string
    {
        return 'hyva_admin_email_template_draft_' . $owner;
    }
}
