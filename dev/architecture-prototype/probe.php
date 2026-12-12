<?php
/**
 * Shows how an admin page would render: compatibility module, native translation or fallback, and why.
 * Run in the PHP container from the Magento root:
 *   php local-src/magento2-admin-theme/dev/architecture-prototype/probe.php hyva_linkedproducts/group/edit group_id=1
 * Sends one GET through Magento's front controller as the admin user named in .compat-demo-admin.
 */
declare(strict_types=1);

use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Model\Auth;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\FrontControllerInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\State;
use Magento\Framework\App\View;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Store\Model\StoreManagerInterface;

$root = getcwd();
$path = trim($argv[1] ?? '', '/');
if (!is_file("$root/app/bootstrap.php") || !preg_match('~\A[\w-]+/[\w-]+/[\w-]+\z~', $path)) {
    fwrite(STDERR, "Usage: php probe.php <frontName/controller/action> [name=value ...] (run from the Magento root)\n");
    // phpcs:ignore Magento2.Security.LanguageConstruct.ExitUsage -- a CLI script ends with its exit status.
    exit(2);
}
$login = [];
foreach (file("$root/.compat-demo-admin", FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    [$key, $value] = array_map('trim', explode(':', $line, 2)) + [1 => ''];
    $login[strtolower($key)] = $value;
}
[$frontName, $controller, $action] = explode('/', $path);
$params = [];
foreach (array_slice($argv, 2) as $pair) {
    [$name, $value] = explode('=', $pair, 2) + [1 => ''];
    $params[$name] = $value;
}

$_SERVER += ['HTTP_HOST' => 'admin-compat.test', 'SERVER_NAME' => 'admin-compat.test', 'SERVER_PORT' => 443,
    'HTTPS' => 'on', 'REMOTE_ADDR' => '127.0.0.1', 'SCRIPT_NAME' => '/index.php', 'REQUEST_METHOD' => 'GET'];
// phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
require "$root/app/bootstrap.php";
$objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objects->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$objects->configure($objects->get(ConfigLoaderInterface::class)->load(Area::AREA_ADMINHTML));
$objects->get(StoreManagerInterface::class)->setCurrentStore('admin');
$objects->get(Auth::class)->login($login['user'] ?? '', $login['password'] ?? '');

$urls = $objects->get(UrlInterface::class);
$request = $objects->get(Http::class);
$tail = '';
// Secret keys are signed with the route id, which can differ from the front name in the URL.
$routeId = $objects->get(Magento\Framework\App\Route\ConfigInterface::class)->getRouteByFrontName($frontName) ?: $frontName;
foreach ($params + ['key' => $urls->getSecretKey($routeId, $controller, $action)] as $name => $value) {
    $tail .= '/' . rawurlencode((string) $name) . '/' . rawurlencode((string) $value);
}
$request->setMethod('GET');
$request->setPathInfo('/' . $urls->getAreaFrontName() . '/' . $path . $tail . '/');
$start = hrtime(true);
$result = $objects->get(FrontControllerInterface::class)->dispatch($request);
$response = $objects->get(Response::class);
if ($result instanceof ResultInterface) {
    $result->renderResult($response);
}
$ms = round((hrtime(true) - $start) / 1e6);
$html = (string) $response->getBody();
$handles = $objects->get(View::class)->getLayout()->getUpdate()->getHandles();
$theme = $objects->get(DesignInterface::class)->getDesignTheme()->getFullPath();
$report = $objects->get(FallbackDiagnostics::class)->getReport();
$location = $response->getHeader('Location');
$magentoUi = str_contains($html, '"Magento_Ui/js/core/app"');
// phpcs:ignore Magento2.Security.LanguageConstruct.DirectOutput -- a CLI script prints its report.
echo json_encode([
    'route' => strtolower($request->getFullActionName()),
    'status' => $response->getHttpResponseCode(),
    'redirect' => $location ? $location->getFieldValue() : null,
    'rendered' => match (true) {
        $html === '' => 'nothing',
        !$magentoUi && (in_array('hyva_admin_discovered_grid', $handles, true) || in_array('hyva_admin_discovered_form', $handles, true))
            => 'native through the translation layer',
        $magentoUi => 'original Magento UI (fallback)',
        $theme === 'adminhtml/Hyva/admin' => 'native page owned by a compatibility module or the admin theme',
        default => 'other',
    },
    'theme' => $theme,
    'ms' => $ms,
    'hyva_handles' => array_values(array_filter($handles, static fn (string $handle): bool => str_starts_with($handle, 'hyva_'))),
    'fallback_reasons' => $report['reasons'] ?? null,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
