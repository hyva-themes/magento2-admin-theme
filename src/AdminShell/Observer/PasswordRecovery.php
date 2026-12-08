<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Observer;

use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Template;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Filesystem\Io\File as FileIo;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader;
use Magento\User\ViewModel\PasswordConfig;

class PasswordRecovery implements ObserverInterface
{
    private const FORMS = [
        'adminhtml_auth_login' => ['admin.login', 'Magento_Backend', 'login.phtml'],
        'adminhtml_auth_forgotpassword' => ['forgotpassword.content', 'Magento_User', 'forgotpassword.phtml'],
        'adminhtml_auth_resetpassword' => ['content', 'Magento_User', 'resetforgottenpassword.phtml'],
    ];

    public function __construct(
        private readonly Http $request,
        private readonly ScopeConfigInterface $config,
        private readonly Reader $modules,
        private readonly File $file,
        private readonly FileIo $fileIo
    ) {
    }

    public function execute(Observer $observer): void
    {
        $form = self::FORMS[$observer->getData('full_action_name')] ?? null;
        if (!$form || !$this->config->isSetFlag(SelectTheme::XML_PATH_ENABLED)
            || in_array($this->request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
        ) {
            return;
        }

        [$name, $module, $template] = $form;
        $layout = $observer->getData('layout');
        $block = $layout->getBlock($name);
        if (!$block instanceof Template || $block->getTemplate() !== $module . '::admin/' . $template
            || ($block instanceof InterceptorInterface ? get_parent_class($block) : $block::class) !== Template::class
            || ($name === 'content' && !$this->hasPasswordConfig($block))
        ) {
            return;
        }

        $original = $this->file->getRealPath($this->modules->getModuleDir(Dir::MODULE_VIEW_DIR, $module)
            . '/adminhtml/templates/admin/' . $template);
        if (!$original || $this->file->getRealPath((string) $block->getTemplateFile()) !== $original) {
            return;
        }

        if ($name === 'admin.login' && array_diff($layout->getChildNames('form.buttons'), [
            'adminhtml_auth_login_buttons', 'adminhtml_auth_login_forgotpassword',
        ])) {
            return;
        }

        $block->setData('hyva_auth_view', $name === 'admin.login' ? 'sign-in' : $this->fileIo->getPathInfo($template)['filename']);
    }

    private function hasPasswordConfig(Template $block): bool
    {
        $viewModel = $block->getViewModel();
        // Magento 2.4.6 has no PasswordConfig view model, so its reset form has none.
        return $viewModel instanceof PasswordConfig || ($viewModel === null && !class_exists(PasswordConfig::class));
    }
}
