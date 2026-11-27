<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

if (!defined('MTTPATH')) {
    define('MTTPATH', dirname(__DIR__). '/');
}

require_once(MTTPATH. 'load.php');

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

