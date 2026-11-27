<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

if (!defined('MTTPATH')) {
    define('MTTPATH', __DIR__. '/');
}

if (PHP_VERSION_ID < 80100) {
    die("PHP 8.1 or above is required");
}


if (!defined('MTTINC'))
    define('MTTINC', MTTPATH. 'includes/');
if (!defined('MTT_CONTENT_PATH'))
    define('MTT_CONTENT_PATH', MTTPATH. 'content/');

requireConfig();

require_once(MTTINC. 'class.env.php');
Env::init();
$env = Env::instance();

if (!defined('MTT_THEME')) {
    define('MTT_THEME', 'theme');
    define('MTT_THEME_PATH', MTTINC. 'theme/');
}
else {
    define('MTT_THEME_PATH', MTT_CONTENT_PATH. MTT_THEME. '/');
}

// TODO: legacy constants for not yet migrated code and extensions.
// Environment settings must be defined in config.php; defaults live in Env.
if (!defined('MTT_USE_REWRITE')) {
    define('MTT_USE_REWRITE', $env->useRewrite());
}
if (!defined('MTT_DEBUG')) {
    define('MTT_DEBUG', $env->isDebug());
}
if (!defined('MTT_MULTIUSER')) {
    define('MTT_MULTIUSER', $env->isMultiuser() ? 1 : 0);
}

if ($env->isDebug()) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('log_errors', '1');
}

require_once(MTTINC. 'vars.php');
require_once(MTTINC. 'common.php');
require_once(MTTINC. 'classes.php');
require_once(MTTINC. 'router.php');
require_once(MTTINC. 'class.webrequest.php');
require_once(MTTINC. 'middleware.php');
require_once(MTTINC. 'class.webrouter.php');
require_once(MTTINC. 'class.dbconnection.php');
require_once(MTTINC. 'class.config.php');
require_once(MTTINC. 'class.lang.php');
require_once(MTTINC. 'notifications.php');
require_once(MTTINC. 'filters.php');
require_once(MTTINC. 'markup.php');
require_once(MTTINC. 'entities.php');
require_once(MTTINC. 'repository.list.php');
require_once(MTTINC. 'repository.tag.php');
require_once(MTTINC. 'repository.task.php');
require_once(MTTINC. 'repository.user.php');
require_once(MTTINC. 'pages.php');
require_once(MTTINC. 'class.webapplication.php');

final class NotInstalledException extends RuntimeException
{
}


/**
 * Initialize the application environment: database, app config and timezone.
 * No session or user-specific data is loaded here.
 */
function initEnvironment(bool $httpHeaders = true): void
{
    try {
        configureDbConnection();
    }
    catch (NotInstalledException $e) {
        reportNotInstalled();
    }

    Config::loadAppConfig();

    date_default_timezone_set(Config::get('timezone'));

    if (Env::instance()->extensionsEnabled() && !defined('MTT_EXT')) {
        define('MTT_EXT', MTTPATH. 'ext/');
    }

    if ($httpHeaders) {
        set_nocache_headers();
    }
}


function verifyInstallation(): void
{
    $db = DBConnection::instance();
    if (!$db->tableExists($db->prefix. 'users')) {
        throw new NotInstalledException();
    }
}


function reportNotInstalled(): never
{
    $message = "Need to create or update the database. Run setup.php first.";
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message. "\n");
        exit(1);
    }

    die($message. " <a href=setup.php>setup.php</a>");
}


function need_auth(): bool
{
    return Env::instance()->isMultiuser();
}


function configureDbConnection(): void
{
    $env = Env::instance();

    # MySQL Database Connection
    if ($env->dbType() == 'mysql')
    {
        if ($env->dbDriver() == 'mysqli') {
            require_once(MTTINC. 'class.db.mysqli.php');
            $db = new MysqliDatabase();
        }
        else {
            require_once(MTTINC. 'class.db.mysql.php');
            $db = new MysqlDatabase();
        }
        DBConnection::init($db);
        try {
            $db->connect([
                'host' => $env->dbHost(),
                'user' => $env->dbUser(),
                'password' => $env->dbPassword(),
                'db' => $env->dbName(),
            ]);
        }
        catch(Exception $e) {
            logAndDie("Failed to connect to mysql database: ". $e->getMessage());
        }
        $db->dq("SET NAMES utf8mb4");
    }

    # PostgreSQL Database
    else if ($env->dbType() == 'postgres')
    {
        require_once(MTTINC. 'class.db.postgres.php');
        $db = DBConnection::init(new PostgresDatabase());
        try {
            $db->connect([
                'host' => $env->dbHost(),
                'user' => $env->dbUser(),
                'password' => $env->dbPassword(),
                'db' => $env->dbName(),
            ]);
        }
        catch(Exception $e) {
            $errlog = "Failed to connect to PostgreSQL database: ". $e->getMessage();
            if ($env->isDebug()) {
                logAndDie($errlog);
            }
            else {
                logAndDie("Failed to connect to database", $errlog);
            }
        }
        $db->dq("SET NAMES 'utf8'");
    }

    # SQLite3 Database
    elseif ($env->dbType() == 'sqlite')
    {
        require_once(MTTINC. 'vendor/autoload.php');
        require_once(MTTINC. 'class.db.sqlite.php');
        $params = [ 'useNormalizedSearch' => $env->sqliteNormalizeSearch() ];
        $db = DBConnection::init(new SqliteDatabase($params));
        $db->connect([
            'filename' => MTTPATH. 'db/todolist.db'
        ]);
    }
    else {
        die("Incorrect database connection config");
    }

    DBConnection::setTablePrefix($env->dbPrefix());

    if ($env->isDebug() && $env->debugQueryFile() !== null) {
        if (!$db->setLogQueryToFile($env->debugQueryFile())) {
            error_log("MTT_DEBUG_QUERY_FILE is not writable - ". $env->debugQueryFile());
        }
    }

    if (!Config::$noDatabase) {
        verifyInstallation();
    }
}


function set_nocache_headers()
{
    // little more info at https://www.php.net/manual/en/function.session-cache-limiter.php
    header('Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0');
    header('Expires: Wed, 29 Apr 2009 10:00:00 GMT');
    header('Pragma: no-cache'); // for old HTTP/1.0 intermediate caches
}


function logAndDie(string $userText, ?string $errText = null): never
{
    $errText === null ? error_log($userText) : error_log($errText);
    if (ini_get('display_errors')) {
        echo htmlspecialchars($userText);
    }
    else {
        echo "Error! See details in error log.";
    }
    exit(1);
}


function requireConfig()
{
    $exists = file_exists(MTTPATH. 'config.php');
    $defined = false;
    if ($exists) {
        require_once(MTTPATH. 'config.php');
        $defined = defined('MTT_DB_TYPE');
    }
    # It seems not installed
    if (!$defined) {
        die("Not installed. Run <a href=setup.php>setup.php</a> first.");
    }
}
