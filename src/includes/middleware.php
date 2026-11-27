<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

interface WebMiddleware
{
    public function handle(WebRequest $request, MTTRoute $route, Closure $next): void;
}


final class AuthContextMiddleware implements WebMiddleware
{
    public function handle(WebRequest $request, MTTRoute $route, Closure $next): void
    {
        if ($route->auth === MTTAuthPolicy::Session) {
            initSessionContext($route->session);
        }
        else if ($route->auth === MTTAuthPolicy::Stateless) {
            initStatelessAuth();
        }

        $next();
    }
}


final class LanguageMiddleware implements WebMiddleware
{
    public function handle(WebRequest $request, MTTRoute $route, Closure $next): void
    {
        initLanguage();
        $next();
    }
}


final class ExtensionsMiddleware implements WebMiddleware
{
    public function handle(WebRequest $request, MTTRoute $route, Closure $next): void
    {
        if ($route->extensions) {
            loadExtensions();
        }

        $next();
    }
}


final class TokenMiddleware implements WebMiddleware
{
    public function handle(WebRequest $request, MTTRoute $route, Closure $next): void
    {
        if ($route->token && access_token() === '') {
            update_token();
        }

        $next();
    }
}


final class FinishRequestMiddleware implements WebMiddleware
{
    public function handle(WebRequest $request, MTTRoute $route, Closure $next): void
    {
        $next();
        MTTNotificationCenter::postDidFinishRequestNotification();
    }
}


final class WebMiddlewarePipeline
{
    /**
     * @param WebMiddleware[] $middlewares
     */
    public function __construct(private readonly array $middlewares)
    {
    }

    public function handle(WebRequest $request, MTTRoute $route, Closure $handler): void
    {
        $next = $handler;
        foreach (array_reverse($this->middlewares) as $middleware) {
            $next = static fn() => $middleware->handle($request, $route, $next);
        }
        $next();
    }
}
