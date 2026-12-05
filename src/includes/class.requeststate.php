<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Per-request lifecycle.
 *
 * Resets request-scoped static state between requests. Used by worker.php in
 * long-running runtimes (FrankenPHP worker mode). Classic PHP-FPM does not
 * need it: every request starts with a fresh request context.
 */
final class RequestState
{
    public static function beginRequest(): void
    {
        MTTNotificationCenter::clear();
        MTTFilterCenter::clear();
        MTTMarkdown::reset();
        MTTTitleMarkup::reset();

        MTTVars::resetState();
        Config::resetUserConfig();
        Lang::reset();
    }

    public static function endRequest(): void
    {
        // Safety net: a request must not leave an open transaction on a shared
        // worker connection.
        if (DBConnection::isInitialized()) {
            try {
                DBConnection::instance()->rollbackIfActive();
            }
            catch (Throwable $e) {
                error_log('rollbackIfActive failed: '. $e->getMessage());
            }
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $_SESSION = [];

        self::beginRequest();
    }

    /**
     * Reset engine/extension state that persists in worker mode.
     * Call this after each frankenphp_handle_request() call, not inside the
     * request handler.
     */
    public static function cleanupRuntimeState(): void
    {
        error_clear_last();
        if (function_exists('libxml_clear_errors')) {
            libxml_clear_errors();
        }
        gc_collect_cycles();
    }
}
