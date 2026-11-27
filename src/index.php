<?php
/*
    This file is a part of myTinyTodo.
    (C) Copyright 2009-2010,2020-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/


$checkDbExists = true; #TODO: only index page?
$mttDeferRequestContext = true;
require_once('./init.php');

(new WebApplication())->run();
