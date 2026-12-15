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
use Magento\Theme\Block\Html\Title;

class DiscoveredListing implements SourceInterface
{
    /** @var string The controller action dispatched in this request */
    private string $action = '';
    /** @var string|null The ACL resource of that controller */
    private ?string $resource = null;
    /** @var array{0: string, 1: ?string}|null The controller dispatched before this one in the same request */
    private ?array $previous = null;
    /** @var array The grid prepared from the controller's listing component */
    private array $grid = [];
    /** @var string|null The listing UI component's name */
    private ?string $component = null;
    /** @var Page|null The result page the listing is bound to */
    private ?Page $page = null;
    /** @var array Companion blocks of the listing: replaced, native, before, after and buttons */
    private array $companions = [];

    /**
     * Takes extra layout handles and presentation settings, both by listing component name.
     *
     * @param array<string,string> $handles Listing component => layout handle added to its page.
     * @param array<string,array> $presentation Listing component => how its grid presents rows.
     */
    public function __construct(
        private readonly array $handles = [],
        private readonly array $presentation = []
    ) {
    }

    /**
     * Remembers the controller dispatched in this request and forgets any listing prepared for the previous one.
     *
     * @param string $action
     * @param string|null $resource The controller's ACL resource.
     * @return void
     */
    public function recordController(string $action, ?string $resource): void
    {
        // A forward dispatches a second controller in the same request; remember the one that forwarded.
        $this->previous = $this->action !== '' ? [$this->action, $this->resource] : null;
        $this->action = $action;
        $this->resource = $resource;
        $this->grid = [];
        $this->component = null;
        $this->page = null;
        $this->companions = [];
    }

    /**
     * True when the given action is the controller recorded for this request.
     *
     * @param string $action
     * @return bool
     */
    public function hasController(string $action): bool
    {
        return $action !== '' && $action === $this->action;
    }

    /**
     * The ACL resource of the recorded controller, when it was $action.
     *
     * @param string $action
     * @return string|null
     */
    public function getResource(string $action): ?string
    {
        return $action === $this->action ? $this->resource : null;
    }

    /**
     * The ACL resource of the controller that forwarded to the current one, when it was $action.
     *
     * @param string $action
     * @return string|null
     */
    public function getForwardingResource(string $action): ?string
    {
        return $this->previous !== null && $this->previous[0] === $action ? $this->previous[1] : null;
    }

    /**
     * Keeps the grid translated from a listing component and its companion blocks for the page.
     *
     * @param string $component
     * @param array $grid
     * @param array $companions
     * @return void
     */
    public function prepare(string $component, array $grid, array $companions): void
    {
        $this->component = $component;
        $this->grid = $grid;
        $this->companions = $companions;
    }

    /**
     * Adds the native grid's layout handles to the page of the controller that prepared a listing.
     *
     * @param Page $page
     * @param string $action
     * @return void
     */
    public function bind(Page $page, string $action): void
    {
        if ($action !== $this->action || $this->component === null || $this->page !== null) {
            return;
        }
        $this->page = $page;
        $handles = ['hyva_admin_discovered_grid'];
        if (!empty($this->grid['inlineEdit'])) {
            $handles[] = 'hyva_admin_grid_inline_edit';
        }
        if (($this->grid['filters']['asset_id']['type'] ?? null) === 'remoteSelect') {
            $handles[] = 'hyva_admin_grid_asset_filter';
        }
        if (isset($this->handles[$this->component])) {
            $handles[] = $this->handles[$this->component];
        }
        if (preg_match('/^[a-zA-Z0-9_]+$/D', $this->component)) {
            $handles[] = 'hyva_' . $this->component;
        }
        $handles[] = 'hyva_admin_grid_component_' . hash('sha256', $this->component);
        $native = $this->companions['native'] ?? [];
        if ($native || count($this->companions['replaced']) > 1) {
            // The layout cache is shared across roles with different visible companion blocks.
            $handles[] = 'hyva_admin_grid_companions_' . hash('sha256', json_encode([
                $this->companions['replaced'], $native,
            ], JSON_THROW_ON_ERROR));
        }
        $page->addHandle($handles);
    }

    /**
     * The layout elements the native grid replaces, for the bound page's layout only.
     *
     * @param LayoutInterface $layout
     * @return array
     */
    public function getReplacedElements(LayoutInterface $layout): array
    {
        return $this->page?->getLayout() === $layout ? $this->companions['replaced'] : [];
    }

    /**
     * The companion blocks that render natively around the grid, for the bound page's layout only.
     *
     * @param LayoutInterface $layout
     * @return array
     */
    public function getNativeCompanions(LayoutInterface $layout): array
    {
        return $this->page?->getLayout() === $layout ? ($this->companions['native'] ?? []) : [];
    }

    /**
     * The prepared grid with its companion buttons, listing label, presentation and primary column.
     *
     * @return array Empty until a listing is prepared and bound to a page.
     */
    public function getGrid(): array
    {
        $grid = $this->grid;
        if (!$grid || !$this->page) {
            return [];
        }
        $grid['buttons'] = [...($grid['buttons'] ?? []), ...$this->companions['buttons']];

        $title = $this->page->getLayout()->getBlock('page.title');
        $heading = $title instanceof Title
            ? $title->getPageHeading()
            : $this->page->getConfig()->getTitle()->getShortHeading();

        return $grid + [
            'listingLabel' => $heading ?: __('Records'),
            'presentation' => $this->presentation[$this->component] ?? [],
            'primaryColumn' => $this->primaryColumn($grid['columns']),
            'beforeListing' => $this->companions['before'],
            'afterListing' => $this->companions['after'],
        ];
    }

    /**
     * The column that names a row: title or name first, else a known identifier or the first text column.
     *
     * @param array<string,array> $columns
     * @return string
     */
    private function primaryColumn(array $columns): string
    {
        // The record's title or name leads, even when the module renders it as HTML (a name with a note under it).
        foreach (['title', 'name'] as $name) {
            if (($columns[$name]['visible'] ?? true)
                && in_array($columns[$name]['cell'] ?? null, ['text', 'link', 'html'], true)
            ) {
                return $name;
            }
        }
        $names = array_keys(array_filter($columns, static fn (array $column): bool =>
            ($column['visible'] ?? true) && in_array($column['cell'], ['text', 'link'], true)));
        foreach (['title', 'name', 'increment_id', 'username', 'email', 'identifier', ...$names] as $name) {
            if (in_array($name, $names, true) && $name !== 'id'
                && ($name === 'increment_id' || !str_ends_with($name, '_id'))
            ) {
                return $name;
            }
        }
        return $names[0] ?? '';
    }
}
