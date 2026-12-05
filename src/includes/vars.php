<?php declare(strict_types=1);

class MTTVars {
    static array $info = [];
    static string $requestedUsername = '';  # the user who owns the requested lists (own lists or public lists of another user)
    static int $requestedUserId = 0;        # id of $requestedUsername
    static ?bool $isSessionInvalid = null;  # readonly
    static ?bool $isStateless = null;       # readonly
    static ?string $userPwToken = null; //TODO: check if not used
    static ?string $username = null;        # logged-in username
    static ?string $user = null;            # human title of logged-in user
    static int $userId = 0;                 # id of logged-in user
    static string $settingsPage = '';
    static ?string $settingsPageFile = null;
    static string $settingsPageArgument = '';
    static string $pageTitle = '';          # page-specific title for the html <title> tag
    static bool $isRtl = false;
    static ?string $forcedLang = null;
    static string $mailerLastError = '';

    /**
     * Reset request-scoped values.
     */
    static function resetState(): void
    {
        self::$info = [];
        self::$requestedUsername = '';
        self::$requestedUserId = 0;
        self::$isSessionInvalid = null;
        self::$isStateless = null;
        self::$userPwToken = null;
        self::$username = null;
        self::$user = null;
        self::$userId = 0;
        self::$settingsPage = '';
        self::$settingsPageFile = null;
        self::$settingsPageArgument = '';
        self::$pageTitle = '';
        self::$isRtl = false;
        self::$forcedLang = null;
        self::$mailerLastError = '';
    }
}


class MTTVersion
{
    const VERSION = '2.0-dev';
    const DB_VERSION = '2.0';
}
