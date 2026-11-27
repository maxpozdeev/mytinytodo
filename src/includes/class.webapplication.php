<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Web request application.
 *
 * Centralizes the web request flow.
 * Route definitions live in includes/routes.php;
 */
final class WebApplication
{
    private readonly WebRouter $router;

    public function __construct(?WebRouter $router = null)
    {
        $this->router = $router ?? new WebRouter(require MTTINC. 'routes.php');
    }

    public function run(?string $path = null): void
    {
        $route = $this->router->resolve($path ?? getIndexPath());

        initRequestContext($route);

        if ($route->token && access_token() === '') {
            update_token();
        }

        dispatchRoute($route);

        MTTNotificationCenter::postDidFinishRequestNotification();
    }
}
