<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Observer;

use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Template;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\View\Page\Config;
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
        private readonly Config $pageConfig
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
        $block = $observer->getData('layout')->getBlock($name);
        if (!$block instanceof Template || $block->getTemplate() !== $module . '::admin/' . $template
            || ($block instanceof InterceptorInterface ? get_parent_class($block) : $block::class) !== Template::class
            || ($name === 'content' && !$block->getViewModel() instanceof PasswordConfig)
        ) {
            return;
        }

        $original = realpath($this->modules->getModuleDir(Dir::MODULE_VIEW_DIR, $module)
            . '/adminhtml/templates/admin/' . $template);
        if (!$original || realpath((string) $block->getTemplateFile()) !== $original) {
            return;
        }

        $block->setTemplate('Hyva_AdminShell::login/' . $template);
        $this->pageConfig->setMetadata('viewport', 'width=device-width, initial-scale=1');
        $this->pageConfig->addPageAsset('Hyva_AdminShell::css/fonts.css');
        $this->pageConfig->addPageAsset('Hyva_AdminShell::css/password-recovery.css');
    }
}
