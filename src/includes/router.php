<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

enum MTTSessionPolicy: string
{
    case None = 'none';
    case Lazy = 'lazy';
    case Required = 'required';
}

enum MTTAuthPolicy: string
{
    case None = 'none';
    case Stateless = 'stateless';
    case Session = 'session';
}

/**
 * Web route definition.
 */
final class MTTRoute
{
    public function __construct(
        public readonly string $name,
        public readonly Closure|string|array $handler,
        public readonly array $params = [],
        public readonly MTTAuthPolicy $auth = MTTAuthPolicy::Session,
        public readonly MTTSessionPolicy $session = MTTSessionPolicy::Required,
        public readonly bool $token = true,
        public readonly bool $extensions = true,
    ) {
    }

    /**
     * MTTRoute for a legacy entry point that calls init.php directly.
     */
    public static function legacy(bool $session): self
    {
        return new self(
            name: 'legacy',
            handler: static fn() => null,
            auth: $session ? MTTAuthPolicy::Session : MTTAuthPolicy::None,
            session: $session ? MTTSessionPolicy::Required : MTTSessionPolicy::None,
            token: $session,
            extensions: true,
        );
    }

    public static function notFound(): self
    {
        return new self(
            name: 'notFound',
            handler: 'page_404',
            auth: MTTAuthPolicy::None,
            session: MTTSessionPolicy::None,
            token: false,
            extensions: false,
        );
    }
}

/**
 * Return the requested web path.
 */
function getIndexPath(): string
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

function dispatchRoute(MTTRoute $route): void
{
    call_user_func_array($route->handler, $route->params);
}
