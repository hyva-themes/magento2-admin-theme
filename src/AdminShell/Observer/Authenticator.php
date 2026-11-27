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
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader;
use Magento\TwoFactorAuth\Block\Configure as ProviderConfiguration;
use Magento\TwoFactorAuth\Block\Provider\Google\Auth;
use Magento\TwoFactorAuth\Block\Provider\Google\Configure;
use Magento\TwoFactorAuth\Block\Provider\Google\VerifyIdentity;
use Magento\TwoFactorAuth\Block\Provider\U2fKey\Auth as SecurityKeyAuth;
use Magento\TwoFactorAuth\Block\Provider\U2fKey\Configure as SecurityKeyConfigure;
use Magento\TwoFactorAuth\Block\Provider\U2fKey\VerifyIdentity as SecurityKeyVerifyIdentity;
use Magento\TwoFactorAuth\ViewModel\ProviderSelection;

class Authenticator implements ObserverInterface
{
    private const FORMS = [
        'tfa_google_auth' => [Auth::class, 'provider/auth', 'tfa-auth'],
        'tfa_google_configure' => [Configure::class, 'provider/configure', 'tfa-configure'],
        'tfa_google_verifyidentity' => [VerifyIdentity::class, 'provider/auth', 'tfa-auth'],
        'tfa_tfa_configure' => [ProviderConfiguration::class, 'configure', null],
        'tfa_tfa_providerselection' => [Template::class, 'providerselection', null],
        'tfa_tfa_requestconfig' => [Template::class, 'request_config', null],
        'tfa_u2f_auth' => [SecurityKeyAuth::class, 'provider/auth', 'tfa-auth'],
        'tfa_u2f_configure' => [SecurityKeyConfigure::class, 'provider/configure', 'tfa-configure'],
        'tfa_u2f_verifyidentity' => [SecurityKeyVerifyIdentity::class, 'provider/auth', 'tfa-auth'],
    ];

    public function __construct(
        private readonly Http $request,
        private readonly ScopeConfigInterface $config,
        private readonly Reader $modules,
        private readonly File $file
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

        [$class, $template, $component] = $form;
        $block = $observer->getData('layout')->getBlock('content');
        if (!$block instanceof $class
            || $block->getTemplate() !== 'Magento_TwoFactorAuth::tfa/' . $template . '.phtml'
            || ($block instanceof InterceptorInterface ? get_parent_class($block) : $block::class) !== $class
        ) {
            return;
        }

        $original = $this->file->getRealPath($this->modules->getModuleDir(Dir::MODULE_VIEW_DIR, 'Magento_TwoFactorAuth')
            . '/adminhtml/templates/tfa/' . $template . '.phtml');
        if (!$original || $this->file->getRealPath((string) $block->getTemplateFile()) !== $original) {
            return;
        }

        if ($block instanceof ProviderConfiguration) {
            $block->setData('hyva_auth_view', 'authenticator-configuration');
        } elseif ($template === 'request_config') {
            $block->setData('hyva_auth_view', 'authenticator-request-configuration');
        } elseif ($component === null) {
            if (!$block->getViewModel() instanceof ProviderSelection) {
                return;
            }
            $block->setData('hyva_auth_view', 'authenticator-providers');
        } elseif ($block instanceof SecurityKeyConfigure || $block instanceof SecurityKeyAuth
            || $block instanceof SecurityKeyVerifyIdentity
        ) {
            $securityKey = $this->prepareSecurityKey($block, $component);
            if ($securityKey === null) {
                return;
            }
            $block->setData('hyva_security_key', $securityKey)->setData('hyva_auth_view', 'security-key');
        } else {
            $auth = $this->prepareChallenge($block, $component);
            if ($auth === null) {
                return;
            }
            $auth['verifyIdentity'] = $block instanceof VerifyIdentity;
            $block->setData('hyva_authenticator', $auth)->setData('hyva_auth_view', 'authenticator');
        }
    }

    private function prepareSecurityKey(
        SecurityKeyConfigure|SecurityKeyAuth|SecurityKeyVerifyIdentity $block,
        string $component
    ): ?array {
        $enrollment = $block instanceof SecurityKeyConfigure;
        $verifyIdentity = $block instanceof SecurityKeyVerifyIdentity;
        $operation = $enrollment ? 'configure' : 'auth';
        $postAction = $verifyIdentity ? 'verifyidentitypost' : $operation . 'post';
        $layout = json_decode((string) $block->getJsLayout(), true);
        $auth = $layout['components'][$component] ?? null;
        $publicKey = $enrollment ? ($auth['registerData']['publicKey'] ?? null)
            : ($auth['authenticateData']['credentialRequestOptions'] ?? null);
        if (!is_array($auth) || array_keys($layout) !== ['components']
            || array_keys($layout['components']) !== [$component]
            || ($auth['component'] ?? null) !== 'Magento_TwoFactorAuth/js/u2fkey/' . $operation
            || ($auth['postUrl'] ?? null) !== $block->getUrl('*/*/' . $postAction) || count($auth) !== 5
            || !is_string($auth['successUrl'] ?? null) || $auth['successUrl'] === ''
            || !is_string($auth['touchImageUrl'] ?? null) || $auth['touchImageUrl'] === ''
            || !is_array($publicKey['challenge'] ?? null)
        ) {
            return null;
        }
        if ($enrollment ? !is_array($publicKey['user']['id'] ?? null) : !is_array($publicKey['allowCredentials'] ?? null)) {
            return null;
        }
        foreach ($enrollment ? [] : $publicKey['allowCredentials'] as $credential) {
            if (!is_array($credential['id'] ?? null)) {
                return null;
            }
        }

        return ['publicKey' => $publicKey, 'enrollment' => $enrollment, 'verifyIdentity' => $verifyIdentity] + $auth;
    }

    private function prepareChallenge(Template $block, string $component): ?array
    {
        $layout = json_decode((string) $block->getJsLayout(), true);
        $auth = $layout['components'][$component] ?? null;
        $required = ['component', 'postUrl', 'successUrl'];
        if ($block instanceof Configure) {
            array_push($required, 'template', 'qrCodeUrl', 'secretCode');
        }
        if (!is_array($auth) || array_keys($layout) !== ['components']
            || array_keys($layout['components']) !== [$component]
            || ($auth['component'] ?? null) !== 'Magento_TwoFactorAuth/js/google/auth'
            || count($auth) !== count($required)
        ) {
            return null;
        }
        foreach ($required as $key) {
            if (!is_string($auth[$key] ?? null) || $auth[$key] === '') {
                return null;
            }
        }
        if ($block instanceof Configure && ($auth['template'] !== 'Magento_TwoFactorAuth/google/configure'
                || $auth['qrCodeUrl'] !== $block->getUrl('*/*/qr'))
        ) {
            return null;
        }

        return $auth;
    }
}
