<?php
/*
    This file is a part of myTinyTodo.
    (C) Copyright 2009-2010,2020-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/


require_once(__DIR__. '/bootstrap.php');
require_once(__DIR__. '/includes/functions.php');
require_once(__DIR__. '/includes/api/ApiApplication.php');

if (!($GLOBALS['mttApiContextInitialized'] ?? false)) {
    initEnvironment();
}

if (ApiApplication::isApiRequest()) {
    (new ApiApplication())->run();
    return;
}

(new WebApplication())->run();
