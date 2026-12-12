<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    // phpcs:ignore Magento2.Security.LanguageConstruct.ExitUsage -- a CLI script ends with its exit status.
    exit;
}

// Invoked in the Warden PHP container. Stream the local test database directly to the disposable database.
// phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
$config = (require '/var/www/html/app/etc/env.php')['db']['connection']['default'];
putenv('MYSQL_PWD=' . $config['password']);
// phpcs:ignore Magento2.Security.InsecureFunction.Found -- a CLI script hands over to the command it prepared.
pcntl_exec('/usr/bin/mariadb-dump', [
    '--host=' . $config['host'], '--user=' . $config['username'], '--single-transaction',
    '--quick', '--skip-lock-tables', '--no-tablespaces', '--skip-triggers', '--', $config['dbname'],
]);
// phpcs:ignore Magento2.Security.LanguageConstruct.ExitUsage -- a CLI script ends with its exit status.
exit(1);
