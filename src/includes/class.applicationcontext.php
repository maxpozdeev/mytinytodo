<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Long-lived application services shared by request-scoped objects.
 *
 * Built once per process (or once per request under FPM) after initEnvironment().
 */
final class ApplicationContext
{
    public function __construct(
        private readonly Env $env,
        private readonly AbstractDatabase $db
    ) {
    }

    public static function fromGlobals(): self
    {
        return new self(Env::instance(), DBConnection::instance());
    }

    public function env(): Env
    {
        return $this->env;
    }

    public function db(): AbstractDatabase
    {
        return $this->db;
    }
}
