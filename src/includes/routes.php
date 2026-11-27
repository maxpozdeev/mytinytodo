<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

return [
    [
        'name' => 'home',
        'pattern' => '#^/?$#D',
        'handler' => 'handleHomeRoute',
        'methods' => ['GET'],
    ],
    [
        'name' => 'login',
        'pattern' => '#^/login$#D',
        'handler' => 'handleLoginRoute',
        'methods' => ['GET'],
    ],
    [
        'name' => 'reset',
        'pattern' => '#^/reset$#D',
        'handler' => 'page_reset',
        'methods' => ['GET'],
    ],
    [
        'name' => 'new-password',
        'pattern' => '#^/new-password$#D',
        'handler' => 'page_new_password',
        'methods' => ['GET'],
    ],
    [
        'name' => 'manifest',
        'pattern' => '#^/manifest$#D',
        'handler' => 'page_manifest',
        'methods' => ['GET'],
        'auth' => MTTAuthPolicy::None,
        'session' => MTTSessionPolicy::None,
        'token' => false,
        'extensions' => false,
    ],
    [
        'name' => 'rss',
        'pattern' => '#^/rss/?$#D',
        'handler' => 'page_rss',
        'methods' => ['GET'],
        'auth' => MTTAuthPolicy::None,
        'session' => MTTSessionPolicy::None,
        'token' => false,
        'extensions' => false,
    ],
    [
        'name' => 'export',
        'pattern' => '#^/export/?$#D',
        'handler' => 'page_export',
        'methods' => ['GET'],
        'auth' => MTTAuthPolicy::Session,
        'session' => MTTSessionPolicy::Lazy,
        'token' => false,
        'extensions' => false,
    ],
    [
        'name' => 'user',
        'pattern' => '#^/@([^/]+)(.*)$#D',
        'handler' => 'handleUser',
        'methods' => ['GET'],
    ],
    [
        'name' => 'settings',
        'pattern' => '#^/settings/([^/]+)$#D',
        'handler' => 'handleUserSettings',
        'methods' => ['GET', 'POST'],
    ],
    [
        'name' => 'controlpanel',
        'pattern' => '#^/controlpanel/([^/]+)/?(.*)$#D',
        'handler' => 'handleControlPanel',
        'methods' => ['GET', 'POST'],
    ],
];
