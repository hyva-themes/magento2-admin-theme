<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Block\Widget\Grid;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Psr\Log\LoggerInterface;

class LegacyListing implements SourceInterface, ThemeRouteCapabilityInterface
{
    private array $grid = [];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $translator,
        private readonly LoggerInterface $logger,
        private readonly string $blockName,
        private readonly string $resource,
        private readonly string $pageLayout = 'admin-1column',
        private readonly ?LegacyGridContextInterface $context = null,
        private readonly string $gridClass = Grid::class,
        private readonly array $routeIdParameters = []
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if ($this->grid) {
            return true;
        }
        if (!$request instanceof Http || !$this->authorization->isAllowed($this->resource) || $request->getParam('ajax')) {
            return false;
        }

        try {
            $read = fn (): ?array => $this->readGrid($request, $theme);
            $this->grid = ($this->context ? $this->context->prepare($read) : $read()) ?? [];
        } catch (LocalizedException | \InvalidArgumentException $exception) {
            $this->logger->debug('Cannot translate PHP grid ' . $this->blockName, ['exception' => $exception]);
            return false;
        }

        return $this->grid !== [];
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    private function readGrid(Http $request, ThemeInterface $theme): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_legacy_grid']);
        $update->load([$this->pageLayout, 'default', $request->getFullActionName()]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $block = $layout->getBlock($this->blockName);

        if (!$block instanceof Grid || $this->baseClass($block) !== $this->gridClass) {
            return null;
        }
        if (!$this->supportsLayout($layout, $block)) {
            return null;
        }

        $routeParams = [];
        foreach ($this->routeIdParameters as $name) {
            $id = $request->getParam($name);
            if ($id === null) {
                continue;
            }
            if (!(is_string($id) || is_int($id)) || !preg_match('/\A[1-9]\d{0,9}\z/', (string) $id)) {
                return null;
            }
            $routeParams[$name] = (string) $id;
        }

        $prepared = $this->translator->prepare($block, $request, $routeParams);

        return $prepared === null ? null : $prepared + ['routeParams' => $routeParams];
    }

    protected function supportsLayout(LegacyLayout $layout, Grid $grid): bool
    {
        $name = $grid->getNameInLayout();
        $parent = $layout->getParentName($name);

        return $parent && !array_diff($layout->getChildNames($parent), [$name]);
    }

    private function baseClass(object $block): string
    {
        return $block instanceof InterceptorInterface ? get_parent_class($block) : $block::class;
    }
}
