<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Request-scoped context: HTTP request, application services, viewer and access helpers.
 *
 * Target user still lives in ApiRequest for now; this context only makes the
 * request/viewer dependencies explicit for AccessControl.
 */
final class RequestContext
{
    public function __construct(
        private readonly ApiRequest $request,
        private readonly ?ApplicationContext $app, # TODO: Optional yet, for tests.
        private readonly ?int $viewerUserId,
        private readonly ?string $viewerUsername,
        private readonly bool $isLogged,
        private readonly bool $needAuth,
        private readonly ?ConfigDictionary $appConfig = null,
        private readonly ?ConfigDictionary $userConfig = null,
        private readonly ?Lang $lang = null
    ) {
    }

    private ?int $targetUserId = null;
    private string $targetUsername = '';
    private bool $targetExplicit = false;

    /**
     * Build a context from the current globals after session/language init.
     */
    public static function fromGlobals(ApiRequest $request, ?ApplicationContext $app = null): self
    {
        return new self(
            $request,
            $app,
            userId(false),
            username(),
            is_logged(),
            need_auth(),
            Config::getConfig(),
            Config::getUserConfig(),
            Lang::instance()
        );
    }

    public function http(): ApiRequest
    {
        return $this->request;
    }

    public function db(): AbstractDatabase
    {
        if ($this->app === null) {
            throw new LogicException('Database is not available in RequestContext');
        }
        return $this->app->db();
    }

    public function env(): Env
    {
        if ($this->app === null) {
            throw new LogicException('Environment is not available in RequestContext');
        }
        return $this->app->env();
    }

    public function viewerUserId(): ?int
    {
        return $this->viewerUserId;
    }

    public function viewerUsername(): ?string
    {
        return $this->viewerUsername;
    }

    public function isLogged(): bool
    {
        return $this->isLogged;
    }

    public function needAuth(): bool
    {
        return $this->needAuth;
    }


    /**
     * Effective config value: explicit user config overrides app config;
     * user-only schema defaults fill keys missing from app config.
     */
    public function config(string $key)
    {
        if ($this->userConfig?->isKeyExplicit($key)) {
            return $this->userConfig->get($key);
        }

        if ($this->appConfig?->isKeyExists($key)) {
            return $this->appConfig->get($key);
        }

        if ($this->userConfig?->isKeyExists($key)) {
            return $this->userConfig->get($key);
        }

        return null;
    }

    public function configList(string $key): ?array
    {
        $value = $this->config($key);
        if ($value === null) {
            return null;
        }
        if (!is_array($value)) {
            error_log("Unexpected type in RequestContext config for key '$key' (array expected)");
            return null;
        }
        return array_is_list($value) ? $value : array_values($value);
    }


    /**
     * Effective config snapshot: explicit user config overrides app config,
     * and user-only defaults fill keys missing from app config.
     */
    public function configSnapshot(): ConfigDictionary
    {
        $values = $this->appConfig?->asArray() ?? [];
        if ($this->userConfig !== null) {
            $values = array_replace($values, $this->userConfig->asArray(false));
            // Add user-only defaults without overriding app config values.
            $values += $this->userConfig->asArray();
        }
        return ConfigDictionary::dictionary($values);
    }

    public function lang(): Lang
    {
        return $this->lang ?? Lang::instance();
    }

    public function mailerLastError(): string
    {
        return MTTVars::$mailerLastError;
    }

    public function isTargetExplicit(): bool
    {
        return $this->targetExplicit;
    }

    public function targetUserId(): ?int
    {
        return $this->targetUserId;
    }

    public function targetUsername(): string
    {
        return $this->targetUsername;
    }

    public function setTargetUser(?int $id, string $username = ''): void
    {
        $this->targetUserId = $id;
        $this->targetExplicit = ($id !== null);
        $this->targetUsername = $username;

        // Keep legacy template/URL helpers in sync.
        MTTVars::$requestedUserId = $id;
        MTTVars::$requestedUsername = $username;
    }

    public function resetTargetUser(): void
    {
        $this->targetUserId = null;
        $this->targetExplicit = false;
        $this->targetUsername = '';

        MTTVars::$requestedUserId = 0;
        MTTVars::$requestedUsername = '';
    }

    /**
     * Id of the owner of the requested data: target user when specified,
     * otherwise the current viewer.
     */
    public function ownerUserId(): int
    {
        return $this->isTargetExplicit() ? (int)$this->targetUserId() : (int)($this->viewerUserId ?? 0);
    }

    public function isOwnerOfTarget(): bool
    {
        return $this->isLogged && $this->viewerUserId !== null && $this->viewerUserId === $this->ownerUserId();
    }
}
