<?php

/**
 * API Theme - Main Entry Point
 *
 * Uses Composer PSR-4 autoloading for App namespace.
 * All initialization code is in bootstrap.php.
 */

// Load Composer autoloader
$vendorAutoload = __DIR__ . '/vendor/autoload.php';
if (file_exists($vendorAutoload)) {
    require_once $vendorAutoload;
}
// Load routes
require_once __DIR__ . '/routes/api.php';
// Load bootstrap (theme initialization)
require_once __DIR__ . '/bootstrap.php';