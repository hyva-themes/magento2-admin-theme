<?php

declare(strict_types=1);

use Magento\Backend\Model\Auth;
use Magento\Framework\App\Area;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\ManagerInterface;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\State;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Store\Model\StoreManagerInterface;

$site = $argv[1] ?? '';
if (!str_starts_with($site, '/tmp/hyva-admin-prototype.') || realpath($site) !== getcwd()
    // phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
    || (require $site . '/app/etc/env.php')['db']['connection']['default']['dbname'] !== 'prototype') {
    throw new RuntimeException('Run inside the disposable Magento installation.');
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'next.test';
$_SERVER['SERVER_NAME'] = 'next.test';
$_SERVER['SERVER_PORT'] = 443;
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['SCRIPT_NAME'] = '/index.php';
// phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
require $site . '/app/bootstrap.php';

$objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objects->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$objects->configure($objects->get(ConfigLoaderInterface::class)->load(Area::AREA_ADMINHTML));
$objects->get(StoreManagerInterface::class)->setCurrentStore('admin');
$registrar = $objects->get(ComponentRegistrar::class);
foreach ([
    'Hyva_AdminCompatibility' => 'magento2-admin-theme/src/AdminCompatibility',
    'Hyva_AdminFormBuilderCompatibility' => 'commerce-admin-theme-compat/src/module-form-builder',
] as $module => $moduleSource) {
    $path = $registrar->getPath(ComponentRegistrar::MODULE, $module);
    if ($path !== $site . '/vendor/hyva-themes/' . $moduleSource) {
        throw new RuntimeException('Incorrect package loaded for ' . $module);
    }
}
$auth = $objects->get(Auth::class);
$auth->login('architecture-probe', getenv('PROTOTYPE_ADMIN_PASSWORD'));

$render = static function (
    string $routeId,
    string $frontName,
    string $controllerName,
    string $actionName,
    string $controllerClass,
    array $params = []
) use ($objects): array {
    $request = $objects->get(Http::class);
    $request->setRouteName($routeId)->setModuleName($frontName)->setControllerName($controllerName)
        ->setActionName($actionName)->setParams($params)->setDispatched(true);
    $design = $objects->get(DesignInterface::class);
    $design->setArea(Area::AREA_ADMINHTML)->setDesignTheme('Magento/backend');
    $controller = $objects->create($controllerClass);
    if (!$objects->get(AuthorizationInterface::class)->isAllowed($controller::ADMIN_RESOURCE)) {
        throw new RuntimeException('The fixture account lacks the real controller ACL.');
    }
    $objects->get(ManagerInterface::class)->dispatch('controller_action_predispatch', [
        'request' => $request, 'controller_action' => $controller,
    ]);
    $page = $controller->execute();
    $page->addDefaultHandle();
    $layout = $page->getLayout();
    $html = $layout->renderElement('content');
    $handles = $layout->getUpdate()->getHandles();
    $theme = $design->getDesignTheme()->getFullPath();
    $diagnostics = $objects->get(FallbackDiagnostics::class);
    if (!$objects->get(\Hyva\AdminFoundation\Model\Layout\ResetTheme::class)->matches($design->getDesignTheme(), 'adminhtml/Hyva/admin')) {
        $diagnostics->useFallback('legacy-theme');
    }
    return compact('html', 'handles', 'theme', 'layout') + ['diagnostics' => $diagnostics->getReport()];
};


$scenario = $argv[2] ?? 'form-builder';
if (str_starts_with($scenario, 'placement-')) {
    // phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
    $verify = require __DIR__ . '/placement/verify.php';
    $outcome = $verify($objects, $render, $scenario);
    // phpcs:ignore Magento2.Security.LanguageConstruct.DirectOutput -- a CLI script prints its report.
    echo 'PASS  ' . $scenario . '  ' . json_encode($outcome, JSON_UNESCAPED_SLASHES) . PHP_EOL;
    return;
}
if ($scenario === 'cms-block') {
    $result = $render('cms', 'cms', 'block', 'edit', \Magento\Cms\Controller\Adminhtml\Block\Edit::class);
} elseif ($scenario === 'form-builder') {
    $result = $render('hyva_form_builder', 'hyva-form-builder', 'forms', 'index', \Hyva\FormBuilder\Controller\Adminhtml\Forms\Index::class);
} else {
    throw new InvalidArgumentException('Unknown fixture: ' . $scenario);
}

$dom = new DOMDocument();
$dom->loadHTML($result['html'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
if ($scenario === 'form-builder') {
    $input = $xpath->query('//*[@data-admin-grid]//input[@placeholder="Search forms by name"]');
    if ($input->length !== 1 || !in_array('hyva_hyva_form_listing', $result['handles'], true)) {
        throw new RuntimeException('Expected exactly one search control from the Form Builder component handle.');
    }
    // phpcs:ignore Magento2.Security.LanguageConstruct.DirectOutput -- a CLI script prints its report.
    echo "PASS  Form Builder: the original Magento listing rendered with the search placeholder from one XML overlay.\n";
    return;
}

$pattern = $objects->get('HyvaAdminCmsPreviewUrlConstraint')->constraint(true)->pattern;
if (!in_array('hyva_admin_cms_block_form', $result['handles'], true)
    || $xpath->query('//input[@name="preview_url_key"]')->length !== 1
    || $xpath->evaluate('string(//input[@name="preview_url_key"]/@pattern)') !== $pattern
    || $xpath->query('//select[@data-jit-preview-theme]/option')->length < 2) {
    throw new RuntimeException('Missing Commerce CMS preview-theme control or HTML URL validation.');
}
// phpcs:ignore Magento2.Security.LanguageConstruct.DirectOutput -- a CLI script prints its report.
echo "PASS  CMS Blocks: the native editor rendered the Commerce selector with multiple themes and the field-scoped preview URL validator.\n";
