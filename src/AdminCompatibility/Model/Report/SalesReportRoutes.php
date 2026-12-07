<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Report;

/**
 * The report pages the native report form and results can render, declared in `etc/adminhtml/di.xml`.
 *
 * Each route (full action name) declares:
 * - `resource`: the ACL resource the page requires in addition to its controller's own check;
 * - `container`: the class of the report's grid container block;
 * - `form`: for a filter-form report, the class of its filter form block;
 * - `export`: for a period report (Magento\Reports\Block\Adminhtml\Grid), the part of its export action names between
 *   `export` and `Csv`/`Excel` (`Sold` for exportSoldCsv; an empty string for exportCsv);
 * - `block` (optional): the container's layout name, when it is not Magento's default for the report kind.
 *
 * A route whose module is not installed is never requested, so declarations may name absent classes.
 */
class SalesReportRoutes
{
    private const PERIOD_CONTAINER = 'adminhtml.report.grid.container';
    private const FORM_CONTAINER = 'sales.report.grid.container';

    /**
     * @param array<string, array{resource?: string, container?: string, form?: string, export?: string, block?: string}> $routes
     */
    public function __construct(private readonly array $routes = [])
    {
    }

    public function supports(string $action): bool
    {
        return $this->get($action) !== null;
    }

    /**
     * @return array{resource: string, container: string, form: ?string, export: ?string, block: string}|null
     */
    public function get(string $action): ?array
    {
        $route = $this->routes[$action] ?? null;
        if (!is_array($route) || !is_string($route['resource'] ?? null) || $route['resource'] === ''
            || !is_string($route['container'] ?? null) || $route['container'] === ''
        ) {
            return null;
        }
        $export = $route['export'] ?? null;
        $form = $route['form'] ?? null;
        // A period report has its own export actions and no filter form; a filter-form report needs its form.
        if (is_string($export) ? ($form !== null || !preg_match('/\A[A-Za-z0-9]*\z/', $export))
            : (!is_string($form) || $form === '')
        ) {
            return null;
        }
        $block = $route['block'] ?? (is_string($export) ? self::PERIOD_CONTAINER : self::FORM_CONTAINER);

        return is_string($block) && $block !== '' ? [
            'resource' => $route['resource'],
            'container' => $route['container'],
            'form' => $form,
            'export' => $export,
            'block' => $block,
        ] : null;
    }

    /**
     * The infix of a period report's export actions, or null for a filter-form report or an undeclared route.
     */
    public function periodExportAction(string $action): ?string
    {
        return $this->get($action)['export'] ?? null;
    }

    public function container(string $action): ?string
    {
        return $this->get($action)['block'] ?? null;
    }
}
