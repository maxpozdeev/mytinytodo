<?php
/*
    This file is a part of myTinyTodo.
    (C) Copyright 2009-2010,2020-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/


require_once(__DIR__. '/bootstrap.php');
require_once(__DIR__. '/includes/functions.php');
require_once(__DIR__. '/includes/api/ApiApplication.php');

initErrorHandling();

initEnvironment();

$appContext = ApplicationContext::fromGlobals();

if (ApiApplication::isApiRequest()) {
    $response = (new ApiApplication($appContext))->run();
    $response->send();
    return;
}

(new WebApplication(null, $appContext))->run();
