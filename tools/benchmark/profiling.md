# Benchmark resource diagnostics

Run these diagnostics on the isolated fixture after generation, indexing and other traffic have finished. Keep the regular Chromium runs for the latency comparison. The diagnostics explain where PHP and database work is spent.

## PHP and query shapes

`profile.php` renders one allowlisted GET inside the Magento CLI process. It uses a fresh session with an active fixture administrator’s Magento role. The original controllers still check permissions. Use a dedicated test account for profiling because Magento updates its session tracking and may invalidate the account’s other sessions. Use the browser runner for authentication, browser timing and the sequence of requests a real screen makes.

```bash
umask 077
HYVA_BENCH_PROFILE_USER=$(jq -r '.accounts[0].username' "$HYVA_BENCH_CREDENTIALS") \
docker exec -i -e HYVA_BENCH_PROFILE_USER admin-benchmark-php-fpm-1 \
  php -- /var/www/html https://app.admin-benchmark.test/ orders \
  < tools/benchmark/profile.php > /tmp/stock-orders-profile.json
```

Repeat with the same cache preparation and role on each stack. Use `products`, `orders` and `configuration` for documents. Stock listings can also load data through `products-render` and `orders-render`. Compare those refreshes separately with native `products-fragment` and `orders-fragment`. These four data scenarios replay the default browser sort and accept a final `search=term` or `page=number` argument to profile a slow search or deep page. Use `categories`, `product-edit` and `order-view` for edit and detail checks. The two entity detail scenarios use fixture record 1.

The report includes the renderer, PHP user and system CPU, allocated peak memory during dispatch and rendering, and default database connection query counts and elapsed time. Query groups show the SQL verb, table identifiers, fingerprint, calls and slowest duration. The script writes no statement text, values, HTML, session keys or credentials. Its profiler is local to the CLI process and requires no MariaDB configuration change. The profiler itself adds time and memory, so compare these runs separately from uninstrumented browser runs.

## Container resources

`resources.mjs` samples Docker cgroup v2 CPU and memory before, during and after a separate browser run. It records total CPU time and the highest observed memory value per container, including cache and other processes. A shorter interval can capture more transient peaks. Use the same interval on both stacks and record any missed samples.

```bash
node tools/benchmark/resources.mjs \
  --container admin-benchmark-php-fpm-1 --container admin-benchmark-db-1 \
  --output /tmp/stock-resource-profile.json -- \
  node tools/benchmark/run.mjs --stack stock --output /tmp/stock-profile-browser.json
```

The wrapped runner reads `HYVA_BENCH_CREDENTIALS` and `HYVA_BENCH_CHROME`. Pass the same workload and browser options as the uninstrumented run. The sampler uses separate processes to keep the browser runner unchanged. Run it again with the Hyvä stack and new output paths.
