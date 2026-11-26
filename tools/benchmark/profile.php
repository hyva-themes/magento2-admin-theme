<?php
declare(strict_types=1);

use Magento\Backend\Model\Auth;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Acl\Builder;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Http;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\User\Model\UserFactory;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$scenarios = [
    'products' => ['catalog/product/index', [], 'product_listing', 'data-admin-grid'],
    'orders' => ['sales/order/index', [], 'sales_order_grid', 'data-admin-grid'],
    'configuration' => ['adminhtml/system_config/edit', ['section' => 'general'], 'config-edit-form', 'ha-config-editor'],
    'categories' => ['catalog/category/index', [], 'category_form', 'data-category-editor'],
    'product-edit' => ['catalog/product/edit', ['id' => 1], 'product_form', 'data-product-editor'],
    'order-view' => ['sales/order/view', ['order_id' => 1], 'order-view', 'data-order-detail'],
    'products-render' => ['mui/index/render', ['namespace' => 'product_listing'], '', ''],
    'orders-render' => ['mui/index/render', ['namespace' => 'sales_order_grid'], '', ''],
    'products-fragment' => ['catalog/product/index', [], '', ''],
    'orders-fragment' => ['sales/order/index', [], '', ''],
];

[, $root, $baseUrl, $scenario, $operation] = array_pad($argv, 5, '');
$origin = parse_url($baseUrl);
$username = getenv('HYVA_BENCH_PROFILE_USER') ?: '';
$isGrid = str_ends_with($scenario, '-render') || str_ends_with($scenario, '-fragment');
[$operationName, $operationValue] = array_pad(explode('=', $operation, 2), 2, '');
$gridQuery = match ($operationName) {
    'search' => trim($operationValue) !== '' && strlen($operationValue) <= 200 ? ['search' => $operationValue] : [],
    'page' => ctype_digit($operationValue) && (int) $operationValue >= 1 && (int) $operationValue <= 100000
        ? ['paging' => ['pageSize' => 20, 'current' => (int) $operationValue]] : [],
    default => [],
};
$isFixture = isset($origin['scheme'], $origin['host'])
    && in_array($origin['scheme'], ['http', 'https'], true)
    && in_array($origin['host'], ['app.admin-benchmark.test', 'admin-benchmark.test'], true)
    && in_array($origin['path'] ?? '', ['', '/'], true)
    && !array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($origin));

if (!in_array($argc, [4, 5], true) || ($argc === 5 && (!$isGrid || !$gridQuery))
    || !isset($scenarios[$scenario]) || !$isFixture || $username === ''
    || $root === '' || !is_file($root . '/app/bootstrap.php')) {
    fwrite(STDERR, "Use HYVA_BENCH_PROFILE_USER and php profile.php <fixture-root> <fixture-base-url> <scenario> [search=term|page=number].\n");
    fwrite(STDERR, 'Scenarios: ' . implode(', ', array_keys($scenarios)) . "\n");
    exit(2);
}

$gridSort = $isGrid ? (str_starts_with($scenario, 'orders-')
    ? ['field' => 'created_at', 'direction' => 'desc']
    : ['field' => 'entity_id', 'direction' => 'asc']) : null;

function cpuSeconds(array $usage, string $kind): float
{
    return $usage["ru_{$kind}time.tv_sec"] + $usage["ru_{$kind}time.tv_usec"] / 1000000;
}

function sqlShapes(array $queries): array
{
    $groups = [];
    foreach ($queries as $query) {
        $sql = preg_replace("~'(?:''|\\\\.|[^'\\\\])*'|\"(?:\"\"|\\\\.|[^\"\\\\])*\"|(?<![\\w`])\\d+(?:\\.\\d+)?(?![\\w`])~s", '?', $query->getQuery());
        $sql = trim(preg_replace('/\s+/', ' ', $sql));
        $fingerprint = substr(hash('sha256', $sql), 0, 16);
        if (!isset($groups[$fingerprint])) {
            preg_match_all('/\b(?:FROM|JOIN|UPDATE|INTO)\s+`?([a-z][a-z0-9_]*)\b/i', $sql, $captures);
            preg_match('/^(SELECT|INSERT|UPDATE|DELETE|REPLACE|SHOW|DESCRIBE|SET|CALL|BEGIN|COMMIT|ROLLBACK|EXPLAIN|WITH)\b/i', $sql, $operation);
            $groups[$fingerprint] = [
                'fingerprint' => $fingerprint,
                'operation' => strtoupper($operation[1] ?? 'OTHER'),
                'tables' => array_values(array_unique($captures[1])),
                'calls' => 0,
                'total_ms' => 0,
                'max_ms' => 0,
            ];
        }
        $elapsed = $query->getElapsedSecs() * 1000;
        $groups[$fingerprint]['calls']++;
        $groups[$fingerprint]['total_ms'] += $elapsed;
        $groups[$fingerprint]['max_ms'] = max($groups[$fingerprint]['max_ms'], $elapsed);
    }

    usort($groups, static fn (array $left, array $right): int => $right['total_ms'] <=> $left['total_ms']);
    return $groups;
}

$stage = 'bootstrap';
try {
    [$route, $parameters, $stockMarker, $nativeMarker] = $scenarios[$scenario];
    $isRender = $route === 'mui/index/render';
    $isFragment = str_ends_with($scenario, '-fragment');
    $port = $origin['port'] ?? ($origin['scheme'] === 'https' ? 443 : 80);
    $_SERVER = array_replace($_SERVER, [
        'HTTP_HOST' => $origin['host'] . (isset($origin['port']) ? ':' . $port : ''),
        'SERVER_NAME' => $origin['host'],
        'SERVER_PORT' => (string) $port,
        'HTTPS' => $origin['scheme'] === 'https' ? 'on' : 'off',
        'REMOTE_ADDR' => '127.0.0.1',
        'REQUEST_METHOD' => 'GET',
        'SCRIPT_NAME' => '/index.php',
        'REQUEST_URI' => '/',
    ]);
    if ($isRender) {
        $_SERVER['HTTP_ACCEPT'] = 'application/json, text/javascript, */*; q=0.01';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $parameters = ['_query' => $parameters + $gridQuery + [
            'paging' => ['pageSize' => 20, 'current' => 1], 'isAjax' => 1, 'sorting' => $gridSort,
        ]];
    }
    if ($isFragment) {
        $_SERVER['HTTP_X_HYVA_ADMIN_GRID'] = 'fragment';
        $parameters['_query'] = $gridQuery + ['sorting' => $gridSort];
    }
    require $root . '/app/bootstrap.php';
    $bootstrap = Bootstrap::create(BP, $_SERVER);
    $services = $bootstrap->getObjectManager();
    $scope = $services->get(ScopeConfigInterface::class);
    if (rtrim($baseUrl, '/') !== rtrim((string) $scope->getValue('web/secure/base_url'), '/')) {
        fwrite(STDERR, "The fixture base URL does not match this installation.\n");
        exit(2);
    }

    $stage = 'fixture session';
    $services->configure($services->get(ConfigLoaderInterface::class)->load(Area::AREA_ADMINHTML));
    $user = $services->get(UserFactory::class)->create()->loadByUsername($username);
    if (!$user->getId() || !(int) $user->getIsActive() || !$user->hasAssigned2Role($user->getId())) {
        fwrite(STDERR, "An active fixture administrator with an assigned role is required.\n");
        exit(2);
    }
    $session = $services->get(Auth::class)->getAuthStorage();
    $session->setUser($user);
    $session->setUpdatedAt(time());
    $session->setAcl($services->get(Builder::class)->getAcl());

    $stage = 'route';
    $url = parse_url($services->get(UrlInterface::class)->getUrl($route, $parameters));
    $request = $services->get(Request::class);
    $request->setRequestUri($url['path'] . (isset($url['query']) ? '?' . $url['query'] : ''));
    $request->setPathInfo($url['path']);
    $app = $bootstrap->createApplication(Http::class);

    $stage = 'render';
    $profiler = $services->get(ResourceConnection::class)->getConnection()->getProfiler();
    $profiler->setEnabled(true)->clear();
    memory_reset_peak_usage();
    $initialMemory = memory_get_usage(true);
    $cpuStart = getrusage();
    $started = hrtime(true);
    $response = $app->launch();
    $elapsed = (hrtime(true) - $started) / 1000000;
    $cpuEnd = getrusage();
    $peakMemory = memory_get_peak_usage(true);
    $profiler->setEnabled(false);

    $stage = 'validation';
    $body = $response->getContent();
    $gridData = $isRender ? json_decode($body, true) : null;
    $fragmentHeader = $isFragment ? $response->getHeader('X-Hyva-Admin-Grid') : null;
    $renderer = match (true) {
        isset($gridData['items'], $gridData['totalRecords']) => 'stock-grid-data',
        $fragmentHeader && $fragmentHeader->getFieldValue() === 'fragment'
            && str_contains($body, 'data-admin-grid') => 'native-grid-data',
        str_contains($body, 'data-hyva-admin-fallback'), str_contains($body, 'data-config-frame'),
        str_contains($body, 'data-product-frame') => 'fallback',
        $nativeMarker !== '' && str_contains($body, $nativeMarker) => 'native',
        str_contains($body, 'id="hyva-admin-main"') => 'fallback',
        $stockMarker !== '' && str_contains($body, $stockMarker) => 'stock',
        default => 'unverified',
    };
    if ($response->getHttpResponseCode() !== 200 || $renderer === 'unverified') {
        fwrite(STDERR, "The fixture response did not render this workload (HTTP {$response->getHttpResponseCode()}).\n");
        exit(1);
    }

    $queries = $profiler->getQueryProfiles() ?: [];
    $shapes = sqlShapes($queries);
    $slowest = $shapes;
    usort($slowest, static fn (array $left, array $right): int => $right['max_ms'] <=> $left['max_ms']);
    preg_match('/data-grid-summary="([^"]+)"/', $body, $summary);
    preg_match('/([0-9,]+) results$/', html_entity_decode($summary[1] ?? ''), $count);
    echo json_encode([
        'scenario' => $scenario,
        'operation' => $operationName ?: null,
        'renderer' => $renderer,
        'grid_sort' => $gridSort,
        'grid_total' => isset($gridData['totalRecords']) ? (int) $gridData['totalRecords']
            : (isset($count[1]) ? (int) str_replace(',', '', $count[1]) : null),
        'php_elapsed_ms' => $elapsed,
        'php_user_cpu_ms' => (cpuSeconds($cpuEnd, 'u') - cpuSeconds($cpuStart, 'u')) * 1000,
        'php_system_cpu_ms' => (cpuSeconds($cpuEnd, 's') - cpuSeconds($cpuStart, 's')) * 1000,
        'php_start_bytes' => $initialMemory,
        'php_peak_bytes' => $peakMemory,
        'body_bytes' => strlen($body),
        'db_queries' => count($queries),
        'db_elapsed_ms' => array_sum(array_column($shapes, 'total_ms')),
        'db_top_shapes_by_total' => array_slice($shapes, 0, 8),
        'db_top_shapes_by_max' => array_slice($slowest, 0, 8),
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Profiler failed during ' . $stage . ' (' . $error::class . ").\n");
    exit(1);
}
