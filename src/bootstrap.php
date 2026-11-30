<?php
declare(strict_types=1);

/**
 * Loads configuration and registers the autoloader.
 * Every entry point (web or CLI) requires this file first.
 */

define('CIS_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'Cis\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = CIS_ROOT . '/src/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

Cis\Core\Env::load(CIS_ROOT . '/.env');
date_default_timezone_set('UTC');

// Never show internal error details to the public outside development.
ini_set('display_errors', Cis\Core\Env::get('CIS_ENV') === 'development' ? '1' : '0');
ini_set('log_errors', '1');
