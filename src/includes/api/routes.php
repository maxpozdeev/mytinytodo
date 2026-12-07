<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

return [
    '/lists' => [
        'GET'  => [ ListsController::class , 'get' ],
        'POST' => [ ListsController::class , 'post' ],
        'PUT'  => [ ListsController::class , 'put' ],
    ],
    '/lists/(-?\d+)' => [
        'GET'     => [ ListsController::class , 'getId' ],
        'PUT'     => [ ListsController::class , 'putId' ],
        'DELETE'  => [ ListsController::class , 'deleteId' ],
        'POST'    => [ ListsController::class , 'putId' ], //compatibility
    ],
    '/user/([^/]+)/lists' => [
        'GET'  => [ ListsController::class , 'get' ]    # lists of specific user
    ],
    '/tasks' => [
        'GET'     => [ TasksController::class , 'get' ],
        'POST'    => [ TasksController::class , 'post' ],
        'PATCH'   => [ TasksController::class , 'patch' ],
        'DELETE'  => [ TasksController::class , 'delete' ],
    ],
    '/user/([^/]+)/tasks' => [
        'GET'     => [ TasksController::class , 'get' ],
    ],
    '/tasks/(-?\d+)' => [
        'GET'     => [ TasksController::class , 'getId' ],
        'PUT'     => [ TasksController::class , 'putId' ],
        'DELETE'  => [ TasksController::class , 'deleteId' ],
        'POST'    => [ TasksController::class , 'putId' ], //compatibility
    ],
    '/tasks/(-?\d+)/position' => [
        'PUT'     => [ TasksController::class , 'putPosition' ],
    ],
    '/tasks/parseTitle' => [
        'POST' => [ TasksController::class , 'postParseTitle' ],
    ],
    '/tasks/previewNote' => [
        'POST' => [ TasksController::class , 'postPreviewNote' ],
    ],
    '/tasks/newTaskCounter' => [
        'POST' => [ TasksController::class , 'postNewTaskCounter' ],
    ],
    '/user/([^/]+)/tags/(-?\d+)' => [
        'GET'  => [ TagsController::class , 'getUserCloud' ]
    ],
    '/user/([^/]+)/suggestTags/(-?\d+)' => [
        'GET'  => [ TagsController::class , 'getSuggestions' ],
    ],
    '/(login|logout|session|resetPassword|newPassword)' => [
        'POST' => [ AuthController::class , 'postAction' ],
    ],
    '/ext-settings/(.+)' => [
        'GET'     => [ ExtSettingsController::class , 'get', false, ApiApplication::MTT_API_ENDPOINT_OWNER_CONTROLPANEL ],
        'PUT'     => [ ExtSettingsController::class , 'put', false, ApiApplication::MTT_API_ENDPOINT_OWNER_CONTROLPANEL ],
        'POST'    => [ ExtSettingsController::class , 'put', false, ApiApplication::MTT_API_ENDPOINT_OWNER_CONTROLPANEL ], //compatibility
    ]
];
