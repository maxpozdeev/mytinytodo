<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * FrankenPHP worker entry point.
 */

if (!function_exists('frankenphp_handle_request')) {
    fwrite(STDERR, "worker.php must be run by FrankenPHP in worker mode\n");
    exit(1);
}

require_once(__DIR__. '/bootstrap.php');
require_once(__DIR__. '/includes/functions.php');
require_once(__DIR__. '/includes/api/ApiApplication.php');
require_once(__DIR__. '/includes/class.requeststate.php');

initErrorHandling();
initEnvironment(false); // boot once: DB connection and app config are reused by requests

$appContext = ApplicationContext::fromGlobals();

$handler = static function () use ($appContext): void {
    try {
        RequestState::beginRequest();
        try {
            // Reload app config so control panel changes are visible without a worker restart.
            Config::loadAppConfig();
            date_default_timezone_set(Config::get('timezone'));
            set_nocache_headers();

            if (ApiApplication::isApiRequest()) {
                $response = (new ApiApplication($appContext))->run();
                $response->send();
                return;
            }

            (new WebApplication(null, $appContext))->run();
        }
        finally {
            RequestState::endRequest();
        }
    }
    catch (Throwable $e) {
        logThrowable($e);
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-type: application/json; charset=utf-8');
            echo json_encode([
                    'ok' => false,
                    'error' => MTT_DEBUG ? $e->getMessage() : 'Internal server error'
                ],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        }
    }
};

$maxRequests = (int)($_SERVER['MAX_REQUESTS'] ?? 0);
for ($nbRequests = 0; !$maxRequests || $nbRequests < $maxRequests; ++$nbRequests) {
    $keepRunning = \frankenphp_handle_request($handler);
    RequestState::cleanupRuntimeState();
    if (!$keepRunning) {
        break;
    }
}
