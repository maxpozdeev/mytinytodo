<?php
/*
    This file is a part of myTinyTodo.
    (C) Copyright 2009-2010,2020-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/


require_once(__DIR__. '/includes/bootstrap.php');
require_once(__DIR__. '/includes/functions.php');

initEnvironment();

(new WebApplication())->run();
