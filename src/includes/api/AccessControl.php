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
    private ApiRequest $req;

    public function __construct(ApiRequest $req)
    {
        $this->req = $req;
    }

    /**
     * Check read access to a real list or to the virtual all tasks list (-1).
     */
    public function checkReadAccess(int $listId): void
    {
        if ($listId === -1) {
            $ownerId = $this->req->ownerUserId();
            $viewerId = userId() ?? 0;
            if ($ownerId === 0 || ($ownerId === $viewerId && !is_logged()))
                AccessDeniedApiResponse::exitWithMessage();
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
        $repo = new ListRepo(DBConnection::instance());
        $ownerId = $this->req->isTargetExplicit() ? $this->req->targetUserId() : null;
        $list = $repo->findRealListById($listId, $ownerId);
        if (!$list) {
            if (is_logged())
                ErrorApiResponse::exitWithMessage(__("listNotFound"), 404);
            AccessDeniedApiResponse::exitWithMessage();
        }
        if (!canReadList($list))
            AccessDeniedApiResponse::exitWithMessage();
        return $list;
    }


    public function checkWriteAccess(?int $listId = null): void
    {
        if ($this->haveWriteAccess($listId))
            return;
        AccessDeniedApiResponse::exitWithMessage();
    }

    public function checkWriteAccessToList(AbstractTaskList $list): void
    {
        if (canWriteToList($list) && $this->req->isOwnerOfTarget())
            return;
        AccessDeniedApiResponse::exitWithMessage();
    }


    /**
     * Ensure that the current user can create tasks in the requested list.
     * Returns the list instance.
     * @throws Exception
     */
    public function checkAndGetListForCreate(int $listId): TaskList
    {
        if (!is_logged())
            AccessDeniedApiResponse::exitWithMessage();

        $repo = new ListRepo(DBConnection::instance());
        $ownerId = $this->req->isTargetExplicit() ? $this->req->targetUserId() : null;
        $list = $repo->findRealListById($listId, $ownerId);
        if (!$list) {
            if (is_logged())
                ErrorApiResponse::exitWithMessage(__("listNotFound"), 404);
            AccessDeniedApiResponse::exitWithMessage();
        }
        if (!canReadList($list) || !canCreateInList($list))
            AccessDeniedApiResponse::exitWithMessage();
        return $list;
    }


    /**
     * Ensure that the current user can edit or delete the task.
     * @throws Exception
     */
    public function checkTaskForEdit(Task $task, TaskList $list): void
    {
        if (canEditTask($task, $list))
            return;
        AccessDeniedApiResponse::exitWithMessage();
    }

    /**
     * @throws Exception
     */
    public function checkAndGetListForWrite(int $listId, bool $onlyReal = false): AbstractTaskList
    {
        $viewerId = userId();
        if (!is_logged() || !$viewerId || !$this->req->isOwnerOfTarget())
            AccessDeniedApiResponse::exitWithMessage();

        if ($onlyReal && $listId === -1)
            ErrorApiResponse::exitWithMessage(__("listNotFound"), 404);

        $repo = new ListRepo(DBConnection::instance());
        $list = ($listId === -1) ? $repo->alltasksListByUserId($viewerId) : $repo->findRealListById($listId);
        if (!$list)
            ErrorApiResponse::exitWithMessage(__("listNotFound"), 404);
        if (!canWriteToList($list))
            AccessDeniedApiResponse::exitWithMessage();

        return $list;
    }

    public function haveWriteAccess(?int $listId = null): bool
    {
        if (!is_logged())
            return false;

        # currently a logged user have write access to own lists only
        if (!$this->req->isOwnerOfTarget())
            return false;
        $reqUserId = $this->req->ownerUserId();

        // check list exist
        if ($listId !== null && $listId != -1)
        {
            $db = DBConnection::instance();
            $count = $db->sq("SELECT COUNT(*) FROM {$db->prefix}lists WHERE id=? AND user_id=?",
                array($listId, $reqUserId));
            if (!$count)
                return false;
        }
        return true;
    }
}
