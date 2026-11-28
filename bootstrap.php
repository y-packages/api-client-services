<?php

declare(strict_types=1);

/*
 * YakNet API Client Services — Universal Dynamic Linker & Bootstrap
 *
 * When installed via Composer (default distribution archive), all 858+ service classes
 * are bundled inside `dist/api-client-services.ydl` (~411 KB) and linked directly in-memory
 * via YakNet DynLink with zero disk thrashing.
 *
 * If installed with `--prefer-source` or during development, fallback PSR-4 autoloader
 * loads files directly from `src/`.
 */

// If Client class is already declared, skip initialization
if (class_exists(\YakNet\Api\Client::class, false)) {
    return;
}

$ydlBinary = __DIR__ . '/dist/api-client-services.ydl';

// 1. Force source mode if explicitly requested by environment (e.g. YAKNET_SDK_SOURCE=1) or during static analysis
if ((getenv('YAKNET_SDK_SOURCE') === '1' || defined('__PHPSTAN_RUNNING__')) && is_dir(__DIR__ . '/src')) {
    return;
}

// 2. High-Performance DynLink In-Memory Runtime
if (file_exists($ydlBinary) && class_exists(\YakNet\DynLink\DynLink::class)) {
    \YakNet\DynLink\DynLink::load($ydlBinary, [
        'auto_link' => true,
        'verify_checksum' => true,
    ]);
    return;
}

// 3. Fallback: If .ydl binary is absent, ensure PSR-4 autoloader loads from src/
if (is_dir(__DIR__ . '/src')) {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'YakNet\\Api\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))) . '.php';
        $file = __DIR__ . '/src/' . $rel;
        if (file_exists($file)) {
            require_once $file;
        }
    });
}
