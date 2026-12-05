<?php
/*
    This file is a part of myTinyTodo.
    (C) Copyright 2009-2010,2020-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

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
    $homeUrl = htmlspecialchars(Config::getConfig()->getUrl('url') ?? '');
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
        "title" => get_unsafe_mttinfo('title'),              # probably not used in js, left for compatibility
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

    if (null !== MTTVars::$username && MTTVars::$requestedUsername === MTTVars::$username) {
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

function page_405()
{
    http_response_code(405);
    print "<h1>Method Not Allowed</h1>";
}

function page_500()
{
    http_response_code(500);
    print "<h1>Error. See details in logs.</h1>";
}

function handleHomeRoute(): void
{
    if (!is_logged()) {
        redirectHeader(routerMakeUrl('login', ['ret' => 'home']));
        return;
    }
    page_tasks();
}


function handleLoginRoute(): void
{
    if (is_logged()) {
        redirectHeader(routerMakeUserUrl());
        return;
    }
    page_login();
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


/*
    RSS feed of a list
*/
function page_rss()
{
    require_once(MTTINC. 'class.rss.php');

    $listParam = _get('list');
    $listId = is_string($listParam) ? (int) $listParam : 0;

    $list = (new ListRepo(DBConnection::instance()))->findRealListById($listId);
    if (!$list) {
        http_response_code(404);
        _e('listNotFound');
        return;
    }

    $keyParam = _get('key');
    $key = is_string($keyParam) ? trim($keyParam) : '';

    if (!canReadList($list, $key)) {
        http_response_code(403);
        _e('denied');
        return;
    }

    $feedParam = _get('feed');
    $feedType = is_string($feedParam) ? $feedParam : '';

    $taskRepo = new TaskRepo(DBConnection::instance());
    $feed = new MTTRSSFeed($list, $taskRepo, $key);
    $feed->feedType($feedType);
    $feed->print();
}


/*
    CSV/iCal export of a list
*/
function page_export()
{
    require_once(MTTINC. 'class.listexport.php');

    $listId = (int)_get('list');
    $list = (new ListRepo(DBConnection::instance()))->findRealListById($listId);
    if (!$list) {
        if (is_logged()) {
            http_response_code(404);
            _e('listNotFound');
        }
        else {
            http_response_code(403);
            _e('denied');
        }
        return;
    }

    $key = trim((string)_get('key'));
    if (!canReadList($list, $key)) {
        http_response_code(403);
        _e('denied');
        return;
    }

    $taskRepo = new TaskRepo(DBConnection::instance());
    $tasks = $taskRepo->findTasks([$list->id], null, [], '', TaskRepo::SORT_DATE_CREATED);

    $export = new MTTListExport($list, $tasks);

    switch (_get('format')) {
        case 'csv':
            $export->printCSV();
            break;
        case 'ical':
            $export->printICal();
            break;
        default:
            http_response_code(400);
            print "Unsupported format requested.";
    }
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
        'general' => ['cp-general.php', 'set_general'],
        'users' => ['cp-users.php', 'set_users'],
        'backup' => ['cp-backup.php', 'set_backup'],
        'extensions' => ['cp-extensions.php', 'set_extensions'],
        'ext-settings' => ['cp-ext-settings.php', 'set_extensions'],
        'css' => ['cp-css.php', 'set_customcss'],
        'updater' => ['cp-updater.php', 'set_updater'],
        'add-user' => ['cp-add-user.php', 'set_adduser'],
        'edit-user' => ['cp-edit-user.php', 'set_edituser'],
        'delete-user' => ['cp-delete-user.php', 'set_deleteuser'],
    ];
    if (!isset($pages[$page])) {
        return page_404();
    }
    [$file, $titleKey] = $pages[$page];
    MTTVars::$settingsPage = 'controlpanel/'. $page;
    MTTVars::$settingsPageFile = MTTINC. 'settings/'. $file;
    MTTVars::$settingsPageArgument = $argument;
    # TODO: need to set better title for ext-settings
    MTTVars::$pageTitle = __($titleKey) . ' - ' . __('a_controlpanel');
    require_once(MTTINC. 'settings/procs.php');
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        # in Demo mode we do nothing
        if (defined('MTT_DEMO')) {
            jsonSend(['ok' => true, 'saved' => 0, 'msg' => __('demo_mode', true)]);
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
        'general' => ['user-general.php', 'set_general'],
        'account' => ['user-account.php', 'set_account'],
        'notifications' => ['user-notifications.php', 'set_notifications'],
    ];
    if (!isset($pages[$page])) {
        return page_404();
    }
    [$file, $titleKey] = $pages[$page];
    MTTVars::$settingsPage = 'settings/'. $page;
    MTTVars::$settingsPageFile = MTTINC. 'settings/'. $file;
    MTTVars::$pageTitle = __($titleKey) . ' - ' . __('a_settings');
    require_once(MTTINC. 'settings/procs.php');
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        # in Demo mode we do nothing
        # user general settings handle demo mode itself
        if (defined('MTT_DEMO') && $page !== 'general') {
            jsonSend(['ok' => true, 'msg' => __('demo_mode', true)]);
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
