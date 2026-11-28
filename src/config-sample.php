<?php

/*
  This file defines the application environment.
  All MTT_* environment constants must be defined here.
  Specify MTT_DB_TYPE to select the database: sqlite or mysql or postgres.
  Leave it commented (with # at start) if you want to select database type while setup.
*/

#define("MTT_DB_TYPE", "sqlite");
define("MTT_DB_HOST", "localhost");
define("MTT_DB_NAME", "mytinytodo");
define("MTT_DB_USER", "mtt");
define("MTT_DB_PASSWORD", "mtt");
define("MTT_DB_PREFIX", "");
// set mysqli if needed
#define("MTT_DB_DRIVER", "mysqli");

define("MTT_SALT", "Put random text here");

// Define this constant for single user setup like in v1.x without password protection
#define("MTT_MULTIUSER", 0);

// Enable pretty URLs. The web server must pass unknown paths to index.php.
define("MTT_USE_REWRITE", false);

// Force HTTPS detection. Leave undefined to detect automatically.
#define("MTT_USE_HTTPS", true);

// Debug mode
#define("MTT_DEBUG", false);
// Log SQL queries to a file (requires debug mode)
#define("MTT_DEBUG_QUERY_FILE", __DIR__. '/db/debug.sql');

// Demo mode: settings are not saved
#define("MTT_DEMO", 1);

// Custom theme directory in content/
#define("MTT_THEME", "theme");

// normalization (ignore diacritics and some ligatures) is enabled by default while search in sqlite
// disable to speed up upto 3 times
#define('MTT_SQLITE_NORMALIZE_SEARCH', false);

// Disable all extensions
#define("MTT_DISABLE_EXT", 1);

// Mailer DSN, see PHPMailer documentation
#define("MTT_MAILER_DSN", 'smtps://user:password@server:port');
#define("MTT_MAILER_WEAK_SSL", true);
