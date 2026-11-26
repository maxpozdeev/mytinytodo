<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Immutable application environment settings.
 *
 * The only source of these values is config.php. This class centralizes
 * reading MTT_* constants and provides defaults for optional settings so
 * the rest of the application does not need to use defined() directly.
 */
final class Env
{
    private static ?Env $instance = null;

    private function __construct(
        private readonly string $dbType,
        private readonly string $dbHost,
        private readonly string $dbName,
        private readonly string $dbUser,
        private readonly string $dbPassword,
        private readonly string $dbPrefix,
        private readonly string $dbDriver,
        private readonly string $salt,
        private readonly bool $multiuser,
        private readonly bool $useRewrite,
        private readonly ?bool $useHttps,
        private readonly bool $debug,
        private readonly ?string $debugQueryFile,
        private readonly bool $demo,
        private readonly bool $extensionsEnabled,
        private readonly bool $sqliteNormalizeSearch,
        private readonly ?string $mailerDsn,
        private readonly bool $mailerWeakSsl,
        private readonly string $theme,
    ) {
    }

    public static function init(): void
    {
        self::$instance = self::fromConstants();
    }

    public static function instance(): self
    {
        return self::$instance ?? throw new RuntimeException('Env is not initialized');
    }

    /**
     * Reset the singleton. Intended for tests only.
     */
    public static function reset(): void
    {
        self::$instance = null;
    }

    public function dbType(): string
    {
        return $this->dbType;
    }

    public function dbHost(): string
    {
        return $this->dbHost;
    }

    public function dbName(): string
    {
        return $this->dbName;
    }

    public function dbUser(): string
    {
        return $this->dbUser;
    }

    public function dbPassword(): string
    {
        return $this->dbPassword;
    }

    public function dbPrefix(): string
    {
        return $this->dbPrefix;
    }

    public function dbDriver(): string
    {
        return $this->dbDriver;
    }

    public function salt(): string
    {
        return $this->salt;
    }

    public function isMultiuser(): bool
    {
        return $this->multiuser;
    }

    public function useRewrite(): bool
    {
        return $this->useRewrite;
    }

    /**
     * null means auto-detection.
     */
    public function useHttps(): ?bool
    {
        return $this->useHttps;
    }

    public function isDebug(): bool
    {
        return $this->debug;
    }

    public function debugQueryFile(): ?string
    {
        return $this->debugQueryFile;
    }

    public function isDemo(): bool
    {
        return $this->demo;
    }

    public function extensionsEnabled(): bool
    {
        return $this->extensionsEnabled;
    }

    public function sqliteNormalizeSearch(): bool
    {
        return $this->sqliteNormalizeSearch;
    }

    public function mailerDsn(): ?string
    {
        return $this->mailerDsn;
    }

    public function mailerWeakSsl(): bool
    {
        return $this->mailerWeakSsl;
    }

    public function theme(): string
    {
        return $this->theme;
    }

    private static function fromConstants(): self
    {
        if (!defined('MTT_DB_TYPE') || (string) MTT_DB_TYPE === '') {
            throw new RuntimeException('MTT_DB_TYPE is not configured');
        }
        if (!defined('MTT_SALT') || (string) MTT_SALT === '') {
            throw new RuntimeException('MTT_SALT is not configured');
        }

        $debug = getenv('MTT_ENABLE_DEBUG') === 'YES' || (defined('MTT_DEBUG') && (bool) MTT_DEBUG);

        return new self(
            dbType: (string) MTT_DB_TYPE,
            dbHost: defined('MTT_DB_HOST') ? (string) MTT_DB_HOST : '',
            dbName: defined('MTT_DB_NAME') ? (string) MTT_DB_NAME : '',
            dbUser: defined('MTT_DB_USER') ? (string) MTT_DB_USER : '',
            dbPassword: defined('MTT_DB_PASSWORD') ? (string) MTT_DB_PASSWORD : '',
            dbPrefix: defined('MTT_DB_PREFIX') ? (string) MTT_DB_PREFIX : '',
            dbDriver: defined('MTT_DB_DRIVER') ? (string) MTT_DB_DRIVER : '',
            salt: (string) MTT_SALT,
            multiuser: !defined('MTT_MULTIUSER') || (bool) MTT_MULTIUSER,
            useRewrite: defined('MTT_USE_REWRITE') && (bool) MTT_USE_REWRITE,
            useHttps: defined('MTT_USE_HTTPS') ? (bool) MTT_USE_HTTPS : null,
            debug: $debug,
            debugQueryFile: defined('MTT_DEBUG_QUERY_FILE') ? (string) MTT_DEBUG_QUERY_FILE : null,
            demo: defined('MTT_DEMO'),
            extensionsEnabled: !defined('MTT_DISABLE_EXT'),
            sqliteNormalizeSearch: !defined('MTT_SQLITE_NORMALIZE_SEARCH') || (bool) MTT_SQLITE_NORMALIZE_SEARCH,
            mailerDsn: defined('MTT_MAILER_DSN') ? (string) MTT_MAILER_DSN : null,
            mailerWeakSsl: defined('MTT_MAILER_WEAK_SSL') && (bool) MTT_MAILER_WEAK_SSL,
            theme: defined('MTT_THEME') ? (string) MTT_THEME : 'theme',
        );
    }
}
