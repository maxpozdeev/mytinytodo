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
            path: getIndexPath(),
            method: strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            query: $_GET,
            cookies: $_COOKIE,
        );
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
