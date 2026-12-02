<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Sends e-mail notifications to the owner of a list when a task is created in it.
 *
 * The recipient preferences are stored per user:
 *  - emailNotifyNewTaskByMe     - notify about tasks created by the owner
 *  - emailNotifyNewTaskByOthers - notify about tasks created by other users (multi-user installations only)
 */
class EmailNotifier implements MTTNotificationObserverInterface
{
    /**
     * @var array<int, array{to: string, subject: string, body: string}>
     */
    private array $queue = [];

    private static bool $registered = false;

    /**
     * Subscribe the notifier to task creation once per process.
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        MTTNotificationCenter::addObserverForNotification(MTTNotification::didCreateTask, new self());
    }

    public function notification(string $notification, $object)
    {
        if ($notification === MTTNotification::didCreateTask) {
            if (!$object instanceof Task) {
                throw new InvalidArgumentException('Unexpected payload for didCreateTask, Task instance expected');
            }
            $this->handleTaskCreated($object);
        }
        else if ($notification === MTTNotification::didFinishRequest) {
            $this->processQueue();
        }
    }

    private function handleTaskCreated(Task $task): void
    {
        if (defined('MTT_DEMO')) {
            return;
        }
        if ((int)$task->id <= 0 || (int)$task->listId <= 0) {
            return;
        }

        $db = DBConnection::instance();
        $list = (new ListRepo($db))->findRealListById((int)$task->listId);
        if (!$list || !$list->userId) {
            return;
        }
        $ownerId = (int)$list->userId;
        $isOwnerAuthor = ((int)$task->authorId === $ownerId);

        $prefKey = $isOwnerAuthor ? 'emailNotifyNewTaskByMe' : 'emailNotifyNewTaskByOthers';
        $prefs = UserConfig::requestUserDomain($ownerId, Config::userDomain) ?? [];
        if ((int)($prefs[$prefKey] ?? 0) !== 1) {
            return;
        }

        $owner = (new UserRepo($db))->findUserById($ownerId);
        if (!$owner || !$owner->email || !isValidEmail((string)$owner->email)) {
            return;
        }

        # The author username is not always filled in the payload, so resolve it by id
        if (($task->authorUsername ?? '') === '' && (int)$task->authorId > 0) {
            $author = (new UserRepo($db))->findUserById((int)$task->authorId);
            $task->authorUsername = (string)($author->username ?? '');
        }

        $url = routerMakeUserUrl('task/'. $task->id, (string)($owner->username ?? ''), true);
        [$subject, $body] = self::buildTaskCreatedMessage($task, (string)($list->name ?? ''), $url);

        $this->queue[] = [
            'to' => (string)$owner->email,
            'subject' => $subject,
            'body' => $body,
        ];
        MTTNotificationCenter::addObserverForNotification(MTTNotification::didFinishRequest, $this);
    }

    private function processQueue(): void
    {
        while (count($this->queue) > 0) {
            $item = array_shift($this->queue);
            try {
                if (!mtt_mail($item['to'], $item['subject'], $item['body'])) {
                    error_log('E-mail notification failed: '. (string)(MTTVars::$mailerLastError ?? ''));
                }
            }
            catch (Throwable $e) {
                error_log('E-mail notification exception: '. $e->getMessage());
            }
        }
    }

    /**
     * Build the subject and the HTML body of the "task created" e-mail.
     *
     * @param null|string $siteTitle Null means the current site title
     * @return array{0: string, 1: string}
     */
    public static function buildTaskCreatedMessage(Task $task, string $listName, string $url, ?string $siteTitle = null): array
    {
        if ($siteTitle === null) {
            $siteTitle = (string)get_unsafe_mttinfo('title');
        }
        $mttTitle = str_replace(["\r", "\n"], '', $siteTitle);
        $subject = '['. $mttTitle. '] New task #'. (int)$task->id;
        $authorUsername = (string)($task->authorUsername ?? '');
        if ($authorUsername === '') {
            $authorUsername = '<Unknown>';
        }

        $lines = [];
        $lines[] = $authorUsername. ' created new task in '. $listName. '.';
        $lines[] = (string)$task->title;
        $lines[] = '';
        if ((string)($task->duedate ?? '') !== '') {
            $lines[] = 'Due: '. $task->duedate;
        }
        if (count($task->tagNames) > 0) {
            $lines[] = 'Tags: '. implode(', ', array_map('strval', $task->tagNames));
        }
        if (end($lines) !== '') {
            $lines[] = '';
        }

        $body = nl2br(htmlspecialchars(implode("\n", $lines), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $body .= '<br><a href="'. $safeUrl. '">'. $safeUrl. '</a>';

        return [$subject, $body];
    }
}
