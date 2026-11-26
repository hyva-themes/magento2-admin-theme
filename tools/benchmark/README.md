# Hyvä Admin benchmark fixtures

Use a disposable Magento Open Source installation with its own database, cache and search services. Keep the exact Composer lock for both renderers. The rehearsal profile creates 4 storefront store views, 1,000 products and 10,000 orders. The full profile creates 30 storefront store views, 100,000 products and 1 million orders.

Copy `rehearsal.xml` or `full.xml` into `setup/performance-toolkit/profiles/ce` on the fixture install, with a distinct filename. Magento resolves the profile’s XIncludes and fixture DI file relative to that directory.

```bash
php bin/magento setup:performance:generate-fixtures setup/performance-toolkit/profiles/ce/hyva-admin-rehearsal.xml
php /path/to/distribute-orders.php . https://admin-benchmark.test/
php /path/to/check-fixture.php . setup/performance-toolkit/profiles/ce/hyva-admin-rehearsal.xml
```

Generate the full profile against an empty catalog and order table after completing the rehearsal. Count active storefront views without the admin store and verify storefront assignments, sales grid rows, order items and full-text index coverage. Store the fixture report, indexer status and a snapshot before enabling the pilot extensions or recording measurements. The distribution script uses a fixed date range and varies order states in both the source and grid tables so the same filters can be replayed on both stacks.

For stock runs, use the configured Magento backend with Hyvä modules disabled. Compare the native renderer on the same data and services. Record any fallback runs separately. Use identical roles, store selections, filters, columns, network/cache conditions and concurrent session levels. Check expected records and save results before comparing timings.
