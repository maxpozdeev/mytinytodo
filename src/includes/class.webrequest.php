<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Immutable web request data used by the web application and middleware.
 */
final class WebRequest
{
    private function __construct(
        public readonly string $path,
        public readonly string $method,
        public readonly array $query,
        public readonly array $cookies,
    ) {
    }

    public static function fromGlobals(): self
    {
        return new self(
            path: self::pathFromGlobals(),
            method: strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            query: $_GET,
            cookies: $_COOKIE,
        );
    }

    private static function pathFromGlobals(): string
    {
        if (!Env::instance()->useRewrite() || isset($_GET['p'])) {
            if (isset($_GET['p']) && is_string($_GET['p'])) {
                $path = $_GET['p'];
                if ($path === '' || $path[0] !== '/') {
                    return '/'. $path;
                }
                return $path;
            }
            if ('' !== ($_SERVER['QUERY_STRING'] ?? '')) {
                return '/go'; #hack
            }
            return '/';
        }

        $path = $_SERVER['REQUEST_URI'] ?? '';
        if (false !== $p = strpos($path, '?')) {
            $path = substr($path, 0, $p);
        }

        $uri = get_unsafe_mttinfo('uri');
        # uri is smth like '/' or '/mtt/'
        # strip the uri prefix from the path
        if ($path !== '' && str_starts_with($path, $uri)) {
            $path = substr($path, strlen($uri) - 1);
        }
        if ($path === '/index.php') {
            return '/';
        }
        return $path;
    }

    public static function forPath(
        string $path,
        string $method = 'GET',
        array $query = [],
        array $cookies = []
    ): self {
        return new self(
            path: $path,
            method: strtoupper($method),
            query: $query,
            cookies: $cookies,
        );
    }
}
