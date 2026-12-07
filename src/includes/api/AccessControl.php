<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2022-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/


/**
 * Access checks for the API request.
 */
final class AccessControl
{
    private RequestContext $context;

    public function __construct(RequestContext $context)
    {
        $this->context = $context;
    }

    /**
     * Ensure that the current user is the administrator.
     */
    public function checkAdminAccess(): void
    {
        if (!$this->context->isAdmin())
            throw new AccessDeniedException();
    }

    /**
     * Ensure that the current user is logged in.
     */
    public function checkLoggedIn(): void
    {
        if (!$this->context->isLogged())
            throw new AccessDeniedException();
    }

    /**
     * Check read access to a real list or to the virtual all tasks list (-1).
     */
    public function checkReadAccess(int $listId): void
    {
        if ($listId === -1) {
            $ownerId = $this->context->ownerUserId();
            $viewerId = $this->context->viewerUserId() ?? 0;
            if ($ownerId === 0 || ($ownerId === $viewerId && !$this->context->isLogged()))
                throw new AccessDeniedException();
        }
        else {
            $this->checkAndGetListForRead($listId);
        }
    }

    /**
     * Ensure that requested list is readable by the current user.
     * Returns the list instance.
     * @throws Exception
     */
    public function checkAndGetListForRead(int $listId): TaskList
    {
        $repo = new ListRepo($this->context->db());
        $ownerId = $this->context->isTargetExplicit() ? $this->context->targetUserId() : null;
        $list = $repo->findRealListById($listId, $ownerId);
        if (!$list) {
            if ($this->context->isLogged())
                throw new NotFoundException(__("listNotFound"));
            throw new AccessDeniedException();
        }
        if (!$this->canReadList($list))
            throw new AccessDeniedException();
        return $list;
    }


    public function checkWriteAccess(?int $listId = null): void
    {
        if ($this->haveWriteAccess($listId))
            return;
        throw new AccessDeniedException();
    }

    public function checkWriteAccessToList(AbstractTaskList $list): void
    {
        if ($this->canWriteToList($list) && $this->context->isOwnerOfTarget())
            return;
        throw new AccessDeniedException();
    }


    /**
     * Ensure that the current user can create tasks in the requested list.
     * Returns the list instance.
     * @throws Exception
     */
    public function checkAndGetListForCreate(int $listId): TaskList
    {
        if (!$this->context->isLogged())
            throw new AccessDeniedException();

        $repo = new ListRepo($this->context->db());
        $ownerId = $this->context->isTargetExplicit() ? $this->context->targetUserId() : null;
        $list = $repo->findRealListById($listId, $ownerId);
        if (!$list) {
            if ($this->context->isLogged())
                throw new NotFoundException(__("listNotFound"));
            throw new AccessDeniedException();
        }
        if (!$this->canReadList($list) || !$this->canCreateInList($list))
            throw new AccessDeniedException();
        return $list;
    }


    /**
     * Ensure that the current user can edit or delete the task.
     * @throws Exception
     */
    public function checkTaskForEdit(Task $task, TaskList $list): void
    {
        if ($this->canEditTask($task, $list))
            return;
        throw new AccessDeniedException();
    }

    /**
     * @throws Exception
     */
    public function checkAndGetListForWrite(int $listId, bool $onlyReal = false): AbstractTaskList
    {
        $viewerId = $this->context->viewerUserId();
        if (!$this->context->isLogged() || !$viewerId || !$this->context->isOwnerOfTarget())
            throw new AccessDeniedException();

        if ($onlyReal && $listId === -1)
            throw new NotFoundException(__("listNotFound"));

        $repo = new ListRepo($this->context->db());
        $list = ($listId === -1) ? $repo->alltasksListByUserId($viewerId) : $repo->findRealListById($listId);
        if (!$list)
            throw new NotFoundException(__("listNotFound"));
        if (!$this->canWriteToList($list))
            throw new AccessDeniedException();

        return $list;
    }

    public function haveWriteAccess(?int $listId = null): bool
    {
        if (!$this->context->isLogged())
            return false;

        # currently a logged user have write access to own lists only
        if (!$this->context->isOwnerOfTarget())
            return false;
        $userId = $this->context->ownerUserId();

        // check list exist
        if ($listId !== null && $listId != -1)
        {
            $db = $this->context->db();
            $count = $db->sq("SELECT COUNT(*) FROM {$db->prefix}lists WHERE id=? AND user_id=?",
                array($listId, $userId));
            if (!$count)
                return false;
        }
        return true;
    }

    // canReadList is a copy of canReadList from functions.php

    private function canReadList(TaskList $list, string $feedKey = ''): bool
    {
        $viewerId = $this->context->viewerUserId();

        if (!$this->context->needAuth() && $viewerId !== $list->userId)
            return false;

        if ($list->published === TaskListAccess::ReadOnly || $list->published === TaskListAccess::ReadAndCreate)
            return true;

        if ($this->context->isLogged() && $viewerId === $list->userId)
            return true;

        $key = (string)($list->extra['feedKey'] ?? '');
        if ($key !== '' && $key === $feedKey)
            return true;

        return false;
    }

    public function canWriteToList(AbstractTaskList $list): bool
    {
        if ($list->id === null || $list->userId === null)
            return false;
        return $this->context->isLogged()
            && $this->context->viewerUserId() === $list->userId;
    }

    public function canCreateInList(TaskList $list): bool
    {
        if (!$this->context->isLogged())
            return false;
        return $this->context->viewerUserId() === $list->userId
            || $list->published === TaskListAccess::ReadAndCreate;
    }

    private function canEditTask(Task $task, TaskList $list): bool
    {
        if (!$this->context->isLogged())
            return false;
        $viewerId = $this->context->viewerUserId();
        if ($viewerId === $list->userId)
            return true;
        return $list->published === TaskListAccess::ReadAndCreate
            && $task->authorId > 0
            && $task->authorId === $viewerId;
    }
}
