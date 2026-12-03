<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Request-scoped context: HTTP request, database, viewer and access helpers.
 *
 * Target user still lives in ApiRequest for now; this context only makes the
 * request/viewer dependencies explicit for AccessControl.
 */
final class RequestContext
{
    public function __construct(
        private readonly ApiRequest $request,
        private readonly ?AbstractDatabase $db,
        private readonly ?int $viewerUserId,
        private readonly ?string $viewerUsername,
        private readonly bool $isLogged,
        private readonly bool $isMultiuser
    ) {
    }

    private ?int $targetUserId = null;
    private string $targetUsername = '';
    private bool $targetExplicit = false;

    /**
     * Build a context from the current globals after session/language init.
     */
    public static function fromGlobals(ApiRequest $request, ?AbstractDatabase $db = null): self
    {
        return new self(
            $request,
            $db,
            userId(false),
            username(),
            is_logged(),
            need_auth()
        );
    }

    public function http(): ApiRequest
    {
        return $this->request;
    }

    public function db(): AbstractDatabase
    {
        if ($this->db === null) {
            throw new LogicException('Database is not available in RequestContext');
        }
        return $this->db;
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

    public function isMultiuser(): bool
    {
        return $this->isMultiuser;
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
