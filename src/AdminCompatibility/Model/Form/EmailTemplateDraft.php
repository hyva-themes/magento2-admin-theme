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
use Magento\Backend\Model\Session;
use Magento\Email\Controller\Adminhtml\Email\Template\Save;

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
        private readonly DraftStore $drafts,
        private readonly SaveGuard $guard,
        private readonly Session $session,
        private readonly array $extraFields = []
    ) {
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        if (!$this->guard->accepts($request, Save::ADMIN_RESOURCE) || $request->isAjax()) {
            return $proceed();
        }
        $value = $request->getParam('id');
        $id = is_scalar($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value) ? (int) $value : 0;
        $owner = $value === null ? $this->drafts->token($request->getPostValue(self::FLOW)) : ($id ?: null);
        if ($owner === null) {
            return $proceed();
        }

        $post = $request->getPostValue();
        if (!is_array($post)) {
            return $proceed();
        }
        $before = $this->guard->snapshot();
        $result = $proceed();
        if ($this->guard->succeeded($before)) {
            $this->slot($owner)->clear();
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

        $this->slot($owner)->save($values);
        $this->session->unsetData(self::STOCK);
        $request->setDispatched(true);

        return $subject->getResponse()->setRedirect($subject->getUrl('adminhtml/email_template/edit', $this->route($owner)), 303);
    }

    public function owner(int $id, mixed $flow): int|string
    {
        return $id ?: ($this->drafts->token($flow) ?? $this->drafts->newFlow());
    }

    public function route(int|string $owner, ?string $discard = null): array
    {
        $route = is_int($owner) ? ['id' => $owner] : ['_query' => [self::FLOW => $owner]];
        if ($discard !== null) {
            $route['_query'][self::DISCARD] = $discard;
        }

        return $route;
    }

    /**
     * The draft's values and the proof its discard link needs, or null when there is none (or it was just discarded).
     */
    public function get(int|string $owner, mixed $discard): ?array
    {
        $slot = $this->slot($owner);
        $proof = $slot->discardProof(self::DISCARD);
        if ($proof === null) {
            return null;
        }
        if (is_string($discard) && hash_equals($proof, $discard)) {
            $slot->clear();
            return null;
        }

        return ['values' => $slot->values(), 'discard' => $proof];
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

    private function slot(int|string $owner): DraftSlot
    {
        return $this->drafts->slot('hyva_admin_email_template_draft', $owner);
    }
}
