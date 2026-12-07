<?php

declare(strict_types=1);

// Minimal PSR-4 autoloader for using TwPhp without Composer:  require 'path/to/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Hyva\\TwPhp\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
