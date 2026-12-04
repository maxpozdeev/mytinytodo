<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Immutable web request data used by the web application.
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
     *     methods?: string[],
     *     auth?: MTTAuthPolicy,
     *     session?: MTTSessionPolicy,
     *     token?: bool,
     *     extensions?: bool
     * }> $routes
     */
    public function __construct(private readonly array $routes)
    {
    }

    public function resolve(WebRequest $request): MTTRoute
    {
        foreach ($this->routes as $definition) {
            if (preg_match($definition['pattern'], $request->path, $matches) !== 1) {
                continue;
            }

            $methods = $definition['methods'] ?? ['GET'];
            if (!in_array($request->method, $methods, true)) {
                return MTTRoute::methodNotAllowed($methods);
            }

            return new MTTRoute(
                name: $definition['name'],
                handler: $definition['handler'],
                params: array_slice($matches, 1),
                methods: $methods,
                auth: $definition['auth'] ?? MTTAuthPolicy::Session,
                session: $definition['session'] ?? MTTSessionPolicy::Required,
                token: $definition['token'] ?? true,
                extensions: $definition['extensions'] ?? true,
            );
        }

        return MTTRoute::notFound();
    }
}

/**
 * Web application layer: request, router and application.
 *
 * Route definitions live in includes/web/routes.php.
 */
final class WebApplication
{
    private readonly WebRouter $router;
    private readonly ?ApplicationContext $app;

    public function __construct(?WebRouter $router = null, ?ApplicationContext $app = null)
    {
        $this->router = $router ?? new WebRouter(require MTTINC. 'web/routes.php');
        $this->app = $app;
    }

    public function run(WebRequest|string|null $request = null): void
    {
        try {
            if (is_string($request)) {
                $request = WebRequest::forPath($request);
            }
            $request ??= WebRequest::fromGlobals();

            $route = $this->router->resolve($request);

            if ($route->name === 'methodNotAllowed') {
                header('Allow: '. implode(', ', $route->methods));
            }

            if ($route->auth === MTTAuthPolicy::Session) {
                initSessionContext($route->session);
            }
            else if ($route->auth === MTTAuthPolicy::Stateless) {
                initStatelessAuth();
            }

            initLanguage();

            if ($route->extensions) {
                loadAndInitExtensions();
            }

            if ($route->token && access_token() === '') {
                update_token();
            }

            $this->dispatch($route);

            MTTNotificationCenter::postDidFinishRequestNotification();
        }
        catch (HttpException $e) {
            $e->toResponse()->send();
        }
        catch (Throwable $e) {
            logThrowable($e);
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-type: text/html; charset=utf-8');
                echo MTT_DEBUG ? '<pre>'. htmlspecialchars((string)$e). '</pre>' : '<h1>Internal Server Error</h1>';
            }
        }
    }

    private function dispatch(MTTRoute $route): void
    {
        call_user_func_array($route->handler, $route->params);
    }
}
