<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Builds JSON API representation of a task using request-scoped config and language.
 */
final class TaskPresenter
{
    private readonly MTTDateTimeFormatter $formatter;

    public function __construct(
        private readonly ConfigDictionary $config,
        private readonly Lang $lang
    ) {
        $this->formatter = new MTTDateTimeFormatter($config, $lang);
    }

    public function toJsonApiArray(Task $task): array
    {
        $isEdited = ($task->d_edited && $task->d_edited != $task->d_created);
        $dCreated = $this->formatter->timestampToDatetime($task->d_created);
        $dEdited = $isEdited ? $this->formatter->timestampToDatetime($task->d_edited) : '';
        $dCompleted = $task->d_completed ? $this->formatter->timestampToDatetime($task->d_completed) : '';

        if (!$this->config->get('showtime')) {
            $dCreatedFull = $this->formatter->timestampToDatetime($task->d_created, true);
            $dEditedFull = $isEdited ? $this->formatter->timestampToDatetime($task->d_edited, true) : '';
            $dCompletedFull = $task->d_completed ? $this->formatter->timestampToDatetime($task->d_completed, true) : '';
        }
        else {
            $dCreatedFull = $dCreated;
            $dEditedFull = $dEdited;
            $dCompletedFull = $dCompleted;
        }
        $dueA = $this->prepareDuedate($task->duedate);

        return array(
            'id' => $task->id ?? '',                //int
            'listId' => $task->listId ?? 0,         //int
            'authorUsername' => htmlspecialchars($task->authorUsername),
            'listName' => htmlspecialchars($task->listName ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'title' => $task->titleHtml(),
            'titleText' => $task->title,            // raw, not escaped
            'note' => $this->noteHtml($task),
            'noteText' => $task->note ?? '',        // raw, not escaped
            'compl' => $task->isCompleted ? 1 : 0,
            'prio' => $task->priority,              //int
            'isEdited' => (bool)$isEdited,          //bool

            'date' => htmlspecialchars($dCreated),
            'dateInt' => $task->d_created,                      //int
            'dateFull' => htmlspecialchars($dCreatedFull),
            'dateInlineTitle' => htmlspecialchars(sprintf($this->lang->get('taskdate_inline_created'), $dCreated)),

            'dateEdited' => htmlspecialchars($dEdited),
            'dateEditedInt' => $task->d_edited,                 //int
            'dateEditedFull' => htmlspecialchars($dEditedFull),
            'dateEditedInlineTitle' => htmlspecialchars(sprintf($this->lang->get('taskdate_inline_edited'), $dEdited)),

            'dateCompleted' => htmlspecialchars($dCompleted),
            'dateCompletedFull' => htmlspecialchars($dCompletedFull),
            'dateCompletedInlineTitle' => $dCompleted !== '' ? htmlspecialchars(sprintf($this->lang->get('taskdate_inline_completed'), $dCompleted)) : '',

            'duedate' => htmlspecialchars($dueA['formatted']),
            'dueClass' => htmlspecialchars($dueA['class']),
            'dueStr' => htmlspecialchars($dueA['str']),
            'dueInt' => $dueA['int'],                           //int
            'dueTitle' => $dueA['formattedlong'] !== '' ? htmlspecialchars(sprintf($this->lang->get('taskdate_inline_duedate'), $dueA['formattedlong'])) : '',

            'tags' => htmlspecialchars(implode(',', $task->tagNames), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'tags_ids' => htmlspecialchars(implode(',', $task->tagIds), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),

            //FIXME: dont use ow
            'ow' => $task->ow,
        );
    }

    /**
     * Parse duedate and prepare array of properties for Json Api.
     *
     * @return array{class:string,str:string,formatted:string,formattedlong:string,timestamp:int,int:int}
     */
    public function prepareDuedate(?string $duedate): array
    {
        $a = array( 'class'=>'', 'str'=>'', 'formatted'=>'', 'formattedlong'=>'', 'timestamp'=>0, 'int'=>0 );
        if (is_null($duedate) || $duedate === '') {
            return $a;
        }
        $ad = explode('-', $duedate);
        $y = (int)$ad[0];
        $m = (int)$ad[1];
        $d = (int)$ad[2];
        $a['timestamp'] = mktime(0, 0, 0, $m, $d, $y);
        $a['int'] = $y * 10000 + $m * 100 + $d;

        $oToday = new DateTimeImmutable(date("Y-m-d"));
        $oDue = new DateTimeImmutable($duedate);
        $oDiff = $oToday->diff($oDue);
        if ($oDiff === false) {
            return $a;
        }
        $thisYear = ((int)$oToday->format('Y') == $y);
        $days = $oDiff->days;
        if ($oDiff->invert) $days *= -1;

        $exact = (bool)$this->config->get('exactduedate');

        if ($days < -7 && !$thisYear) {
            $a['class'] = 'past';
            $a['str'] = $this->formatter->formatDate3($this->config->get('dateformat2'), $y, $m, $d);
        }
        elseif ($days < -7) {
            $a['class'] = 'past';
            $a['str'] = $this->formatter->formatDate3($this->config->get('dateformatshort'), $y, $m, $d);
        }
        elseif ($days < -1) {
            $a['class'] = 'past';
            $a['str'] = !$exact ? sprintf($this->lang->get('daysago'), abs($days))
                : $this->formatter->formatDate3($this->config->get('dateformatshort'), $y, $m, $d);
        }
        elseif ($days == -1) {
            $a['class'] = 'past';
            $a['str'] = !$exact ? $this->lang->get('yesterday')
                : $this->formatter->formatDate3($this->config->get('dateformatshort'), $y, $m, $d);
        }
        elseif ($days == 0) {
            $a['class'] = 'today';
            $a['str'] = !$exact ? $this->lang->get('today')
                : $this->formatter->formatDate3($this->config->get('dateformatshort'), $y, $m, $d);
        }
        elseif ($days == 1) {
            $a['class'] = 'today';
            $a['str'] = !$exact ? $this->lang->get('tomorrow')
                : $this->formatter->formatDate3($this->config->get('dateformatshort'), $y, $m, $d);
        }
        elseif ($days <= 7) {
            $a['class'] = 'soon';
            $a['str'] = !$exact ? sprintf($this->lang->get('indays'), $days)
                : $this->formatter->formatDate3($this->config->get('dateformatshort'), $y, $m, $d);
        }
        elseif ($thisYear) {
            $a['class'] = 'future';
            $a['str'] = $this->formatter->formatDate3($this->config->get('dateformatshort'), $y, $m, $d);
        }
        else {
            $a['class'] = 'future';
            $a['str'] = $this->formatter->formatDate3($this->config->get('dateformat2'), $y, $m, $d);
        }

        #avoid short year
        $fmt = str_replace('y', 'Y', $this->config->get('dateformat2'));
        $a['formatted'] = $this->formatter->formatTime($fmt, $a['timestamp']);
        $a['formattedlong'] = $this->formatter->formatTime($this->config->get('dateformat'), $a['timestamp']);

        return $a;
    }


    // Task::noteHtml()
    private function noteHtml(Task $task): string
    {
        $note = $task->note ?? '';
        if ($this->config->get('markup') === 'v1') {
            return mttMarkup_v1($note);
        }
        return markdownToHtml($note);
    }
}

