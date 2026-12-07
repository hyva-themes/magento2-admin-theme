<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Customer\Activity;
use Hyva\AdminCompatibility\Model\Customer\CurrentAccount;
use Hyva\AdminCompatibility\Model\Customer\FormDraft;
use Hyva\AdminCompatibility\Model\Customer\LegacySections;
use Magento\Backend\Model\Session;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Controller\Adminhtml\Index\Save;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;

/**
 * Saves a module's customer tab (Store Credit, Reward Points) through Magento's customer save.
 *
 * Magento's single customer form posts every tab with the account. A native tab posts only its own fields (and the
 * untouched fields of the other tabs); this sends the stored account with them, so Magento's save and the module's
 * save observers run exactly as for the original form while the account stays unchanged.
 */
class CustomerSectionSave
{
    public function __construct(
        private readonly LegacySections $sections,
        private readonly FormDraft $drafts,
        private readonly CurrentAccount $account,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly CustomerRepositoryInterface $customers,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): ResultInterface
    {
        $request = $action->getRequest();
        $post = $request->getPostValue();
        $view = $request instanceof Http ? $request->getUserParam(Activity::VIEW) : null;
        $section = is_string($view) ? $this->sections->section($view) : null;
        if ($section === null && !isset($post[LegacySections::PROOF])) {
            return $proceed();
        }

        $input = $post['customer'] ?? null;
        $id = is_array($input) ? $this->positiveId($input['entity_id'] ?? null) : null;
        if ($section === null || !$id || !$this->validRequest($request, $post, $id, (string) $view, $section)) {
            return $this->reject($id, is_string($view) ? $view : '');
        }

        $previous = $this->session->getCustomerFormData();
        $this->session->unsCustomerFormData();
        try {
            $request->setPostValue('customer', $this->account->post($this->customers->getById($id)));
            return $proceed();
        } catch (NoSuchEntityException) {
            return $this->reject();
        } finally {
            $request->setPostValue('customer', $input);
            $this->session->setCustomerFormData($previous);
        }
    }

    private function validRequest(Http $request, array $post, int $id, string $view, array $section): bool
    {
        $proof = $post[LegacySections::PROOF] ?? null;
        $resource = (string) ($section['resource'] ?? '');

        return $request->isPost() && $this->formKey->validate($request)
            && $this->authorization->isAllowed(Save::ADMIN_RESOURCE)
            && ($resource === '' || $this->authorization->isAllowed($resource))
            && ($post['form_key'] ?? null) === $request->getParam('form_key')
            && array_keys($post['customer']) === ['entity_id']
            && !array_diff(array_keys($post), ['customer', 'form_key', 'back', LegacySections::PROOF, ...$this->sections->groups()])
            && $this->sections->validGroups($post)
            && is_string($proof) && hash_equals($this->drafts->sectionProof($id, $view), $proof)
            && ($post['back'] ?? null) === '1' && $request->getParam('back') === '1'
            && $request->getParam('customer') === $post['customer'];
    }

    private function positiveId(mixed $value): ?int
    {
        return (is_string($value) || is_int($value)) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value)
            ? (int) $value : null;
    }

    private function reject(?int $id = null, string $view = ''): ResultInterface
    {
        $this->messages->addErrorMessage(__('The form changed or expired. Review the current values and try again.'));
        $response = $this->redirects->create();
        return $id && $view !== '' ? $response->setPath('customer/index/edit', ['id' => $id, Activity::VIEW => $view])
            : $response->setPath('customer/index/index');
    }
}
