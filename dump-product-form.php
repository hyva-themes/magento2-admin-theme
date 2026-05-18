<?php
require __DIR__ . '/app/bootstrap.php';
use Magento\Framework\App\Bootstrap;
$params = $_SERVER;
$params[\Magento\Store\Model\StoreManager::PARAM_RUN_CODE] = 'admin';
$params[\Magento\Store\Model\Store::CUSTOM_ENTRY_POINT_PARAM] = true;
$bootstrap = Bootstrap::create(BP, $params);
$om = $bootstrap->getObjectManager();
$state = $om->get(\Magento\Framework\App\State::class);
$state->setAreaCode('adminhtml');
$om->configure($om->get(\Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('adminhtml'));

$request = $om->get(\Magento\Framework\App\RequestInterface::class);
$request->setParams(['id' => 1]);
$registry = $om->get(\Magento\Framework\Registry::class);
$productRepo = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
$product = $productRepo->getById(1, false, 0, true);
$registry->register('current_product', $product);
$registry->register('product', $product);

$resolver = $om->get(\Hyva\AdminThemeNext\Component\ComponentResolver::class);
$resolved = $resolver->resolveForm('product_form');
if (!$resolved) { echo "resolved is null\n"; exit; }

echo "=== Fieldsets ===\n";
foreach ($resolved->fieldsets as $fs) {
  printf("  %-50s label=%-30s hasFields=%s hasPrim=%s children=%d\n",
    $fs['name'], substr((string)$fs['label'], 0, 30), $fs['has_fields'] ? 'Y' : 'n', $fs['has_primitives'] ? 'Y' : 'n', count($fs['children']));
  if (in_array($fs['name'], ['related', 'upsell', 'crosssell'], true)) {
    foreach ($fs['children'] as $c) {
      $cn = $c['name'] ?? ($c['config']['code'] ?? '?');
      printf("    child type=%-15s name=%s\n", $c['type'] ?? '?', $cn);
      if (($c['type'] ?? '') === 'modal') {
        foreach (($c['children'] ?? []) as $mc) {
          printf("      modal child type=%-15s name=%s ns=%s\n", $mc['type'] ?? '?', $mc['name'] ?? '?', $mc['ns'] ?? '?');
        }
      }
      if (($c['type'] ?? '') === 'dynamic_rows') {
        printf("      dataScope=%s columns=%d\n", $c['dataScope'] ?? '?', count($c['columns'] ?? []));
        foreach (($c['columns'] ?? []) as $col) {
          printf("        col code=%-20s formElement=%s dataScope=%s\n", $col['code'] ?? '?', $col['formElement'] ?? '?', $col['dataScope'] ?? '?');
        }
      }
    }
  }
}

echo "\n=== AllSections ===\n";
foreach ($resolved->allSections as $s) {
  printf("  %-50s type=%-12s order=%4d label=%s\n", $s['name'] ?? '?', $s['type'] ?? '?', $s['sortOrder'] ?? 0, $s['label'] ?? '');
}

echo "\n=== Tabs ===\n";
foreach ($resolved->tabs as $t) {
  printf("  %-50s type=%-12s label=%s\n", $t['name'], $t['type'], $t['label']);
}
