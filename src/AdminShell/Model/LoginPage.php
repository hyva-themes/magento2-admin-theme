<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Magento\Backend\Block\Template;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Messages;
use Magento\Framework\View\LayoutFactory;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Result\Page;
use Magento\Store\Model\ScopeInterface;

class LoginPage
{
    public const FORMS = [
        'adminhtml_auth_login' => 'admin.login',
        'adminhtml_auth_forgotpassword' => 'forgotpassword.content',
        'adminhtml_auth_resetpassword' => 'content',
        'tfa_google_auth' => 'content',
        'tfa_google_configure' => 'content',
        'tfa_google_verifyidentity' => 'content',
        'tfa_tfa_configure' => 'content',
        'tfa_tfa_providerselection' => 'content',
        'tfa_tfa_requestconfig' => 'content',
        'tfa_u2f_auth' => 'content',
        'tfa_u2f_configure' => 'content',
        'tfa_u2f_verifyidentity' => 'content',
    ];

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly LayoutFactory $layouts,
        private readonly LoginCaptcha $captcha,
        private readonly LoginRecaptcha $recaptcha
    ) {
    }

    public function prepare(Page $page, string $action): ?Template
    {
        $layout = $page->getLayout();
        $name = self::FORMS[$action];
        $original = $layout->getBlock($name);
        $view = $original ? $original->getData('hyva_auth_view') : null;
        $verification = str_starts_with($action, 'tfa_');
        $content = $verification ? [$name, 'messages', 'logout.link'] : [$name, 'messages'];
        if (!is_string($view) || array_diff($layout->getChildNames('login.content'), $content)) {
            return null;
        }

        $challengeForm = $view === 'sign-in' || $view === 'forgotpassword';
        $captcha = $recaptcha = [];
        if ($challengeForm) {
            if (array_diff($layout->getChildNames('form.additional.info'), ['captcha', 'recaptcha'])) {
                return null;
            }
            $forgot = $view === 'forgotpassword';
            $recaptcha = $this->recaptcha->prepare($layout, $forgot);
            if ($recaptcha === null) {
                return null;
            }
            $captcha = $this->captcha->prepare($layout, $forgot);
            if ($captcha === null) {
                return null;
            }
        }

        $standalone = $this->layouts->create(['cacheable' => false]);
        $document = $standalone->addBlock(Template::class, 'hyva.admin.auth.document')
            ->setTemplate('Hyva_AdminShell::login/root.phtml')
            ->addData([
                'language' => $page->getConfig()->getElementAttribute(Config::ELEMENT_TYPE_HTML, 'lang'),
                'direction' => $page->getConfig()->getElementAttribute(Config::ELEMENT_TYPE_HTML, 'dir'),
                'view' => $view,
                'verification' => $verification,
                'captcha' => (bool) $captcha,
                'recaptcha' => (bool) $recaptcha,
            ]);
        $card = $standalone->addBlock(Template::class, 'hyva.admin.auth.card', $document->getNameInLayout(), 'card')
            ->setTemplate('Hyva_AdminShell::login/card.phtml');

        $messages = $layout->getBlock('messages');
        if ($messages instanceof Messages) {
            $standalone->addBlock(Messages::class, 'hyva.admin.auth.messages', $card->getNameInLayout(), 'messages')
                ->setMessages($messages->getMessageCollection());
        }

        if ($verification) {
            $card->setData('verification_block', $original->setTemplate('Hyva_AdminShell::login/' . $view . '.phtml'));
        } else {
            $form = $standalone->addBlock(Template::class, 'hyva.admin.auth.form', $card->getNameInLayout(), 'form')
                ->setTemplate('Hyva_AdminShell::login/' . $view . '.phtml')
                ->setData('hyva_login', $this);

            if ($view !== 'sign-in') {
                $standalone->addBlock(Template::class, 'hyva.admin.auth.back', $form->getNameInLayout(), 'back')
                    ->setTemplate('Hyva_AdminShell::login/back.phtml');
            }
            if ($view === 'resetforgottenpassword') {
                $form->addData([
                    'view_model' => $original->getViewModel(),
                    'user_id' => $original->getUserId(),
                    'reset_password_link_token' => $original->getResetPasswordLinkToken(),
                ]);
            }

            foreach (['captcha' => $captcha, 'recaptcha' => $recaptcha] as $alias => $challenge) {
                if ($challenge) {
                    $standalone->addBlock(Template::class, 'hyva.admin.auth.' . $alias, $form->getNameInLayout(), $alias)
                        ->setTemplate('Hyva_AdminShell::login/' . $alias . '.phtml')
                        ->setData('challenge', $challenge);
                }
            }
        }

        return $document;
    }

    public function getStoreName(): string
    {
        return trim((string) $this->config->getValue('general/store_information/name', ScopeInterface::SCOPE_STORE));
    }
}
