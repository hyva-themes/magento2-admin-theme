<?php
declare(strict_types=1);

use Hyva\AdminCompatibility\Block\Adminhtml\Form\Toolbar;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Theme\Model\Theme;

require getcwd() . '/app/bootstrap.php';

$variant = $argv[1] ?? '';
if (!in_array($variant, ['base', 'child', 'route'], true)) {
    throw new InvalidArgumentException('Specify base, child, or route.');
}

function check(bool $passed, string $description): void
{
    if (!$passed) {
        throw new RuntimeException($description);
    }
}

$manager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$state = $manager->get(State::class);
$state->setAreaCode('adminhtml');
$manager->configure($manager->get(ConfigLoaderInterface::class)->load('adminhtml'));
$design = $manager->get(DesignInterface::class);
$registrar = $manager->get(ComponentRegistrar::class);
$modulePath = $registrar->getPath(ComponentRegistrar::MODULE, 'Hyva_AdminCompatibility');
$moduleView = $modulePath . '/view/adminhtml';
$baseTheme = $manager->create(Theme::class)->setData(['area' => 'adminhtml', 'theme_path' => 'Hyva/admin']);
$fixture = BP . '/var/hyva-toolbar-' . bin2hex(random_bytes(8));
$fixtureTemplates = $fixture . '/Hyva_AdminCompatibility/templates/toolbar';
mkdir($fixtureTemplates, 0700, true);
ComponentRegistrar::register(ComponentRegistrar::THEME, 'adminhtml/Toolbar/Proof', $fixture);
$frameTemplate = $fixtureTemplates . '/frame.phtml';
file_put_contents($frameTemplate, str_replace('data-editor-toolbar', 'data-editor-toolbar data-shared-proof', file_get_contents(
    $moduleView . '/templates/toolbar/frame.phtml'
)));
file_put_contents($fixtureTemplates . '/proof-identity.phtml', '<span data-route-proof>Category identity override</span>');
$childTheme = $manager->create(Theme::class)->setData([
    'area' => 'adminhtml',
    'theme_path' => 'Toolbar/Proof',
    'parent_theme' => $baseTheme,
]);
$input = '';
foreach (['category', 'cms'] as $route) {
    $xml = simplexml_load_file($moduleView . '/layout/hyva_admin_' . $route . '_form.xml');
    $nodes = $xml->xpath('//block[@name="hyva.admin.' . $route . '.toolbar"]');
    check(count($nodes) === 1, 'Named toolbar block is missing from the ' . $route . ' layout.');
    $input .= '<block class="Magento\Backend\Block\Template" name="hyva.admin.' . $route . '.editor">'
        . $nodes[0]->asXML() . '</block>';
}
$input .= '<block class="Magento\Framework\View\Element\Template" name="legacy.toolbar.proof"/>';
$factory = $manager->get(LayoutFactory::class);
$render = function (Theme $theme, bool $routeOverride) use ($design, $factory, $input): array {
    // The CLI has no authenticated controller route for the selection plugin.
    $design->setDesignTheme($theme, 'frontend');
    $layout = $factory->create(['cacheable' => false]);
    $update = $layout->getUpdate();
    $update->addHandle('toolbar_proof_' . bin2hex(random_bytes(8)));
    $update->addUpdate($input);
    if ($routeOverride) {
        $update->addUpdate(
            '<referenceBlock name="hyva.admin.category.toolbar.identity" '
            . 'template="Hyva_AdminCompatibility::toolbar/proof-identity.phtml"/>'
        );
    }
    $layout->generateXml();
    $layout->generateElements();
    $result = [];
    foreach (['category', 'cms'] as $route) {
        $block = $layout->getBlock('hyva.admin.' . $route . '.toolbar');
        check($block instanceof Toolbar, 'Magento did not create the ' . $route . ' toolbar.');
        $block->setData('presentation', [
            'title' => ucfirst($route) . ' proof',
            'label' => 'Controls',
            'form' => [
                'parent' => null, 'groups' => [], 'draft' => false, 'recoveryToken' => null,
                'saveActions' => ['label' => __('Save'), 'options' => []],
            ],
            'enabled' => null,
            'isEnabled' => null,
            'isSubcategory' => false,
            'mobileNavigation' => false,
            'firstSection' => '',
        ]);
        $result[$route] = $block->toHtml();
    }
    $legacy = Toolbar::forLegacyEditor($layout->getBlock('legacy.toolbar.proof'));
    $legacy->setData('presentation', ['title' => 'Legacy proof', 'label' => 'Controls', 'form' => []]);
    $result['legacy'] = $legacy->toHtml();
    return $result;
};

try {
    $output = $state->emulateAreaCode(
        'adminhtml',
        fn (): array => $render($variant === 'base' ? $baseTheme : $childTheme, $variant === 'route')
    );
    foreach (['category', 'cms', 'legacy'] as $route) {
        $heading = ucfirst($route) . ' proof';
        $themeMarker = str_contains($output[$route], 'data-shared-proof');
        $routeMarker = str_contains($output[$route], 'data-route-proof');
        $isOverridden = $variant === 'route' && $route === 'category';
        check($themeMarker === ($variant !== 'base'), 'Unexpected frame template for ' . $route);
        check($routeMarker === $isOverridden, 'Unexpected identity template for ' . $route);
        check(str_contains($output[$route], $heading) !== $isOverridden, 'Unexpected heading for ' . $route);
    }
    check(str_contains($output['legacy'], 'data-legacy-form-toolbar'), 'The legacy form toolbar marker is missing.');
    check(str_contains($output['legacy'], 'data-legacy-save'), 'The legacy form save action is missing.');
    echo "Toolbar override proof passed for $variant.\n";
} finally {
    unlink($fixtureTemplates . '/proof-identity.phtml');
    unlink($frameTemplate);
    rmdir($fixtureTemplates);
    rmdir(dirname($fixtureTemplates));
    rmdir(dirname($fixtureTemplates, 2));
    rmdir($fixture);
}
