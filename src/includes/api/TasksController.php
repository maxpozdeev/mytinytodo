<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2022-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

require_once(MTTINC. 'smartsyntax.php');

class TasksController extends ApiController {

    private ?TaskPresenter $taskPresenter = null;

    private function taskPresenter(): TaskPresenter
    {
        return $this->taskPresenter ??= new TaskPresenter(
            $this->context->configSnapshot(),
            $this->context->lang()
        );
    }

    /**
     * Get tasks.
     * Filters are set with query parameters.
     * @return void
     * @throws Exception
     */
    function get($username = null)
    {
        if (!$this->resolveTargetUser($username)) {
            return;
        }

        $listId = (int)_get('list');
        $this->access->checkReadAccess($listId);
        $db = DBConnection::instance();

        if ($listId === -1) {
            $listRepo = new ListRepo($db);
            $publicOnly = !$this->context->isOwnerOfTarget();
            $lists = array_keys($listRepo->findListNamesByUserId($this->context->ownerUserId(), $publicOnly));
        }
        else {
            $lists = [ $listId ];
        }

        # dont show completed tasks by default
        $showCompleted = false;
        if (_get('compl') == 1) {
            # show both
            $showCompleted = null;
        }

        $tags = [
            'excludeAll' => false,
            'includeAny' => false,
            'include' => [],
            'exclude' => [],
            'search' => [],  # plain array of tag ids
        ];
        $t = trim(_get('t'));
        if ($t != '') {
            $at = explode(',', $t);
            $tagNames = [];
            $exTagNames = [];
            foreach ($at as $atv) {
                $atv = trim($atv);
                if ($atv == '')
                    continue;
                // tasks without tags (ignore other tags included or excluded)
                if ($atv == '^') {
                    $tags = [ 'excludeAll' => true ];
                    $tagNames = $exTagNames = [];
                    break;
                }
                // tasks with any tag
                else if ($atv == '^^') {
                    $tags['includeAny'] = true;
                }
                else if (substr($atv,0,1) == '^') {
                    $exTagNames[] = substr($atv,1);
                } else {
                    $tagNames[] = $atv;
                }
            }
            $tagRepo = new TagRepo($db);
            # TODO: maybe use tag ids?
            if (count($tagNames) > 0) {
                # 2-dimensional array
                foreach ($tagNames as $tagName) {
                    $tags['include'][] = $tagRepo->getTagIdsByName($tagName);
                }

            }
            if (count($exTagNames) > 0) {
                # 1-dimensional array
                foreach ($exTagNames as $tagName) {
                    array_push($tags['exclude'], ...$tagRepo->getTagIdsByName($tagName));
                }
            }
        }

        $due = trim(_get('due'));
        # dont show completed tasks if duedate filter is active
        if ($due === 'past' || $due === 'today' || $due === 'soon') $showCompleted = false;

        $search = trim(_get('s'));
        $sort = (int)_get('sort');
        $searchOptions = (int)_get('so');
        $searchTags = (($searchOptions & TaskRepo::SEARCH_TAGS) === TaskRepo::SEARCH_TAGS);
        if ($searchTags) {
            $tags['search'] = (new TagRepo($db))->getTagIdsBySearchName($search);
        }

        $page = (int)_get('page');
        $limit = (int)_get('limit');
        $paginator = null;
        if ($limit > 0 && $page > 0) {
            $paginator = TaskPaginator::paginatorWithPageAndLimit($page, $limit);
        }

        $t = array();
        $t['total'] = 0;
        $t['time'] = time();
        $t['list'] = [];

        $taskRepo = new TaskRepo($db);
        $tasks = $taskRepo->findTasks($lists, $showCompleted, $tags, $search, $sort, $due, $searchOptions, 0, 0, $paginator);
        foreach ($tasks as $task) {
            $t['list'][] = $this->taskPresenter()->toJsonApiArray($task);
        }
        $t['total'] = count($t['list']);
        if ($paginator) {
            $t['pagination_total'] = $paginator->total;
            $t['pagination_page'] = $paginator->page;
            $t['pagination_limit'] = $paginator->limit;
        }
        else if ($limit == -1) {
            $t['pagination_total'] = $t['total'];
            $t['pagination_page'] = 1;
            $t['pagination_limit'] = -1;
        }

        if ( (_get('saveCompl') || _get('saveSort'))  && $this->access->haveWriteAccess($listId))
        {
            if (!isset($listRepo))
                $listRepo = new ListRepo($db);

            $list = $listRepo->getListById($listId, userId());

            if (_get('saveCompl'))
                $list->setIsShowCompleted( $showCompleted === null );
            if (_get('saveSort'))
                $list->setSort($sort);

            if ($list instanceof AlltasksList)
                $listRepo->updateAlltasksList($list);
            else
                $listRepo->updateListProperties($list);
        }

        $this->response->data = $t;
    }

    /**
     * Create new task
     * action: newSimple or newFull
     * @return void
     * @throws Exception
     */
    function post()
    {
        $action = $this->req->jsonBody['action'] ?? '';
        $listId = (int)($this->req->jsonBody['list'] ?? 0);
        if ($listId <= 0) {
            $this->response->errorJsonContent(__("listNotFound"), 404);
            return;
        }
        $list = $this->access->checkAndGetListForCreate($listId);
        $isOwner = $this->access->canWriteToList($list);
        $authorId = $isOwner ? (int)$list->userId : (int)userId();
        $authorUsername = (string)(username() ?? '');
        if ($action == 'newFull') {
            $result = $this->fullNewTaskInList($list, $authorId, $authorUsername, $isOwner);
        }
        else {
            $result = $this->newTaskInList($list, $authorId, $authorUsername, $isOwner);
        }
        if ($result !== null) {
            $this->response->data = $result;
        }
    }


    /**
     * Delete multiple tasks
     * @return void
     */
    function delete(): void
    {
        $this->access->checkWriteAccess();
        $tasks = $this->getRequestedTasks();
        if ($tasks === null) {
            return;
        }

        # delete one by one to send notification for each task
        $deleted = [];
        foreach ($tasks as $task) {
            if ($this->deleteTask($task)['total']) {
                $deleted[] = [ 'id' => $task->id ];
            }
        }
        $this->response->data = [
            'ok' => true,
            'total' => count($deleted),
            'list' => $deleted,
        ];
    }


    /**
     * Actions with multiple tasks
     * @return void
     */
    function patch(): void
    {
        $this->access->checkWriteAccess();
        $tasks = $this->getRequestedTasks();
        if ($tasks === null) {
            return;
        }
        $body = $this->req->jsonBody;

        # We determine which action to take based on the property specified in the request.
        if (isset($body['compl'])) {
            $this->response->data = $this->completeTasks($tasks);
        }
        else if (isset($body['listId'])) {
            $list = $this->access->checkAndGetListForWrite((int)$body['listId'], true);
            $this->response->data = $this->moveTasks($tasks, $list);
        }
        else if (isset($body['copyToListId'])) {
            $list = $this->access->checkAndGetListForWrite((int)$body['copyToListId'], true);
            $this->response->data = $this->copyTasks($tasks, $list);
        }
        else if (isset($body['tagsAdd']) || isset($body['tagsRemove'])) {
            $result = $this->updateTasksTags($tasks, $body);
            if ($result !== null) {
                # if null the response is already set in updateTasksTags
                $this->response->data = $result;
            }
        }
        else {
            $this->response->errorJsonContent("Unexpected action", 400);
            return;
        }
    }


    /**
     * Normalizes an array of tag ids.
     * Returns null when the value is not a list of positive integers.
     * @param mixed $value
     * @return int[]|null
     */
    private function parseArrayOfTagIds($value): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }
        $ids = [];
        foreach ($value as $id) {
            if (!is_int($id) && !(is_string($id) && preg_match('/^\d+$/', $id))) {
                return null;
            }
            $id = (int)$id;
            if ($id <= 0) {
                return null;
            }
            $ids[$id] = $id;
        }
        return array_values($ids);
    }


    /**
     * Add or remove tags for multiple tasks.
     * @param Task[] $tasks
     * @param array $body
     * @return array|null
     * @throws Exception
     */
    private function updateTasksTags(array $tasks, array $body): ?array
    {
        $addIds = $this->parseArrayOfTagIds($body['tagsAdd'] ?? []);
        $removeIds = $this->parseArrayOfTagIds($body['tagsRemove'] ?? []);
        if ($addIds === null || $removeIds === null) {
            $this->response->errorJsonContent("Malformed field: `tagsAdd` or `tagsRemove`", 400);
            return null;
        }
        if (!$addIds && !$removeIds) {
            $this->response->errorJsonContent("No tags specified", 400);
            return null;
        }
        if (array_intersect($addIds, $removeIds)) {
            $this->response->errorJsonContent("Tag ids in `tagsAdd` and `tagsRemove` must not overlap", 400);
            return null;
        }

        $allIds = array_values(array_unique(array_merge($addIds, $removeIds)));
        $tagRepo = new TagRepo(DBConnection::instance());
        $tags = $tagRepo->getTagsByIds($allIds, $this->context->ownerUserId());
        if (count($tags) !== count($allIds)) {
            $this->response->errorJsonContent("Tag not found", 404);
            return null;
        }

        $repo = new TaskRepo(DBConnection::instance());
        $changedIds = $repo->updateTasksTags($tasks, $addIds, $removeIds);

        $a = [];
        foreach ($changedIds as $id) {
            $task = $repo->findTaskById($id);
            if (!$task) {
                continue;
            }
            MTTNotificationCenter::postNotification(MTTNotification::didEditTask, [
                'property' => 'tags',
                'task' => $task
            ]);
            $a[] = $this->taskPresenter()->toJsonApiArray($task);
        }

        return [
            'ok' => true,
            'total' => count($a),
            'list' => $a,
        ];
    }


    private function completeTasks(array $tasks): ?array
    {
        $ids = [];
        foreach ($tasks as $task) {
            if ($this->completeTask($task)['total']) {
                $ids[] = [ 'id' => $task->id ];
            }
        }
        return [
            'ok' => true,
            'total' => count($ids),
            'list' => $ids,
        ];
    }


    /**
     *
     * @param Task[] $tasks
     * @param TaskList $list
     * @return null|array
     */
    private function moveTasks(array $tasks, TaskList $list): ?array
    {
        $ids = [];
        $repo = new TaskRepo(DBConnection::instance());
        foreach ($tasks as $task) {
            if ($task->listId === $list->id) continue;
            if ($task->setList($list)) {
                $repo->updateTaskProperties($task);
                $ids[] = [ 'id' => $task->id ];
                MTTNotificationCenter::postNotification(MTTNotification::didEditTask, [
                    'property' => 'listId',
                    'task' => $task
                ]);
            }
        }
        if (count($ids) === 0)  {
            return  [
                'ok' => false,
                'total' => 0,
                'error' => "Failed to move tasks",
            ];
        }
        return [
            'ok' => true,
            'total' =>count($ids),
            'list' => $ids,
        ];
    }


    /**
     * Copy tasks to a list (the target list may be the same as the source list).
     * The `keepDates` flag preserves creation, edit and completion dates of the source tasks.
     * @param Task[] $tasks
     * @param TaskList $list
     * @return null|array
     */
    private function copyTasks(array $tasks, TaskList $list): ?array
    {
        $keepDates = boolval($this->req->jsonBody['keepDates'] ?? false);
        # The author of a copy is the user who copies the tasks, not the owner of the target list
        $authorId = (int)userId();
        $authorUsername = (string)(username() ?? '');
        $repo = new TaskRepo(DBConnection::instance());
        $ids = [];
        foreach ($tasks as $task) {
            $copy = Task::create($task->title, $list->id, $authorId);
            $copy->authorUsername = $authorUsername;
            $copy->setNote($task->note ?? '');
            $copy->setPriority($task->priority);
            $copy->setDuedate($task->duedate !== '' ? $task->duedate : null);
            if ($task->isCompleted) {
                $copy->setIsCompleted(true);
            }
            if ($keepDates) {
                $copy->d_created = $task->d_created;
                $copy->d_edited = $task->d_edited;
                if ($task->isCompleted) {
                    $copy->d_completed = $task->d_completed;
                }
            }
            $copy->tagNames = $task->tagNames ?? [];
            $repo->saveTask($copy, $list);
            $ids[] = [ 'id' => $copy->id ];
            MTTNotificationCenter::postNotification(MTTNotification::didCreateTask, $copy);
        }
        if (count($ids) === 0) {
            return [
                'ok' => false,
                'total' => 0,
                'error' => "Failed to copy tasks",
            ];
        }
        return [
            'ok' => true,
            'total' => count($ids),
            'list' => $ids,
        ];
    }


    function getId($id): void
    {
        $id = (int)$id;
        $repo = new TaskRepo(DBConnection::instance());
        $task = $repo->findTaskById($id);
        if (!$task) {
            $this->response->errorJsonContent(__("taskNotFound"), 404);
            return;
        }
        $this->access->checkReadAccess($task->listId);
        $t = [
            'ok' => true,
            'total' => 1,
            'list' => [
                $this->taskPresenter()->toJsonApiArray($task)
            ],
        ];
        $this->response->data = $t;
    }

    /**
     * Delete task by Id
     * @param mixed $id
     * @return void
     * @throws Exception
     */
    function deleteId($id): void
    {
        $id = (int)$id;
        $repo = new TaskRepo(DBConnection::instance());
        $task = $repo->findTaskById($id);
        if (!$task) {
            $this->response->errorJsonContent(__("taskNotFound"), 404);
            return;
        }
        $list = $this->access->checkAndGetListForRead($task->listId);
        $this->access->checkTaskForEdit($task, $list);
        $this->response->data = $this->deleteTask($task);
    }

    /**
     * Edit some properties of Task
     * @param mixed $id
     * @return void
     * @throws Exception
     */
    function putId($id): void
    {
        $id = (int)$id;
        $repo = new TaskRepo(DBConnection::instance());
        $task = $repo->findTaskById($id);
        if (!$task) {
            $this->response->errorJsonContent(__("taskNotFound"), 404);
            return;
        }
        $list = $this->access->checkAndGetListForRead($task->listId);
        $this->access->checkTaskForEdit($task, $list);
        $isOwner = $this->access->canWriteToList($list);

        $action = $this->req->jsonBody['action'] ?? '';
        switch ($action) {
            case 'edit':
                $result = $this->editTask($task, $list, $isOwner);
                if ($result !== null) {
                    $this->response->data = $result;
                }
                break;
            case 'complete': $this->response->data = $this->completeTask($task); break;
            case 'note':     $this->response->data = $this->editNote($task);     break;
            case 'move':
                if (!$isOwner) throw new AccessDeniedException();
                $this->response->data = $this->moveTask($task);
                break;
            case 'priority':
                if (!$isOwner) throw new AccessDeniedException();
                $this->response->data = $this->priorityTask($task);
                break;
            case 'delete':   $this->response->data = $this->deleteTask($task);   break; //compatibility
            default:         $this->response->errorJsonContent("Unexpected action", 400); return;
        }
    }


    /**
     * Change position of a task within its list.
     * Body must contain exactly one of `afterId` or `beforeId` - id of the neighbour task.
     * Task is placed immediately after (or before) the anchor task.
     * @param mixed $id
     * @return void
     * @throws Exception
     */
    function putPosition($id): void
    {
        $id = (int)$id;
        $repo = new TaskRepo(DBConnection::instance());
        $task = $repo->findTaskById($id);
        if (!$task) {
            $this->response->errorJsonContent(__("taskNotFound"), 404);
            return;
        }
        $this->access->checkWriteAccess($task->listId);

        $body = $this->req->jsonBody;
        $hasAfter = array_key_exists('afterId', $body);
        $hasBefore = array_key_exists('beforeId', $body);
        if ($hasAfter === $hasBefore) {
            $this->response->errorJsonContent("Exactly one of `afterId` or `beforeId` must be set", 400);
            return;
        }
        $isAfter = $hasAfter;
        $anchorId = (int)($isAfter ? $body['afterId'] : $body['beforeId']);
        if ($anchorId <= 0) {
            $this->response->errorJsonContent("Unexpected task id in `". ($isAfter ? 'afterId' : 'beforeId'). "`", 400);
            return;
        }
        if ($anchorId === $task->id) {
            # already in place
            $this->response->data = [
                'ok' => true,
                'total' => 1,
                'list' => [ [
                    'id' => $task->id,
                    'ow' => $task->ow,
                ] ],
            ];
            return;
        }

        $result = $repo->changeTaskPosition($task, $anchorId, $isAfter);
        if ($result === null) {
            $this->response->errorJsonContent(__("taskNotFound"), 404);
            return;
        }
        if ($result === false) {
            $this->response->errorJsonContent("Anchor task is in another list or has another completion state", 409);
            return;
        }

        MTTNotificationCenter::postNotification(MTTNotification::didEditTask, [
            'property' => 'ow',
            'task' => $task
        ]);

        $this->response->data = [
            'ok' => true,
            'total' => 1,
            'list' => [ [
                'id' => $task->id,
                'ow' => $task->ow,
            ] ],
        ];
    }


    /**
     * Parse task input string to components for representing in edit/add form
     * @return void
     * @throws Exception
     */
    function postParseTitle(): void
    {
        $listId = (int)($this->req->jsonBody['list'] ?? 0);
        if ($listId > 0) {
            $this->access->checkAndGetListForCreate($listId);
        }
        else {
            $this->access->checkWriteAccess();
        }
        $t = array(
            'title' => trim( $this->req->jsonBody['title'] ?? '' ),
            'prio' => 0,
            'tags' => '',
            'duedate' => '',
        );
        if ($this->context->config('smartsyntax') != 0 && (null !== $a = parseSmartSyntax($t['title'])))
        {
            $t['title'] = (string) ($a['title'] ?? '');
            $t['prio'] = (int) ($a['prio'] ?? 0);
            $t['tags'] = (string) ($a['tags'] ?? '');
            if (isset($a['duedate']) && $a['duedate'] != '') {
                $dueA = $this->taskPresenter()->prepareDuedate($a['duedate']);
                $t['duedate'] = $dueA['formatted'];
            }
        }
        $this->response->data = $t;
    }


    /**
     * Convert a note from the markup to HTML for the note preview in the task edit form.
     * @return void
     * @throws Exception
     */
    function postPreviewNote(): void
    {
        if (!is_logged())
            throw new AccessDeniedException();
        $note = $this->req->jsonBody['note'] ?? '';
        if (!is_string($note)) {
            $this->response->errorJsonContent("Malformed field: `note`", 400);
            return;
        }
        $this->response->data = [
            'ok' => true,
            'html' => noteMarkup($note, false),
            'markup' => $this->context->config('markup') == 'v1' ? 'v1' : 'markdown',
        ];
    }


    function postNewTaskCounter(): void
    {
        $curList = (int) ($this->req->jsonBody['list'] ?? 0);
        $curLater = (int) ($this->req->jsonBody['later'] ?? 0);

        $this->access->checkWriteAccess(); # need to be logged
        $this->access->checkReadAccess($curList);

        /** @var array{listId:int|string,later:int|null}[] */
        $lists = $this->req->jsonBody['lists'] ?? [];

        if (!is_array($lists)) {
            $this->response->errorJsonContent("Invalid argument", 400);
            return;
        }

        # remove lists without access granted
        /** @var array<int,int> */
        $listsLater = [];
        if ($lists)
        {
            foreach ($lists as $item) {
                $id = (int)($item['listId'] ?? 0);
                $later = (int) ($item['later'] ?? 0);
                $listsLater[$id] = $later;
            }
            $listRepo = new ListRepo(DBConnection::instance());
            $filteredLists = $listRepo->filterReadableListsForUser(userId(), array_keys($listsLater));

            $listsLater = array_filter($listsLater, function($listId) use ($filteredLists) {
                return in_array( $listId, $filteredLists );
            }, ARRAY_FILTER_USE_KEY);
        }

        $a = [];
        if ($listsLater) {
            $taskRepo = new TaskRepo(DBConnection::instance());
            $a = $taskRepo->counterOfNewTasksInLists($listsLater);
        }

        $time = time();

        $b = [];
        if ($curLater > 0) {
            $taskRepo = new TaskRepo(DBConnection::instance());
            $b = $taskRepo->idsOfNewTasksInList($curList, $curLater);
        }

        $this->response->data = [
            'ok' => true,
            'total' => count($b) + count($a),
            'tasks' => $b,
            'lists' => $a,
            'time' => $time
        ];
    }

    /* Private Functions */

    /**
     * Normalize a comma-separated list of tag names and validate it.
     * Owners may use any tag (new tags are created by TaskRepo::saveTask()).
     * Other users may use only existing public tags of the list owner,
     * plus tags that are already assigned to the task.
     * @param string $tags
     * @param TaskList $list
     * @param bool $isOwner
     * @param string[] $existingTagNames
     * @return string[]|null null when a tag is not allowed (response is set)
     * @throws Exception
     */
    private function prepareTaskTagNames(string $tags, TaskList $list, bool $isOwner, array $existingTagNames = []): ?array
    {
        $names = [];
        foreach (explode(',', $tags) as $tagName) {
            $tagName = str_replace(array('^','#'), '', trim($tagName));
            if ($tagName !== '') {
                $names[$tagName] = $tagName;
            }
        }
        $names = array_values($names);

        if (!$isOwner && $names) {
            $tagRepo = new TagRepo(DBConnection::instance());
            $allowed = $tagRepo->findTagsByNames($names, (int)$list->userId, true);
            $allowedNames = [];
            foreach ($allowed as $tag) {
                $allowedNames[mb_strtolower($tag->name)] = true;
            }
            foreach ($existingTagNames as $tagName) {
                $tagName = trim((string)$tagName);
                if ($tagName !== '') {
                    $allowedNames[mb_strtolower($tagName)] = true;
                }
            }
            foreach ($names as $tagName) {
                if (!isset($allowedNames[mb_strtolower($tagName)])) {
                    $this->response->errorJsonContent(__("tagNotAllowed"), 400);
                    return null;
                }
            }
        }

        return $names;
    }


    private function newTaskInList(TaskList $list, int $authorId, string $authorUsername, bool $isOwner): ?array
    {
        $failedResult = [
            'ok' => false,
            'total' => 0,
            'error' => "Invalid argument"
        ];
        $title = trim($this->req->jsonBody['title'] ?? '');
        $prio = 0;
        $tags = '';
        $duedate = null;
        if ($this->context->config('smartsyntax') != 0)
        {
            $a = parseSmartSyntax($title);
            if ($a === null) {
                return $failedResult;
            }
            $title = (string)$a['title'];
            $prio = (int)$a['prio'];
            $tags = (string)$a['tags'];
            if (isset($a['duedate']) && preg_match("|^\d+-\d+-\d+$|", $a['duedate'])) {
                $duedate = $a['duedate'];
            }
        }
        if ($title == '') {
            return $failedResult;
        }
        if ($this->context->config('autotag')) {
            $tags .= ',' . ($this->req->jsonBody['tag'] ?? '');
        }
        if (!$isOwner) {
            $prio = 0;
        }
        $tagNames = $this->prepareTaskTagNames($tags, $list, $isOwner);
        if ($tagNames === null) {
            return null;
        }

        $task = Task::create($title, $list->id, $authorId);
        $task->authorUsername = $authorUsername;
        $task->setPriority($prio);
        $task->setDuedate($duedate);
        $task->tagNames = $tagNames;

        $repo = new TaskRepo(DBConnection::instance());
        $repo->saveTask($task, $list);
        MTTNotificationCenter::postNotification(MTTNotification::didCreateTask, $task);

        return [
            'ok' => true,
            'total' => 1,
            'list' => [ $this->taskPresenter()->toJsonApiArray($task) ],
        ];
    }

    private function fullNewTaskInList(TaskList $list, int $authorId, string $authorUsername, bool $isOwner): ?array
    {
        $title = trim($this->req->jsonBody['title'] ?? '');
        if ($title == '')
            return [
                'ok' => false,
                'total' => 0,
                'error' => "Invalid argument"
            ];
        $note = $this->req->jsonBody['note'] ?? '';
        $prio = (int)($this->req->jsonBody['prio'] ?? 0);
        if ($prio < -1)
            $prio = -1;
        elseif ($prio > 2)
            $prio = 2;
        $duedate = MTTSmartSyntax::parseDuedate(trim( $this->req->jsonBody['duedate'] ?? '' ));
        $tags = $this->req->jsonBody['tags'] ?? '';
        if ($this->context->config('autotag'))
            $tags .= ',' . ($this->req->jsonBody['tag'] ?? '');
        if (!$isOwner) {
            $prio = 0;
        }
        $tagNames = $this->prepareTaskTagNames(is_string($tags) ? $tags : '', $list, $isOwner);
        if ($tagNames === null) {
            return null;
        }

        $task = Task::create($title, $list->id, $authorId);
        $task->authorUsername = $authorUsername;
        $task->setNote($note);
        $task->setPriority($prio);
        $task->setDuedate($duedate);
        $task->tagNames = $tagNames;

        $repo = new TaskRepo(DBConnection::instance());
        $repo->saveTask($task, $list);
        MTTNotificationCenter::postNotification(MTTNotification::didCreateTask, $task);

        return [
            'ok' => true,
            'total' => 1,
            'list' => [ $this->taskPresenter()->toJsonApiArray($task) ],
        ];
    }

    private function editTask(Task $task, TaskList $list, bool $isOwner): ?array
    {
        $title = trim($this->req->jsonBody['title'] ?? '');
        if ($title == '')
            return [
                'ok' => false,
                'total' => 0,
                'error' => "Invalid argument"
            ];
        $note = $this->req->jsonBody['note'] ?? '';
        $prio = (int)($this->req->jsonBody['prio'] ?? 0);
        if ($prio < -1)
            $prio = -1;
        elseif ($prio > 2)
            $prio = 2;
        $duedate = MTTSmartSyntax::parseDuedate(trim( $this->req->jsonBody['duedate'] ?? '' ));
        $tags = trim( $this->req->jsonBody['tags'] ?? '' );

        $tagNames = $this->prepareTaskTagNames($tags, $list, $isOwner, $task->tagNames ?? []);
        if ($tagNames === null) {
            return null;
        }

        $task->setTitle($title);
        $task->setNote($note);
        if ($isOwner) {
            $task->setPriority($prio);
        }
        $task->setDuedate($duedate);
        $task->tagNames = $tagNames;

        $repo = new TaskRepo(DBConnection::instance());
        $repo->saveTask($task, $list);

        MTTNotificationCenter::postNotification(MTTNotification::didEditTask, [
            'task' => $task
        ]);

        return [
            'ok' => true,
            'total' => 1,
            'list' => [ $this->taskPresenter()->toJsonApiArray($task) ],
        ];
    }


    private function moveTask(Task $task): ?array
    {
        #$fromId = (int)($this->req->jsonBody['from'] ?? 0);
        $toId = (int)($this->req->jsonBody['to'] ?? 0);

        $failedResult = [
            'ok' => false,
            'total' => 0,
            'error' => "Failed to move a task",
        ];

        if ($toId <= 0 || $task->listId == $toId) {
            return $failedResult;
        }
        $list = $this->access->checkAndGetListForWrite($toId, true);

        if ($task->setList($list)) {
            $repo = new TaskRepo(DBConnection::instance());
            $repo->updateTaskProperties($task);
            MTTNotificationCenter::postNotification(MTTNotification::didEditTask, [
                'property' => 'listId',
                'task' => $task
            ]);
        }

        return [
            'ok' => true,
            'total' => 1,
            'list' => [ $this->taskPresenter()->toJsonApiArray($task) ]
        ];
    }


    private function completeTask(Task $task): ?array
    {
        $compl = boolval($this->req->jsonBody['compl'] ?? 0);
        if ($task->setIsCompleted($compl)) {
            $repo = new TaskRepo(DBConnection::instance());
            $repo->updateTaskProperties($task);
            MTTNotificationCenter::postNotification(MTTNotification::didCompleteTask, $task);
        }

        return [
            'ok' => true,
            'total' => 1,
            'list' => [ $this->taskPresenter()->toJsonApiArray($task) ],
        ];
    }


    private function editNote(Task $task): ?array
    {
        $note = $this->req->jsonBody['note'] ?? '';
        if ($task->setNote($note)) {
            $repo = new TaskRepo(DBConnection::instance());
            $repo->updateTaskProperties($task);
            MTTNotificationCenter::postNotification(MTTNotification::didEditTask, [
                'property' => 'note',
                'task' => $task
            ]);
        }
        return [
            'ok' => true,
            'total' => 1,
            'list' => [ $this->taskPresenter()->toJsonApiArray($task) ],
        ];
    }

    private function priorityTask(Task $task): ?array
    {
        $prio = (int)($this->req->jsonBody['prio'] ?? 0);
        if ($prio < -1)
            $prio = -1;
        elseif ($prio > 2)
            $prio = 2;

        if ($task->setPriority($prio)) {
            $repo = new TaskRepo(DBConnection::instance());
            $repo->updateTaskProperties($task);
            MTTNotificationCenter::postNotification(MTTNotification::didEditTask, [
                'property' => 'priority',
                'task' => $task
            ]);
        }
        return [
            'ok' => true,
            'total' => 1,
            'list' => [ $this->taskPresenter()->toJsonApiArray($task) ]
        ];
    }



    /**
     * Reads ids from request body, loads tasks and checks write access to their lists.
     * Sets error response and returns null on failure.
     * @return Task[]|null
     */
    private function getRequestedTasks(): ?array
    {
        $ids = $this->req->jsonBody['ids'] ?? '';
        if (!is_array($ids) || !array_is_list($ids) || empty($ids)) {
            $this->response->errorJsonContent("Malformed field: `ids`", 400);
            return null;
        }

        /** @var Task[] $tasks */
        $tasks = [];
        $listIds = [];
        $repo = new TaskRepo(DBConnection::instance());

        foreach ($ids as $id) {
            $task = $repo->findTaskById((int)$id);
            if (!$task) continue;
            $listIds[] = $task->listId;
            $tasks[] = $task;
        }
        if (empty($tasks)) {
            $this->response->errorJsonContent(__("taskNotFound"), 404);
            return null;
        }
        foreach (array_unique($listIds) as $listId) {
            $this->access->checkWriteAccess($listId);
        }

        return $tasks;
    }


    private function deleteTask(Task $task)
    {
        $repo = new TaskRepo(DBConnection::instance());
        $t = [
            'ok' => true,
            'total' => $repo->deleteTaskById($task->id),
            'list' => [ array('id' => $task->id) ]
        ];
        if ($t['total']) {
            MTTNotificationCenter::postNotification(MTTNotification::didDeleteTask, $task);
        }
        return $t;
    }

}
