<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Design\Configuration;
use Hyva\AdminCompatibility\Model\Design\ConfigurationDraft;
use Hyva\AdminCompatibility\Model\Grid\LayoutProbe;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ScopeValidatorInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\Theme\Block\Adminhtml\Design\Config\Edit\Scope;
use Psr\Log\LoggerInterface;

class DesignConfigurationPage implements ThemeRouteCapabilityInterface, ArgumentInterface, PageHooksInterface
{
    private const ACTION = 'theme_design_config_edit';
    private ?array $prepared = null;

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly ScopeValidatorInterface $scopeValidator,
        private readonly ConfigurationDraft $draft,
        private readonly DesignInterface $design,
        private readonly LayoutProbe $probe,
        private readonly Configuration $configuration,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if ($isView || $this->request->getFullActionName() !== self::ACTION) {
            return null;
        }
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->prepared !== null ? [$isView, ['isIsolated' => true] + $arguments] : null;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax()
            || $request->getFullActionName() !== self::ACTION
            || !$this->authorization->isAllowed(ConfigurationDraft::RESOURCE)
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }
        $scope = $request->getParam('scope');
        $scopeId = $request->getParam('scope_id');
        if ($scope === 'default' && $scopeId === null) {
            $scopeId = 0;
        }
        if (!in_array($scope, ['default', 'websites', 'stores'], true)
            || (!is_string($scopeId) && !is_int($scopeId)) || !ctype_digit((string) $scopeId)
            || !$this->scopeValidator->isValidScope($scope, $scopeId)
            || $this->draft->hasStockDraft($scope, (int) $scopeId)
        ) {
            return false;
        }

        try {
            $layout = $this->probe->build(
                $theme,
                'hyva_admin_design_configuration_edit',
                ['admin-1column', 'default', self::ACTION]
            );
            $block = $layout->getBlock('design.config.edit.scope');
            if ($layout->getChildNames('content') !== [Configuration::FORM_NAMESPACE]
                || !StockClass::is($block, Scope::class)
                || $block->getTemplate() !== 'Magento_Theme::design/config/edit/scope.phtml'
                || $layout->getChildNames('design.config.edit.scope')
            ) {
                return false;
            }
            $prepared = $this->configuration->prepare($scope, (int) $scopeId, (string) $block->getScopeTitle());
            if ($prepared !== null) {
                $this->prepared = $this->draft->restore($prepared, $request->getQueryValue(ConfigurationDraft::DISCARD));
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento design configuration.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }
}
