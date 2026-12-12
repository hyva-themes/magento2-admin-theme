<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Routing\NativeHandles;
use Hyva\AdminFoundation\Model\Routing\PostPageCapabilityInterface;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Model\Routing\RoutePreparationInitializerInterface;
use Hyva\AdminFoundation\Model\Routing\RouteRegistry;
use Hyva\AdminFoundation\Model\Routing\ThemeRequestFilterInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\Initial;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Layout\BuilderInterface;
use Magento\Theme\Model\View\Design;

class SelectTheme implements ResetAfterRequestInterface
{
    public const XML_PATH_ENABLED = 'admin/hyva_admin/enabled';
    public const XML_PATH_THEME = 'admin/hyva_admin/theme';
    public const XML_PATH_NATIVE_HANDLES = NativeHandles::XML_PATH;
    public const SHELL_THEME = 'adminhtml/Hyva/admin';
    public const LEGACY_PARAM = 'hyva_admin_legacy';
    // Opens Magento's page inside the compatibility shell, for workflows a native page hands over to Magento.
    public const COMPATIBILITY_PARAM = 'hyva_admin_compatibility';

    private bool $preparingRoute = false;
    private bool $initialized = false;
    private ?ThemeInterface $discoveredTheme = null;
    private string $discoveredAction = '';

    /**
     * @param ThemeRequestFilterInterface[] $themeRequestFilters
     * @param RoutePreparationInitializerInterface[] $routeInitializers
     */
    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly Http $request,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly ThemeProviderInterface $themes,
        private readonly ResetTheme $resetTheme,
        private readonly Initial $initialConfig,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly RouteRegistry $registry,
        private readonly NativeHandles $nativeHandles,
        private readonly array $routes = [],
        private readonly array $themeRequestFilters = [],
        private readonly array $routeInitializers = []
    ) {
    }

    public function _resetState(): void
    {
        $this->initialized = false;
        $this->preparingRoute = false;
        $this->discoveredTheme = null;
        $this->discoveredAction = '';
    }

    public function aroundSetDesignTheme(Design $subject, callable $proceed, mixed $theme, ?string $area = null): Design
    {
        if ($this->preparingRoute || ($area ?? $subject->getArea()) !== Area::AREA_ADMINHTML) {
            return $proceed($theme, $area);
        }

        $selected = $this->getTheme($theme);
        $usesReset = $selected && $this->resetTheme->matches($selected);
        $action = strtolower($this->request->getFullActionName());
        if ($this->isDiscoveredRoute() && $this->isShellRequest()) {
            return $proceed($this->discoveredTheme, $area);
        }

        $fallback = $usesReset ? $this->getLegacyTheme($subject) : $theme;
        if (!$this->isShellRequest()) {
            return $proceed($fallback, $area);
        }
        $initialDesign = null;
        $route = $this->routes[$action] ?? $this->registry->capability($action);
        if ($route === null && $this->registry->layout($action) === null && $this->isNativeHandlePage($action)) {
            $candidate = $this->getCandidateTheme();
            if ($candidate && $this->duringRoutePreparation(
                fn () => $this->nativeHandles->canRenderLayout($action, $candidate)
            )) {
                return $proceed($candidate, $area);
            }
            return $proceed($fallback, $area);
        }
        if ($route && $this->canUseShell($route)) {
            $candidate = $usesReset && $this->resetTheme->matches($selected, self::SHELL_THEME)
                ? $selected
                : $this->getTheme($this->config->getValue(self::XML_PATH_THEME));
            if ($candidate && $this->resetTheme->matches($candidate, self::SHELL_THEME)) {
                if (!$this->allowsTheme($candidate)) {
                    return $proceed($fallback, $area);
                }
                if (in_array($this->request->getParam(self::COMPATIBILITY_PARAM), ['1', 1], true)) {
                    $this->diagnostics->record('compatibility-page-requested');
                    return $proceed($fallback, $area);
                }
                $this->preparingRoute = true;
                try {
                    if (is_object($route) && !$subject->getDesignTheme()->getId()) {
                        // Prepared components read view.xml and resolve asset URLs before the page is rendered.
                        $initialDesign = $proceed($fallback, $area);
                    }
                    if ($this->prepareRoute($route, $candidate)) {
                        return $proceed($candidate, $area);
                    }
                    $this->diagnostics->record('route-preparation-rejected', is_object($route) ? [
                        'adapter' => $route::class,
                    ] : []);
                } finally {
                    $this->preparingRoute = false;
                }
            } else {
                $this->diagnostics->record('native-theme-unavailable');
            }
        }

        return $initialDesign ?? $proceed($fallback, $area);
    }

    public function duringRoutePreparation(callable $prepare): mixed
    {
        $previous = $this->preparingRoute;
        $this->preparingRoute = true;
        try {
            return $prepare();
        } finally {
            $this->preparingRoute = $previous;
        }
    }

    public function aroundIsCacheable(Layout $subject, callable $proceed): bool
    {
        // Magento builds the page when asked about cacheability. Preflight runs before its handles are ready.
        return !$this->preparingRoute && $proceed();
    }

    public function aroundBuild(BuilderInterface $subject, callable $proceed): mixed
    {
        // Form modifiers may create blocks on the page layout during preflight. Building it then would bind
        // its layout update to the provisional theme for the rest of the request, so defer the build.
        return $this->preparingRoute ? null : $proceed();
    }

    public function isKnownRoute(): bool
    {
        $action = strtolower($this->request->getFullActionName());
        return isset($this->routes[$action]) || $this->registry->hasCapability($action);
    }

    public function isEnabledRequest(): bool
    {
        return $this->request->isDispatched()
            && $this->config->isSetFlag(self::XML_PATH_ENABLED)
            && $this->session->isLoggedIn();
    }

    public function isDiscoveredRoute(): bool
    {
        return $this->discoveredTheme !== null
            && $this->discoveredAction === strtolower($this->request->getFullActionName());
    }

    public function getCandidateTheme(): ?ThemeInterface
    {
        if (!$this->request->isGet() || !$this->isShellRequest()) {
            return null;
        }
        $active = $this->getTheme($this->config->getValue('admin/system_admin_design/active_theme'));
        $theme = $active && $this->resetTheme->matches($active, self::SHELL_THEME)
            ? $active
            : $this->getTheme($this->config->getValue(self::XML_PATH_THEME));

        return $theme && $this->resetTheme->matches($theme, self::SHELL_THEME) && $this->allowsTheme($theme)
            ? $theme : null;
    }

    private function isNativeHandlePage(string $action): bool
    {
        if (!$this->nativeHandles->contains($action)) {
            return false;
        }

        $destination = $this->request->getHeader('Sec-Fetch-Dest');
        return (!$destination || $destination === 'document')
            && !$this->request->isAjax()
            && !$this->request->getHeader('X-Hyva-Admin-Grid');
    }

    private function allowsTheme(ThemeInterface $theme): bool
    {
        $action = strtolower($this->request->getFullActionName());
        foreach ($this->themeRequestFilters as $filter) {
            if (!$filter->allows($action, $theme)) {
                $this->diagnostics->record('theme-request-filter-declined', ['filter' => $filter::class]);
                return false;
            }
        }
        return true;
    }

    public function selectDiscoveredTheme(DesignInterface $design, ThemeInterface $theme): void
    {
        $this->discoveredTheme = $theme;
        $this->discoveredAction = strtolower($this->request->getFullActionName());
        $design->setDesignTheme($theme, Area::AREA_ADMINHTML);
    }

    private function canUseShell(string|RouteCapabilityInterface|ThemeRouteCapabilityInterface $route): bool
    {
        return $this->isShellRequest()
            && ($this->request->isGet()
                || ($this->request->isPost() && $route instanceof PostPageCapabilityInterface
                    && $route->acceptsPostPage($this->request)));
    }

    private function isShellRequest(): bool
    {
        return !in_array($this->request->getParam(self::LEGACY_PARAM), ['1', 1], true)
            && $this->isEnabledRequest();
    }

    private function prepareRoute(
        string|RouteCapabilityInterface|ThemeRouteCapabilityInterface $route,
        ThemeInterface $theme
    ): bool {
        if (!$this->initialized) {
            $this->initialized = true;
            foreach ($this->routeInitializers as $initializer) {
                if ($initializer instanceof RoutePreparationInitializerInterface) {
                    $initializer->beforeRoutePreparation();
                }
            }
        }
        return match (true) {
            $route instanceof ThemeRouteCapabilityInterface => $route->prepareForTheme($this->request, $theme),
            $route instanceof RouteCapabilityInterface => $route->prepare($this->request),
            default => $this->authorization->isAllowed($route),
        };
    }

    private function getLegacyTheme(Design $design): ThemeInterface|string|int
    {
        $defaults = $this->initialConfig->getData(ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
        $theme = $this->getTheme($defaults['admin']['system_admin_design']['active_theme'] ?? null);

        return $theme && !$this->resetTheme->matches($theme)
            ? $theme
            : $design->getConfigurationDesignTheme(Area::AREA_ADMINHTML);
    }

    private function getTheme(mixed $theme): ?ThemeInterface
    {
        $candidate = match (true) {
            $theme instanceof ThemeInterface => $theme,
            is_numeric($theme) => $this->themes->getThemeById($theme),
            is_string($theme) && $theme !== '' => $this->themes->getThemeByFullPath(Area::AREA_ADMINHTML . '/' . $theme),
            default => null,
        };

        return $candidate && $candidate->getId() && $candidate->getArea() === Area::AREA_ADMINHTML
            ? $candidate
            : null;
    }
}
