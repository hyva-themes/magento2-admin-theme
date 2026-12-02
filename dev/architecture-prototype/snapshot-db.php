<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Invoked in the Warden PHP container. Stream the local test database directly to the disposable database.
$config = (require '/var/www/html/app/etc/env.php')['db']['connection']['default'];
putenv('MYSQL_PWD=' . $config['password']);
pcntl_exec('/usr/bin/mariadb-dump', [
    '--host=' . $config['host'], '--user=' . $config['username'], '--single-transaction',
    '--quick', '--skip-lock-tables', '--no-tablespaces', '--skip-triggers', '--', $config['dbname'],
]);
exit(1);
