<?php
/*
    This file is a part of myTinyTodo.
    (C) Copyright 2009-2011,2019-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

if (!defined('MTTPATH')) {
    define('MTTPATH', dirname(__FILE__) .'/');
}

require_once(MTTPATH. 'includes/bootstrap.php');
require_once(MTTPATH. 'includes/functions.php');

initEnvironment();

if (isset($mttDeferRequestContext) && $mttDeferRequestContext) {
    return;
}

initRequestContext(MTTRoute::legacy(!isset($dontStartSession)));
