<?php

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config;
use Magento\Store\Model\ScopeInterface;

/**
 * Prepares a sign-in screen (sign in, password reset, two-step verification): it drops every stylesheet the
 * page collected and links the sign-in screens' own stylesheet straight from the head, outside the asset
 * collection, so CSS merging and bundling never include it and nothing else loads alongside it.
 */
class LoginPage
{
    public function __construct(
        private readonly Config $pageConfig,
        private readonly ScopeConfigInterface $config
    ) {
    }

    public function prepare(LayoutInterface $layout): void
    {
        $this->pageConfig->setMetadata('viewport', 'width=device-width, initial-scale=1');
        $assets = $this->pageConfig->getAssetCollection();
        foreach ($assets->getAll() as $identifier => $asset) {
            if ($asset->getContentType() === 'css') {
                $assets->remove($identifier);
            }
        }
        $this->pageConfig->addPageAsset('Hyva_AdminShell::js/login.js', ['attributes' => ['defer' => 'defer']]);
        if (!$layout->getBlock('hyva.admin.login.styles') && $layout->getBlock('head.additional')) {
            $layout->addBlock(Template::class, 'hyva.admin.login.styles', 'head.additional')
                ->setTemplate('Hyva_AdminShell::login/styles.phtml');
        }
    }

    /**
     * The shop's name for "Sign in to …", from Stores > Configuration > General > Store Information.
     */
    public function getStoreName(): string
    {
        return trim((string) $this->config->getValue('general/store_information/name', ScopeInterface::SCOPE_STORE));
    }
}
