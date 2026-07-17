<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

try {
    $storagePath = getenv('APP_STORAGE_PATH') ?: '/tmp/storage';

    foreach ([
        $storagePath,
        $storagePath.'/framework/cache/data',
        $storagePath.'/framework/sessions',
        $storagePath.'/framework/testing',
        $storagePath.'/framework/views',
        $storagePath.'/logs',
        '/tmp/views',
    ] as $path) {
        if (! is_dir($path)) {
            mkdir($path, 0777, true);
        }
    }

    if (($_SERVER['REQUEST_URI'] ?? '/') === '/_vercel-health') {
        header('Content-Type: application/json');
        echo json_encode([
            'ok' => true,
            'php' => PHP_VERSION,
            'vendor' => file_exists(__DIR__.'/../vendor/autoload.php'),
            'bootstrap' => file_exists(__DIR__.'/../bootstrap/app.php'),
            'storageWritable' => is_writable($storagePath),
        ]);
        return;
    }

    if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
        require $maintenance;
    }

    require __DIR__.'/../vendor/autoload.php';
    require __DIR__.'/request_parse_body_compat.php';

    /** @var Application $app */
    $app = require_once __DIR__.'/../bootstrap/app.php';
    $app->useStoragePath($storagePath);

    $app->handleRequest(Request::capture());
} catch (Throwable $e) {
    error_log('[Vercel Laravel Bootstrap Error] '.$e::class.': '.$e->getMessage());
    error_log($e->getTraceAsString());

    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'message' => 'Laravel bootstrap failed. Check Vercel Function Logs for the full exception.',
        'exception' => $e::class,
    ]);
}
