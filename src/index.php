<?php
/*
    This file is a part of myTinyTodo.
    (C) Copyright 2009-2010,2020-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/


$checkDbExists = true; #TODO: only index page?
require_once('./init.php');


if ( access_token() == '' ) {
    update_token();
}

parseRoute( getIndexPath() );

MTTNotificationCenter::postDidFinishRequestNotification();



function parseRoute(string $path)
{
    if ($path === '/') {
        // if (is_logged()) {
        //     # redirect to /@<username> ?
        //     redirectExit(get_user_router_url(''));
        // }
        if (!is_logged()) {
            redirectHeader(routerMakeUrl('login', ['ret'=>'home']));
            return;
        }
        page_tasks();
    }
    else if ($path === '/login') {
        if (is_logged()) {
            redirectHeader( routerMakeUserUrl() );
            return;
        }
        page_login();
    }
    else if ($path === '/reset') {
        page_reset();
    }
    else if ($path === '/new-password') {
        page_new_password();
    }
    else if ($path === '/manifest') {
        page_manifest();
    }
    else if (preg_match("#^/@([^/]+)(.*)#", $path, $m)) {
        handleUser($m[1], $m[2]);
    }
    else if (preg_match("#^/settings/([^/]+)$#", $path, $m)) {
        handleUserSettings($m[1]);
    }
    else if (preg_match("#^/controlpanel/([^/]+)/?(.*)$#", $path, $m)) {
        handleControlPanel($m[1], $m[2]);
    }
    else {
        page_404();
    }
}

function getIndexPath(): string
{
    if (!MTT_USE_REWRITE || isset($_GET['p'])) {
        if (isset($_GET['p'])) {
            $path = $_GET['p'];
            if ($path === '' || $path[0] !== '/')
                return '/'. $path;
            return $path;
        }
        else if ('' !== ($_SERVER['QUERY_STRING'] ?? '')) {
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
    if ($path !== '' && 0 === strncmp($path, $uri, strlen($uri))) {
        $path = substr($path, strlen($uri) -1);
    }
    if ($path === '/index.php') {
        return '/';
    }
    return $path;
}

/*
    MTTVars::$requestedUserId and MTTVars::$requestedUsername must be already set
*/
function handleUserGoRoute(?string $queryString = null)
{
    if (!isset(MTTVars::$requestedUserId) || !MTTVars::$requestedUserId) {
        return page_404();
    }
    if ($queryString === null)
        $queryString = $_SERVER['QUERY_STRING'] ?? '';

    if ($queryString === '') {
        redirectHeader(routerMakeUserUrl());
        return;
    }

    parse_str($queryString, $q);
    unset($q['p']);

    if (isset($q['list'])) {
        $hash = ($q['list'] == 'alltasks') ? ['alltasks'] : ['list', (int)$q['list']];
        unset($q['list']);
        if (isset($q['tags'])) {
            $hash[] = 'tags';
            $hash[] = (string)$q['tags'];
            unset($q['tags']);
        }
        if (isset($q['search'])) {
            $hash[] = 'search';
            $hash[] = (string)$q['search'];
            unset($q['search']);
        }
        redirectWithHashRoute($hash);
    }
    else if (isset($q['task'])) {
        $listRepo = new ListRepo(DBConnection::instance());
        $listId = $listRepo->findListIdByTaskIdAndUserId((int)$q['task'], MTTVars::$requestedUserId);
        if ($listId) {
            $hash = [ 'list', $listId, 'search', '#'. (int)$q['task']];
            unset($q['task']);
            redirectWithHashRoute($hash);
        }
        else {
            return page_404();
        }
    }
}

function redirectWithHashRoute(array $hash)
{
    $url = routerMakeUserUrl();
    if (count($hash) > 0) {
        $encodedHash = implode("/", array_map("rawurlencode", $hash));
        $url .= "#$encodedHash";
    }
    redirectHeader($url);
}

function jsOptions()
{
    // Here we can use URIs instead of full URLs.
    $homeUrl = htmlspecialchars(Config::getUrl('url') ?? '');
    if ($homeUrl == '') {
        $homeUrl = get_mttinfo('mtt_uri');
    }
    $requestedUsername = MTTVars::$requestedUsername;
    if ($requestedUsername === '') {
        // homepage: the owner of requested lists is the logged-in user
        $requestedUsername = MTTVars::$username ?? username() ?? '';
    }
    $a = array(
        "token" => htmlspecialchars(access_token()),
        "me" => htmlspecialchars(username() ?? ''),          # logged-in username (may be empty for guest)
        "username" => htmlspecialchars($requestedUsername),  # the user who owns the requested lists
        "title" => get_unsafe_mttinfo('title'),
        "mttUrl" => get_mttinfo('mtt_uri'),
        "homeUrl" => $homeUrl,
        "apiUrl" =>  htmlspecialchars(apiMakeUrl('')),
        "goPrefix" => htmlspecialchars(routerGetUserGoPrefix()),
        "routerPrefix" => htmlspecialchars(routerMakeUrl('')),
        "tasksUrl" => get_mttinfo('tasks_uri'),
        "needAuth" => need_auth() ? true : false, //TODO: not needed in js
        "isLogged" => is_logged() ? true : false,
        "showdate" => Config::get('showdate') ? true : false,
        "showtime" => Config::get('showtime') ? true : false,
        "showdateInline" => Config::get('showdateInline') ? true : false,
        "duedatepickerformat" => htmlspecialchars(Config::get('dateformat2')),
        "firstdayofweek" => (int) Config::get('firstdayofweek'),
        "calendarIcon" => get_mttinfo('theme_url'). 'images/calendar.svg',
        "autotag" => Config::get('autotag') ? true : false,
        "markdown" => Config::get('markup') == 'v1' ? false : true,
        "newTaskCounter" => Config::get('newTaskCounter') ? true : false,
        "newTaskCounterIcon" => Config::get('newTaskCounterIcon') ? true : false,
        "lang" => Lang::instance()->jsStrings(),
    );
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
    if (MTT_DEBUG) {
        $flags |= JSON_PRETTY_PRINT;
    }
    $json = json_encode($a, $flags);
    if ($json === false) {
        error_log("MTT Error: Failed to encode array of options to JSON. Code: ". (int)json_last_error());
        echo "{}";
    }
    else {
        echo $json;
    }
}


function handleUser(string $username, string $path = '')
{
    MTTVars::$requestedUsername = trim($username);
    if (MTTVars::$requestedUsername === '')
        return page_404();

    if (isset(MTTVars::$username) && MTTVars::$requestedUsername === MTTVars::$username) {
        MTTVars::$requestedUserId = userId();
    }
    else {
        MTTVars::$requestedUserId = (int) (new UserRepo(DBConnection::instance()))->findUserIdByUsername(MTTVars::$requestedUsername);
    }

    if (!MTTVars::$requestedUserId)
        return page_404();

    if (!need_auth() && MTTVars::$requestedUserId !== userId())
        return page_404();

    if ($path === '' || $path === '/') {
        page_tasks();
        return;
    }
    else if ($path === '/go') {
        handleUserGoRoute($_SERVER['QUERY_STRING'] ?? '');
        return;
    }
    else if (substr($path, 0, 6) === '/list/') {
        $url = routerMakeUserUrl('', MTTVars::$requestedUsername) . '#'. substr($path, 1);
        redirectHeader($url);
        return;
    }
    else if (substr($path, 0, 6) === '/task/') {
        $taskId = (int)substr($path, 6);
        handleUserGoRoute("task=$taskId"); # hack
        return;
    }

    return page_404();
}

function page_404()
{
    http_response_code(404);
    print "<h1>Page Not Found</h1>";
}

function page_403()
{
    http_response_code(403);
    print "<h1>Forbidden</h1>";
}

function page_500()
{
    http_response_code(500);
    print "<h1>Error. See details in logs.</h1>";
}

function page_login()
{
    require_once(MTT_THEME_PATH. 'header.php');
    require_once(MTT_THEME_PATH. 'login.php');
    require_once(MTT_THEME_PATH. 'footer.php');
}

function page_tasks()
{
    require_once(MTT_THEME_PATH. 'header.php');
    require_once(MTT_THEME_PATH. 'tasks.php');
    require_once(MTT_THEME_PATH. 'footer.php');
}

/*
    Web app manifest (PWA)
*/
function page_manifest()
{
    $uri = get_unsafe_mttinfo('uri');
    $title = get_unsafe_mttinfo('title');
    $shortTitle = trim($title);
    if (mb_strlen($shortTitle) > 12) {
        $shortTitle = mb_substr($shortTitle, 0, 12);
    }
    if ($shortTitle === '') {
        $shortTitle = 'myTinyTodo';
    }
    $themeUrl = get_unsafe_mttinfo('theme_url');
    $manifest = [
        'id' => $uri,
        'name' => $title,
        'short_name' => $shortTitle,
        'description' => 'myTinyTodo',
        'lang' => Config::get('lang'),
        'start_url' => $uri,
        'scope' => $uri,
        'display' => 'standalone',
        'icons' => [
            [
                'src' => $themeUrl. 'images/icon-192.png',
                'sizes' => '192x192',
                'type' => 'image/png',
                'purpose' => 'any',
            ],
            [
                'src' => $themeUrl. 'images/icon-512.png',
                'sizes' => '512x512',
                'type' => 'image/png',
                'purpose' => 'any',
            ],
            [
                'src' => $themeUrl. 'images/icon-maskable-512.png',
                'sizes' => '512x512',
                'type' => 'image/png',
                'purpose' => 'maskable',
            ],
        ],
    ];
    header('Content-type: application/manifest+json; charset=utf-8');
    echo json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE ). "\n";
}

function page_reset()
{
    require_once(MTT_THEME_PATH. 'header.php');
    require_once(MTT_THEME_PATH. 'reset.php');
    require_once(MTT_THEME_PATH. 'footer.php');
}

function page_new_password()
{
    require_once(MTT_THEME_PATH. 'header.php');
    require_once(MTT_THEME_PATH. 'new-password.php');
    require_once(MTT_THEME_PATH. 'footer.php');
}


function handleControlPanel(string $page, string $argument)
{
    if (!is_logged()) {
        return page_403();
    }
    if (!is_admin()) {
        return page_403();
    }

    static $pages = [
        'general' => 'cp-general.php',
        'users' => 'cp-users.php',
        'backup' => 'cp-backup.php',
        'extensions' => 'cp-extensions.php',
        'ext-settings' => 'cp-ext-settings.php',
        'css' => 'cp-css.php',
        'updater' => 'cp-updater.php',
        'add-user' => 'cp-add-user.php',
        'edit-user' => 'cp-edit-user.php',
        'delete-user' => 'cp-delete-user.php',
    ];
    if (!isset($pages[$page])) {
        return page_404();
    }
    MTTVars::$settingsPage = 'controlpanel/'. $page;
    MTTVars::$settingsPageFile = MTTINC. 'settings/'. $pages[$page];
    MTTVars::$settingsPageArgument = $argument;
    //TODO: need to set page title in html head
    /** @disregard P1004 */
    define('MTT_PAGE', MTTVars::$settingsPageFile);
    require_once(MTTINC. 'settings/procs.php');
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        # in Demo mode we do nothing
        if (defined('MTT_DEMO')) {
            jsonPrint(['ok' => true, 'saved' => 0, 'msg' => __('demo_mode', true)]);
            return;
        }
        check_token();
        require_once(MTTVars::$settingsPageFile);
        return;
    }
    require_once(MTT_THEME_PATH. 'header.php');
    require_once(MTTINC. 'settings/cp-settings.php');
    require_once(MTT_THEME_PATH. 'footer.php');
}

function handleUserSettings(string $page)
{
    if (!is_logged()) {
        return page_403();
    }
    static $pages = [
        'general' => 'user-general.php',
        'account' => 'user-account.php',
    ];
    if (!isset($pages[$page])) {
        return page_404();
    }
    MTTVars::$settingsPage = 'settings/'. $page;
    MTTVars::$settingsPageFile = MTTINC. 'settings/'. $pages[$page];
    /** @disregard P1004 */
    define('MTT_PAGE', MTTVars::$settingsPageFile);
    require_once(MTTINC. 'settings/procs.php');
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        # in Demo mode we do nothing
        # user general settings handle demo mode itself
        if (defined('MTT_DEMO') && $page !== 'general') {
            jsonPrint(['ok' => true, 'msg' => __('demo_mode', true)]);
            return;
        }
        check_token();
        require_once(MTTVars::$settingsPageFile);
        return;
    }
    require_once(MTT_THEME_PATH. 'header.php');
    require_once(MTTINC. 'settings/user-settings.php');
    require_once(MTT_THEME_PATH. 'footer.php');
}


function isLoggedUserArea() : bool
{
    if (!is_logged())
        return false;
    if (MTTVars::$requestedUserId == 0)
        return true;
    if (MTTVars::$requestedUserId == userId())
        return true;
    return false;
}
