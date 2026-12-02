<?php

declare(strict_types=1);

/**
 * PSR-4 autoloader for this plugin's own classes.
 *
 * The plugin has no runtime dependencies, so Composer's autoloader would only
 * map this one namespace onto src/. Doing it here lets the release zip ship
 * without vendor/.
 */
if (! defined('ABSPATH')) {
    exit;
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'ZirkelDesign\\AutoFocalPoint\\';

    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = __DIR__.'/src/'.str_replace('\\', '/', $relative).'.php';

    if (is_file($path)) {
        require_once $path;
    }
});
