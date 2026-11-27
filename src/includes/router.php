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

function resolveRoute(string $path): MTTRoute
{
    if ($path === '/' || $path === '') {
        return new MTTRoute(
            name: 'home',
            handler: 'handleHomeRoute',
        );
    }

    if ($path === '/login') {
        return new MTTRoute(
            name: 'login',
            handler: 'handleLoginRoute',
        );
    }

    if ($path === '/reset') {
        return new MTTRoute(
            name: 'reset',
            handler: 'page_reset',
        );
    }

    if ($path === '/new-password') {
        return new MTTRoute(
            name: 'new-password',
            handler: 'page_new_password',
        );
    }

    if ($path === '/manifest') {
        return new MTTRoute(
            name: 'manifest',
            handler: 'page_manifest',
            auth: MTTAuthPolicy::None,
            session: MTTSessionPolicy::None,
            token: false,
            extensions: false,
        );
    }

    if ($path === '/rss') {
        return new MTTRoute(
            name: 'rss',
            handler: 'page_rss',
            auth: MTTAuthPolicy::None,
            session: MTTSessionPolicy::None,
            token: false,
            extensions: false,
        );
    }

    if ($path === '/export') {
        return new MTTRoute(
            name: 'export',
            handler: 'page_export',
            auth: MTTAuthPolicy::Session,
            session: MTTSessionPolicy::Lazy,
            token: false,
            extensions: false,
        );
    }

    if (preg_match('#^/@([^/]+)(.*)$#D', $path, $m)) {
        return new MTTRoute(
            name: 'user',
            handler: 'handleUser',
            params: [$m[1], $m[2]],
        );
    }

    if (preg_match('#^/settings/([^/]+)$#D', $path, $m)) {
        return new MTTRoute(
            name: 'settings',
            handler: 'handleUserSettings',
            params: [$m[1]],
        );
    }

    if (preg_match('#^/controlpanel/([^/]+)/?(.*)$#D', $path, $m)) {
        return new MTTRoute(
            name: 'controlpanel',
            handler: 'handleControlPanel',
            params: [$m[1], $m[2]],
        );
    }

    return MTTRoute::notFound();
}

function dispatchRoute(MTTRoute $route): void
{
    call_user_func_array($route->handler, $route->params);
}
