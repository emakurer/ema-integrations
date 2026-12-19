<?php
/**
 * Autoload framework-agnostic module classes without Magento.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'EmaKurer\\Shipping\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    $path = dirname(__DIR__) . '/' . $relative;
    if (is_file($path)) {
        require $path;
    }
});
