<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Grid\ListingExtensions;
use Hyva\AdminCompatibility\Model\Grid\ListingInput;
use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Bookmark;
use Magento\Ui\Component\Filters;
use Magento\Ui\Component\Filters\Type\Search;
use Magento\Ui\Component\Listing;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\Paging;

class OriginalListingState
{
    public function __construct(
        private readonly UiBookmarks $bookmarks,
        private readonly ListingExtensions $extensions,
        private readonly ListingInput $input,
        private readonly RequestInterface $request,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function beforeRender(Listing $listing, string $contentType = ''): void
    {
        $namespace = $listing->getContext()->getNamespace();
        $native = $this->bookmarks->listingRequest($namespace);
        // Hyvä Admin's Original Magento page link hands its grid state to Magento's grid.
        $legacy = in_array($this->request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
            && $this->currentTheme->isSwitchedOn();
        if (($contentType !== '' && $contentType !== 'html') || (!$legacy && $native === null)) {
            return;
        }

        $hasQuery = array_intersect_key($this->request->getParams(), array_flip(['search', 'filters', 'sorting', 'paging']));
        $selected = $this->bookmarks->selectedColumns($this->request);
        if (!$hasQuery && $selected === null && $this->request->getParam(UiBookmarks::VIEW) === null) {
            return;
        }
        if ($native === null && !$this->inPageContent($listing, $namespace)) {
            return;
        }
        $controls = $this->controls($listing);
        $columns = $controls[Columns::class] ?? null;
        if (!$columns) {
            return;
        }

        $bookmark = $controls[Bookmark::class] ?? null;
        $view = $bookmark ? $this->bookmarks->read($bookmark, $this->request, $namespace) : [];
        if ($bookmark && !$view) {
            return;
        }
        $adapters = $native['adapters'] ?? $this->extensions->filters($namespace);
        $query = $hasQuery
            ? $this->input->normalise($this->request, $adapters, $native['pageSize'] ?? 20, allowSelections: true)
            : null;
        if ($hasQuery && $query === null) {
            return;
        }
        foreach ($query['filters'] ?? [] as $key => $value) {
            if (isset($adapters[$key]) && !$adapters[$key]->isAllowed()) {
                unset($query['filters'][$key]);
            }
        }

        $filters = $controls[Filters::class] ?? null;
        $data = $this->bookmarks->originalState($view['data'] ?? [], $columns, $filters, $query, $selected, $adapters);
        if ($query !== null) {
            if ($filters) {
                $this->setValues($filters, ['hyvaRequestApplied' => true] + $data['filters']);
            }
            if ($search = $controls[Search::class] ?? null) {
                $this->setValues($search, ['hyvaRequestApplied' => true] + $data['search']);
            }
        }
        if ($bookmark) {
            $this->setBookmark($bookmark, ['activeIndex' => $view['index'], UiBookmarks::CURRENT => $data]);
            return;
        }

        foreach ($columns->getChildComponents() as $key => $column) {
            if (isset($data['columns'][$key])) {
                $column->setData('config', $data['columns'][$key] + $column->getConfiguration());
            }
        }
        if ($query !== null && ($paging = $controls[Paging::class] ?? null)) {
            $config = $paging->getConfiguration();
            $config['sizesConfig']['value'] = $data['paging']['pageSize'];
            $paging->setData('config', $data['paging'] + $config);
        }
    }

    private function inPageContent(Listing $listing, string $namespace): bool
    {
        $layout = $listing->getContext()->getPageLayout();
        while ($namespace = $layout->getParentName($namespace)) {
            if ($namespace === 'content') {
                return true;
            }
        }
        return false;
    }

    private function controls(UiComponentInterface $parent): array
    {
        $controls = [];
        foreach ($parent->getChildComponents() as $child) {
            foreach ([Bookmark::class, Columns::class, Filters::class, Search::class, Paging::class] as $type) {
                if ($child instanceof $type) {
                    $controls[$type] = $child;
                    continue 2;
                }
            }
            if (!$child instanceof Listing) {
                $controls += $this->controls($child);
            }
        }
        return $controls;
    }

    private function setBookmark(Bookmark $bookmark, array $state): void
    {
        $this->setValues($bookmark, $state);
        $bookmark->getContext()->addComponentDefinition($bookmark->getComponentName(), $bookmark->getConfiguration());
    }

    private function setValues(UiComponentInterface $component, array $values): void
    {
        $config = $component->getConfiguration();
        $config['ignoreTmpls'] = array_fill_keys(array_keys($values), true) + (array) ($config['ignoreTmpls'] ?? []);
        $component->setData('config', $values + $config);
    }
}
