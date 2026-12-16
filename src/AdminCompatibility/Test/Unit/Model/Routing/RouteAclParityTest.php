<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Routing;

use Magento\Backend\App\AbstractAction;
use Magento\Framework\Component\ComponentRegistrar;
use PHPUnit\Framework\TestCase;

/**
 * A route capability prepares its page before Magento validates the request and checks the controller's ACL
 * (SelectTheme runs while FrontController loads the design). It must check the same resource as the controller
 * Magento dispatches for the route, or a denied user's request still builds the page.
 *
 * For every route registered in this module's etc/adminhtml/di.xml, the test finds the native controller among the
 * installed modules' adminhtml routes and reads its ADMIN_RESOURCE without building it. The capability's resources
 * are read from the arguments of its isAllowed() calls: Class::CONSTANT, self::CONSTANT, string literals and the
 * virtual type's "resource" argument. The controller's resource must be one of them. Routes of modules that are not
 * installed are skipped.
 *
 * This proves the capability checks the controller's resource somewhere, not that the check gates prepare().
 */
class RouteAclParityTest extends TestCase
{
    /**
     * Routes that cannot be compared automatically: the controller overrides _isAllowed(), or the capability
     * computes its resource or delegates the check. Each entry names code that must appear in the capability (or its
     * parent classes), so a changed check is reviewed again, and the reason it matches the controller. A new route of
     * either kind fails until it is compared by hand and listed here.
     */
    private const EXCEPTIONS = [
        // AbstractConfig::_isAllowed(): Magento_Config::config or the section's resource. Section::isVisible() requires
        // the section's resource.
        'adminhtml_system_config_index' => ['$element->isVisible()', 'section resource, as AbstractConfig'],
        'adminhtml_system_config_edit' => ['$element->isVisible()', 'section resource, as AbstractConfig'],
        // Design\Config\Edit::_isAllowed() checks Magento_Config::config_design.
        'theme_design_config_edit' => ['ConfigurationDraft::RESOURCE', 'Magento_Config::config_design'],
        // Adminhtml\Queue::_isAllowed() requires both the queue and the template resource.
        'newsletter_queue_edit' => ['TemplateController::ADMIN_RESOURCE', 'queue and template, both required'],
        // Adminhtml\Term::_isAllowed() checks Magento_Search::search for every action but the CSV/Excel exports.
        'search_term_edit' => ["'Magento_Search::search'", 'Magento_Search::search'],
        // Product\Pending::_isAllowed(): reviews_all or pending.
        'review_product_pending' => ['self::PENDING_ACL', 'reviews_all or pending'],
        // Product\Edit::_isAllowed(): reviews_all, or pending for a pending review. ReviewAccess does the same.
        'review_product_edit' => ['$this->access->canEdit($review)', 'reviews_all, or pending for a pending review'],
        // Product\NewAction: reviews_all. ReviewAccess::canManageAll() checks Product::ADMIN_RESOURCE.
        'review_product_new' => ['$this->access->canManageAll()', 'reviews_all through ReviewAccess'],
        // Order\Create::_isAllowed() picks create, reorder or actions_edit from the session and controller;
        // OrderQuoteProducts::canAccess() makes the same choice and adds Magento_Sales::actions.
        'sales_order_create_index' => ['$this->context->canAccess()', 'create or reorder, as Order\Create'],
        'sales_order_edit_index' => ['$this->context->canAccess()', 'actions_edit, as Order\Create'],
        // Bulk\Details::_isAllowed(): the bulk operations resource and the bulk's owner. OperationAccess checks both.
        'bulk_bulk_details' => ['$this->access->allows($uuid)', 'resource and owner through OperationAccess'],
        // Source\NewAction needs Magento_InventoryApi::source. SourceForm serves new and edit with Edit's source_edit,
        // stricter than the controller on purpose: the form cannot be saved without it (Source\Save checks it).
        'inventory_source_new' => ['$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)', 'source_edit, stricter'],
        // Tracking\Details::_isAllowed() asks this capability, so the two cannot differ.
        'hyva_admin_config_tracking_details' => ['$this->authorization->isAllowed($resource)', 'same object'],
        // The capability reads the resource of the matched report from its route table.
        'reports_report_sales_sales' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_sales_invoiced' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_sales_refunded' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_sales_shipping' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_sales_coupons' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_sales_tax' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_sales_bestsellers' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_product_viewed' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_product_sold' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_customer_accounts' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_customer_orders' => ['isAllowed($resource)', 'SalesPage route table'],
        'reports_report_customer_totals' => ['isAllowed($resource)', 'SalesPage route table'],
        'invitations_report_invitation_index' => ['isAllowed($resource)', 'SalesPage route table'],
        'invitations_report_invitation_customer' => ['isAllowed($resource)', 'SalesPage route table'],
        'invitations_report_invitation_order' => ['isAllowed($resource)', 'SalesPage route table'],
        'multiplewishlist_report_customer_wishlist_wishlist' => ["isAllowed(\$route['resource'])", 'GridPage route table'],
        'reports_report_product_lowstock' => ["isAllowed(\$route['resource'])", 'GridPage route table'],
        'reports_report_product_downloads' => ["isAllowed(\$route['resource'])", 'GridPage route table'],
        'reports_report_shopcart_product' => ["isAllowed(\$route['resource'])", 'GridPage route table'],
        'reports_report_shopcart_customer' => ["isAllowed(\$route['resource'])", 'GridPage route table'],
        'reports_report_shopcart_abandoned' => ["isAllowed(\$route['resource'])", 'GridPage route table'],
        'reports_report_review_productdetail' => ["isAllowed(\$route['resource'])", 'GridPage route table'],
        // The capability reads the preview's resource from its route table.
        'newsletter_template_preview' => ['isAllowed($resource)', 'EmailPreviewPage route table'],
        'adminhtml_email_template_preview' => ['isAllowed($resource)', 'EmailPreviewPage route table'],
        'newsletter_queue_preview' => ['isAllowed($resource)', 'EmailPreviewPage route table'],
        // The capability reads the document's resource from its route table.
        'sales_order_invoice_view' => ['isAllowed($route[2])', 'DocumentPage route table'],
        'adminhtml_order_shipment_view' => ['isAllowed($route[2])', 'DocumentPage route table'],
        'sales_order_creditmemo_view' => ['isAllowed($route[2])', 'DocumentPage route table'],
        'sales_order_invoice_new' => ['isAllowed($route[2])', 'DocumentCreatePage route table'],
        'sales_order_creditmemo_new' => ['isAllowed($route[2])', 'DocumentCreatePage route table'],
        'adminhtml_order_shipment_new' => ['isAllowed($route[2])', 'DocumentCreatePage route table'],
    ];

    public function testCapabilitiesCheckTheResourceOfTheirController(): void
    {
        $routes = $this->routeIds();
        $declared = $this->declaredRoutes();
        $failures = [];
        $compared = 0;
        foreach ($declared as $action => $route) {
            $controller = $this->controller($action, $routes);
            if ($controller === null) {
                continue;
            }
            $exception = self::EXCEPTIONS[$action] ?? null;
            $custom = (new \ReflectionMethod($controller, '_isAllowed'))->getDeclaringClass()->getName()
                !== AbstractAction::class;
            $expected = (new \ReflectionClass($controller))->getConstant('ADMIN_RESOURCE');
            [$checked, $source] = isset($route['resource'])
                ? [[$route['resource']], '']
                : $this->capabilityResources($route['capability'], $route['arguments']);

            if ($exception !== null) {
                if (!str_contains($source, $exception[0])) {
                    $failures[] = sprintf('%s: listed check %s not found in %s', $action, $exception[0], $route['capability'] ?? '');
                }
                continue;
            }
            $compared++;
            if ($custom) {
                $failures[] = sprintf('%s: %s overrides _isAllowed(); compare it by hand and list it', $action, $controller);
            } elseif (!in_array($expected, $checked, true)) {
                $failures[] = sprintf(
                    '%s: %s checks %s, the capability checks %s',
                    $action,
                    $controller,
                    var_export($expected, true),
                    $checked ? implode(', ', $checked) : 'nothing it can read'
                );
            }
        }
        foreach (array_diff_key(self::EXCEPTIONS, $declared) as $action => $exception) {
            $failures[] = sprintf('%s: listed as an exception but no longer registered', $action);
        }

        if ($compared === 0) {
            self::markTestSkipped('No registered route has an installed controller.');
        }
        self::assertSame([], $failures, implode("\n", $failures));
    }

    /**
     * @return array<string, array{capability?: string, resource?: string, arguments: array<string, string>}>
     */
    private function declaredRoutes(): array
    {
        $xml = simplexml_load_file(dirname(__DIR__, 4) . '/etc/adminhtml/di.xml');
        $types = [];
        foreach ($xml->xpath('//virtualType') as $type) {
            $arguments = [];
            foreach ($type->xpath('arguments/argument[@xsi:type="string"]') ?: [] as $argument) {
                $arguments[(string) $argument['name']] = trim((string) $argument);
            }
            $types[(string) $type['name']] = ['type' => (string) $type['type'], 'arguments' => $arguments];
        }

        $routes = [];
        $items = $xml->xpath(
            '//type[@name="Hyva\AdminFoundation\Model\Routing\RouteRegistry"]/arguments/argument[@name="routes"]/item'
        );
        foreach ($items as $item) {
            $route = [];
            foreach ($item->item as $value) {
                $route[(string) $value['name']] = trim((string) $value);
            }
            if (isset($route['resource'])) {
                $routes[(string) $item['name']] = ['resource' => $route['resource'], 'arguments' => []];
            } elseif (isset($route['capability'])) {
                $type = $types[$route['capability']] ?? null;
                $routes[(string) $item['name']] = [
                    'capability' => $type['type'] ?? $route['capability'],
                    'arguments' => $type['arguments'] ?? [],
                ];
            }
        }

        return $routes;
    }

    /**
     * The resources a capability passes to isAllowed(), and the source code of the capability and its parents.
     *
     * @return array{0: string[], 1: string}
     */
    private function capabilityResources(string $class, array $arguments): array
    {
        $resources = [];
        $source = '';
        for ($type = new \ReflectionClass($class); $type; $type = $type->getParentClass()) {
            if (!str_starts_with($type->getName(), 'Hyva\\')) {
                break;
            }
            $code = (string) file_get_contents((string) $type->getFileName());
            $source .= $code;
            $imports = $this->imports($code, $type->getNamespaceName());
            foreach ($this->isAllowedArguments($code) as $argument) {
                preg_match_all("/'([A-Za-z0-9_]+::[A-Za-z0-9_]+)'/", $argument, $literals);
                $resources = [...$resources, ...$literals[1]];
                preg_match_all('/([\\\\A-Za-z0-9_]+)::([A-Z][A-Z0-9_]*)/', $argument, $constants, PREG_SET_ORDER);
                foreach ($constants as [, $name, $constant]) {
                    $owner = in_array($name, ['self', 'static'], true)
                        ? $type->getName()
                        : ($imports[$name] ?? (str_starts_with($name, '\\') ? ltrim($name, '\\')
                            : $type->getNamespaceName() . '\\' . $name));
                    if (class_exists($owner) || interface_exists($owner)) {
                        $value = (new \ReflectionClass($owner))->getConstant($constant);
                        if (is_string($value)) {
                            $resources[] = $value;
                        }
                    }
                }
                if (trim($argument) === '$this->resource' && isset($arguments['resource'])) {
                    $resources[] = $arguments['resource'];
                }
            }
        }

        return [array_values(array_unique($resources)), $source];
    }

    /**
     * @return string[]
     */
    private function isAllowedArguments(string $code): array
    {
        $arguments = [];
        $length = strlen($code);
        $offset = 0;
        while (($start = strpos($code, 'isAllowed(', $offset)) !== false) {
            $start += strlen('isAllowed(');
            $depth = 1;
            for ($end = $start; $end < $length && $depth > 0; $end++) {
                $depth += match ($code[$end]) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
            }
            $arguments[] = trim(substr($code, $start, $end - $start - 1));
            $offset = $end;
        }

        return $arguments;
    }

    /**
     * @return array<string, string> alias => class
     */
    private function imports(string $code, string $namespace): array
    {
        $imports = [];
        preg_match_all('/^use\s+([\\\\A-Za-z0-9_]+)(?:\s+as\s+([A-Za-z0-9_]+))?;/m', $code, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $class = ltrim($match[1], '\\');
            $imports[$match[2] ?? substr($class, (int) strrpos($class, '\\') + 1)] = $class;
        }

        return $imports;
    }

    /**
     * Adminhtml route ids of the installed modules, with the modules that serve them.
     *
     * @return array<string, array<string, string>> route id => [module name => module directory]
     */
    private function routeIds(): array
    {
        $routes = [];
        foreach ((new ComponentRegistrar())->getPaths(ComponentRegistrar::MODULE) as $module => $path) {
            $file = $path . '/etc/adminhtml/routes.xml';
            if (!is_file($file)) {
                continue;
            }
            foreach (simplexml_load_file($file)->xpath('//route') as $route) {
                foreach ($route->module as $declared) {
                    $name = (string) $declared['name'];
                    $routes[(string) $route['id']][$name] = $name === $module ? $path : null;
                }
            }
        }
        $paths = (new ComponentRegistrar())->getPaths(ComponentRegistrar::MODULE);
        foreach ($routes as $id => $modules) {
            foreach ($modules as $name => $path) {
                $routes[$id][$name] = $path ?? $paths[$name] ?? null;
            }
            $routes[$id] = array_filter($routes[$id]);
        }

        return $routes;
    }

    /**
     * The controller class Magento dispatches for a full action name, as Magento's ActionList finds it.
     */
    private function controller(string $action, array $routes): ?string
    {
        $parts = explode('_', $action);
        $actionIndex = count($parts) - 1;
        for ($i = 1; $i < $actionIndex; $i++) {
            $id = implode('_', array_slice($parts, 0, $i));
            foreach ($routes[$id] ?? [] as $module => $path) {
                $segments = [...array_slice($parts, $i, -1), end($parts)];
                foreach (['', 'action'] as $suffix) {
                    $file = $this->find($path . '/Controller/Adminhtml', [...array_slice($segments, 0, -1), end($segments) . $suffix]);
                    if ($file === null) {
                        continue;
                    }
                    $relative = substr($file, strlen($path) + 1, -4);
                    $class = str_replace('_', '\\', $module) . '\\' . str_replace('/', '\\', $relative);
                    if (class_exists($class) && is_subclass_of($class, AbstractAction::class)) {
                        return $class;
                    }
                }
            }
        }

        return null;
    }

    private function find(string $directory, array $segments): ?string
    {
        foreach ($segments as $index => $segment) {
            $last = $index === count($segments) - 1;
            $match = null;
            foreach (is_dir($directory) ? scandir($directory) : [] as $entry) {
                if (strcasecmp($entry, $last ? $segment . '.php' : $segment) === 0) {
                    $match = $directory . '/' . $entry;
                    break;
                }
            }
            if ($match === null) {
                return null;
            }
            $directory = $match;
        }

        return $directory;
    }
}
