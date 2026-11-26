<?php
declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;

if ($argc !== 3 || !is_file($argv[1] . '/app/bootstrap.php')) {
    fwrite(STDERR, "Usage: php distribute-orders.php <isolated-magento-root> <fixture-base-url>\n");
    exit(2);
}

require $argv[1] . '/app/bootstrap.php';

$services = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$scope = $services->get(ScopeConfigInterface::class);
if (rtrim($argv[2], '/') !== rtrim((string) $scope->getValue('web/secure/base_url'), '/')) {
    fwrite(STDERR, "The fixture base URL does not match this installation.\n");
    exit(2);
}

$resources = $services->get(ResourceConnection::class);
$db = $resources->getConnection();
$orders = $db->quoteIdentifier($resources->getTableName('sales_order'));
$grid = $db->quoteIdentifier($resources->getTableName('sales_order_grid'));
$maxId = (int) $db->fetchOne("SELECT MAX(entity_id) FROM $orders");
if ($maxId === 0) {
    fwrite(STDERR, "Generate the fixture orders first.\n");
    exit(2);
}

for ($first = 0; $first < $maxId; $first += 10000) {
    $db->query(
        "UPDATE $orders AS o JOIN $grid AS g ON g.entity_id = o.entity_id
         SET o.created_at = TIMESTAMPADD(DAY, -MOD(o.entity_id * 31, 365), '2025-12-31'),
             g.created_at = TIMESTAMPADD(DAY, -MOD(o.entity_id * 31, 365), '2025-12-31'),
             o.state = CASE MOD(o.entity_id DIV 3, 10)
                 WHEN 1 THEN 'canceled' WHEN 2 THEN 'holded' WHEN 3 THEN 'processing' ELSE 'new' END,
             o.status = CASE MOD(o.entity_id DIV 3, 10)
                 WHEN 1 THEN 'canceled' WHEN 2 THEN 'holded' WHEN 3 THEN 'processing' ELSE 'pending' END,
             g.status = CASE MOD(o.entity_id DIV 3, 10)
                 WHEN 1 THEN 'canceled' WHEN 2 THEN 'holded' WHEN 3 THEN 'processing' ELSE 'pending' END
         WHERE o.entity_id > ? AND o.entity_id <= ?",
        [$first, $first + 10000]
    );
}

echo "Distributed generated order dates and statuses in the order and grid tables.\n";
