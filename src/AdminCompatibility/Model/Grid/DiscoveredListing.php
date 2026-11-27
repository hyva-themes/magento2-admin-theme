<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;

class DiscoveredListing implements SourceInterface
{
    private string $action = '';
    private ?string $resource = null;
    private ?UiListing $source = null;
    private ?string $component = null;
    private ?Page $page = null;
    private array $companions = [];

    public function recordController(string $action, ?string $resource): void
    {
        $this->action = $action;
        $this->resource = $resource;
        $this->source = null;
        $this->component = null;
        $this->page = null;
        $this->companions = [];
    }

    public function getResource(string $action): ?string
    {
        return $action === $this->action ? $this->resource : null;
    }

    public function prepare(string $component, UiListing $source, array $companions): void
    {
        $this->component = $component;
        $this->source = $source;
        $this->companions = $companions;
    }

    public function bind(Page $page, string $action): void
    {
        if ($action !== $this->action || $this->component === null || $this->page !== null) {
            return;
        }
        $this->page = $page;
        $page->addHandle([
            'hyva_admin_discovered_grid',
            'hyva_admin_grid_component_' . hash('sha256', $this->component),
        ]);
    }

    public function getReplacedElements(LayoutInterface $layout): array
    {
        return $this->page?->getLayout() === $layout ? $this->companions['replaced'] : [];
    }

    public function getGrid(): array
    {
        $grid = $this->source?->getGrid() ?? [];
        if (!$grid || !$this->page) {
            return [];
        }
        $grid['buttons'] = [...$grid['buttons'], ...$this->companions['buttons']];

        return $grid + [
            'listingLabel' => $this->page->getConfig()->getTitle()->getShortHeading() ?: __('Records'),
            'primaryColumn' => isset($grid['columns']['title']) ? 'title' : 'name',
            'beforeListing' => $this->companions['before'],
            'afterListing' => $this->companions['after'],
        ];
    }
}
