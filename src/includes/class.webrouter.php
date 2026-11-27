<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Resolves a web path to a route definition.
 */
final class WebRouter
{
    /**
     * @param array<int, array{
     *     name: string,
     *     pattern: string,
     *     handler: Closure|string|array,
     *     auth?: MTTAuthPolicy,
     *     session?: MTTSessionPolicy,
     *     token?: bool,
     *     extensions?: bool
     * }> $routes
     */
    public function __construct(private readonly array $routes)
    {
    }

    public function resolve(string $path): MTTRoute
    {
        foreach ($this->routes as $definition) {
            if (preg_match($definition['pattern'], $path, $matches) !== 1) {
                continue;
            }

            return new MTTRoute(
                name: $definition['name'],
                handler: $definition['handler'],
                params: array_slice($matches, 1),
                auth: $definition['auth'] ?? MTTAuthPolicy::Session,
                session: $definition['session'] ?? MTTSessionPolicy::Required,
                token: $definition['token'] ?? true,
                extensions: $definition['extensions'] ?? true,
            );
        }

        return MTTRoute::notFound();
    }
}
