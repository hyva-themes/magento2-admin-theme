<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\AccountDraft;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Backend\Block\System\Account\Edit\FormFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Psr\Log\LoggerInterface;

class AccountPage implements RouteCapabilityInterface
{
    private const FORM_NAME = 'adminhtml.system.account.edit.form';
    private const FIELDS = [
        'username' => ['username', 'text'],
        'firstname' => ['firstname', 'text'],
        'lastname' => ['lastname', 'text'],
        'user_id' => ['user_id', 'hidden'],
        'email' => ['email', 'text'],
        'password' => ['password', 'password'],
        'confirmation' => ['password_confirmation', 'password'],
        'interface_locale' => ['interface_locale', 'select'],
        'current_password' => ['current_password', 'password'],
    ];

    private ?Form $prepared = null;
    private string $draftProof = '';
    private ?string $resetUrl = null;

    public function __construct(
        private readonly FormFactory $forms,
        private readonly AuthorizationInterface $authorization,
        private readonly LoggerInterface $logger,
        private readonly AccountDraft $draft
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        if (!$request instanceof Http || !$request->isGet() || LegacyFrame::isRequested($request)
            || !$this->authorization->isAllowed('Magento_Backend::myaccount')
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        try {
            // Magento's page names the form after its container; observers of rendered blocks (Adobe Commerce's
            // price permissions, for one) expect every block to have a name.
            $block = $this->forms->create()->setNameInLayout(self::FORM_NAME);
            // Magento prepares the form in its render lifecycle before evaluating the template.
            $block->setTemplate('')->toHtml();
            $form = $block->getForm();
            $id = $this->draft->accountId();
            if ($id && $form instanceof Form && $form->getMethod() === 'post'
                && $form->getAction() === $block->getUrl('adminhtml/system_account/save') && $this->supports($form)
                && (string) $form->getElement('user_id')->getValue() === (string) $id
            ) {
                $this->resetUrl = $this->draft->restore($request, $id, $form);
                $this->draftProof = $this->draft->proof($id);
                $this->prepared = $form;
            }
        } catch (\Throwable $error) {
            $this->logger->warning('Hyvä Admin could not prepare the account form.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?Form
    {
        return $this->prepared;
    }

    public function getDraftProof(): string
    {
        return $this->draftProof;
    }

    public function getResetUrl(): ?string
    {
        return $this->resetUrl;
    }

    private function supports(Form $form): bool
    {
        $remaining = self::FIELDS;
        foreach ($form->getElements() as $fieldset) {
            if ($fieldset->getType() !== 'fieldset' || $fieldset->getRenderer()) {
                return false;
            }
            foreach ($fieldset->getElements() as $field) {
                $id = $field->getId();
                if (($remaining[$id] ?? null) !== [$field->getName(), $field->getType()]
                    || $field->getRenderer() || $field->getBeforeElementHtml() || $field->getAfterElementHtml()
                    || $field->getData('data-validate') || $field->getOnchange() || $field->getOnclick() || $field->getStyle()
                ) {
                    return false;
                }
                if ($field->getType() === 'select' && !$this->supportsOptions($field->getValues())) {
                    return false;
                }
                $classes = preg_split('/\s+/', trim((string) $field->getClass()), -1, PREG_SPLIT_NO_EMPTY);
                if (array_diff($classes, [
                    'select', 'required-entry', 'validate-admin-password', 'validate-cpassword', 'validate-current-password',
                ])) {
                    return false;
                }
                unset($remaining[$id]);
            }
        }

        return $remaining === [];
    }

    private function supportsOptions(mixed $options): bool
    {
        if (!is_array($options)) {
            return false;
        }
        foreach ($options as $option) {
            if (!is_array($option) || !is_scalar($option['value'] ?? null) || !isset($option['label'])
                || array_diff(array_keys($option), ['value', 'label'])
            ) {
                return false;
            }
        }

        return true;
    }
}
