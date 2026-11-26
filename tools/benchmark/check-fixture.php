<?php
declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;

if ($argc !== 3 || !is_file($argv[1] . '/app/bootstrap.php') || !is_file($argv[2])) {
    fwrite(STDERR, "Usage: php check-fixture.php <magento-root> <profile.xml>\n");
    exit(2);
}

require $argv[1] . '/app/bootstrap.php';

$config = simplexml_load_file($argv[2], options: LIBXML_NONET);
if (!$config || !isset($config->profile->store_views, $config->profile->simple_products, $config->profile->orders)) {
    fwrite(STDERR, "The profile must declare its store, product and order totals.\n");
    exit(2);
}
$profile = $config->profile;
$resources = Bootstrap::create(BP, $_SERVER)->getObjectManager()->get(ResourceConnection::class);
$db = $resources->getConnection();
$table = static fn (string $name): string => $db->quoteIdentifier($resources->getTableName($name));
$stores = $table('store');
$storeGroups = $table('store_group');
$products = $table('catalog_product_entity');
$websites = $table('catalog_product_website');
$categories = $table('catalog_category_entity');
$assignments = $table('catalog_category_product');
$orders = $table('sales_order');
$grid = $table('sales_order_grid');
$items = $table('sales_order_item');

$expected = [
    'store_views' => (int) $profile->store_views,
    'products' => (int) $profile->simple_products,
    'orders' => (int) $profile->orders,
    'order_grid' => (int) $profile->orders,
];
$observed = [
    'store_views' => (int) $db->fetchOne("SELECT COUNT(*) FROM $stores WHERE store_id > 0 AND is_active = 1"),
    'products' => (int) $db->fetchOne("SELECT COUNT(*) FROM $products"),
    'orders' => (int) $db->fetchOne("SELECT COUNT(*) FROM $orders"),
    'order_grid' => (int) $db->fetchOne("SELECT COUNT(*) FROM $grid"),
];
$inconsistencies = [
    'orders_without_matching_grid' => (int) $db->fetchOne(
        "SELECT COUNT(*) FROM $orders o LEFT JOIN $grid g USING (entity_id)
         WHERE g.entity_id IS NULL OR NOT (
             g.store_id <=> o.store_id AND g.status <=> o.status AND g.created_at <=> o.created_at
         )"
    ),
    'orders_without_items' => (int) $db->fetchOne(
        "SELECT COUNT(*) FROM $orders o WHERE NOT EXISTS (SELECT 1 FROM $items i WHERE i.order_id = o.entity_id)"
    ),
    'products_without_website' => (int) $db->fetchOne(
        "SELECT COUNT(*) FROM $products p WHERE NOT EXISTS (
            SELECT 1 FROM $websites w WHERE w.product_id = p.entity_id AND w.website_id > 0
        )"
    ),
];
$storeDistribution = $db->fetchAll(
    "SELECT s.store_id, s.code, s.website_id, COALESCE(ow.orders, 0) AS orders,
            COALESCE(ow.statuses, 0) AS order_statuses, COALESCE(ow.dates, 0) AS order_dates,
            COALESCE(pw.products, 0) AS website_products
     FROM $stores s
     LEFT JOIN (SELECT store_id, COUNT(*) AS orders, COUNT(DISTINCT status) AS statuses,
                       COUNT(DISTINCT DATE(created_at)) AS dates FROM $orders GROUP BY store_id) ow USING (store_id)
     LEFT JOIN (SELECT website_id, COUNT(*) AS products FROM $websites GROUP BY website_id) pw USING (website_id)
     WHERE s.store_id > 0 AND s.is_active = 1 ORDER BY s.store_id"
);
$inconsistencies['empty_stores'] = count(array_filter(
    $storeDistribution,
    static fn (array $store): bool => (int) $store['orders'] === 0 || (int) $store['website_products'] === 0
));
$inconsistencies['stores_without_order_variation'] = count(array_filter(
    $storeDistribution,
    static fn (array $store): bool => (int) $store['orders'] >= 100
        && ((int) $store['order_statuses'] < 2 || (int) $store['order_dates'] < 2)
));
$categoryDistribution = $db->fetchAll(
    "SELECT g.group_id, g.root_category_id, COUNT(c.entity_id) AS categories,
            SUM(EXISTS (SELECT 1 FROM $assignments a WHERE a.category_id = c.entity_id)) AS with_products,
            MAX(c.level) AS deepest_level
     FROM $storeGroups g
     LEFT JOIN $categories c ON c.path LIKE CONCAT('1/', g.root_category_id, '/%')
     WHERE g.group_id > 0 GROUP BY g.group_id, g.root_category_id ORDER BY g.group_id"
);
$inconsistencies['store_groups_without_assigned_categories'] = count(array_filter(
    $categoryDistribution,
    static fn (array $group): bool => (int) $group['with_products'] === 0
));
$result = [
    'expected' => $expected,
    'observed' => $observed,
    'inconsistencies' => $inconsistencies,
    'stores' => $storeDistribution,
    'categories' => $categoryDistribution,
    'order_items' => (int) $db->fetchOne("SELECT COUNT(*) FROM $items"),
    'order_distribution' => $db->fetchAll(
        "SELECT status, MIN(created_at) AS earliest, MAX(created_at) AS latest, COUNT(*) AS orders
         FROM $orders GROUP BY status ORDER BY status"
    ),
];

echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
exit($expected === $observed && !array_filter($inconsistencies) ? 0 : 1);
