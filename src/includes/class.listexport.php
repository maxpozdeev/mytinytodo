<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2010-2011,2019-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

final class MTTListExport
{
    /**
     * @param Task[] $tasks
     */
    public function __construct(
        private readonly TaskList $list,
        private readonly array $tasks,
    ) {
    }

    public function printCSV(): void
    {
        $s = "\xEF\xBB\xBF". "Id;Completed;Priority;Task;Notes;Tags;Due;DateCreated;DateCompleted\n";
        foreach ($this->tasks as $task) {
            $row = [];
            $row[] = $task->id;
            $row[] = $task->isCompleted ? '1' : '0';
            $row[] = $task->priority;
            $row[] = $this->escapeCsv($task->title);
            $row[] = $this->escapeCsv($task->note ?? '');
            $row[] = $this->escapeCsv(implode(',', $task->tagNames));
            $row[] = $task->duedate ?? '';
            $row[] = date('Y-m-d H:i:s O', $task->d_created);
            $row[] = $task->d_completed ? date('Y-m-d H:i:s O', $task->d_completed) : '';
            $s .= implode(';', $row). "\n";
        }

        header('Content-type: text/csv; charset=utf-8');
        header('Content-disposition: attachment; filename=list_'. (int)$this->list->id. '.csv');
        print $s;
    }

    private function escapeCsv(string $v): string
    {
        //escape formulas
        $nf = '';
        $trimmed = ltrim($v);
        if (strlen($trimmed) > 0 && in_array(substr($trimmed, 0, 1), ['=', '+', '-', '@'])) {
            $nf = "'";
        }
        return '"'. $nf. str_replace('"', '""', $v). '"';
    }
    public function printICal(): void
    {
        $mttToIcalPrio = [-1 => 9, 1 => 5, 2 => 1];
        $s = "BEGIN:VCALENDAR\r\n".
             "VERSION:2.0\r\n".
             "METHOD:PUBLISH\r\n".
             "CALSCALE:GREGORIAN\r\n".
             "PRODID:-//myTinyTodo//iCalendar Export v2.0//EN\r\n".
             $this->utf8Chunks("NAME:". $this->list->name). "\r\n".
             $this->utf8Chunks("X-WR-CALNAME:". $this->list->name). "\r\n".
             "X-MTT-TIMEZONE:". Config::get('timezone')."\r\n";

        # to-do
        foreach ($this->tasks as $task) {
            $a = [];
            $a[] = "BEGIN:VTODO";
            $a[] = "UID:". $task->uuid;
            $a[] = "CREATED:". gmdate('Ymd\THis\Z', $task->d_created);
            $a[] = "DTSTAMP:". gmdate('Ymd\THis\Z', $task->d_edited);
            $a[] = "LAST-MODIFIED:". gmdate('Ymd\THis\Z', $task->d_edited);
            $a[] = $this->utf8Chunks("SUMMARY:". $task->title);
            if ($task->duedate) {
                $dda = explode('-', $task->duedate);
                $a[] = "DUE;VALUE=DATE:".sprintf("%u%02u%02u", $dda[0], $dda[1], $dda[2]);
            }
            # Apple's iCal and Thunderbird priorities: low-9, medium-5, high-1
            if ($task->priority != 0 && isset($mttToIcalPrio[$task->priority])) {
                $a[] = "PRIORITY:". $mttToIcalPrio[$task->priority];
            }
            $a[] = "X-MTT-PRIORITY:". $task->priority;

            $descr = [];
            if ($task->tagNames) {
                $descr[] = Lang::instance()->get('tags'). ": ". implode(', ', $task->tagNames);
            }
            if ($task->note && $task->note != '') {
                $descr[] = Lang::instance()->get('note'). ": ". $task->note;
            }
            if ($descr) {
                $a[] = $this->utf8Chunks(
                    "DESCRIPTION:". str_replace("\n", '\\n', implode("\n", $descr))
                );
            }

            if ($task->isCompleted) {
                $a[] = "STATUS:COMPLETED"; #used in Mozilla Thunderbird
                $a[] = "COMPLETED:". gmdate('Ymd\THis\Z', $task->d_completed);
            }

            $a[] = "END:VTODO\r\n";
            $s .= implode("\r\n", $a);
        }

        # events
        foreach ($this->tasks as $task) {
            if (!$task->duedate || $task->isCompleted) {
                continue;  # skip tasks completed and without duedate
            }
            $a = [];
            $a[] = "BEGIN:VEVENT";
            $a[] = "UID:_". $task->uuid;  # do not duplicate VTODO UID
            $a[] = "CREATED:". gmdate('Ymd\THis\Z', $task->d_created);
            $a[] = "DTSTAMP:". gmdate('Ymd\THis\Z', $task->d_edited);
            $a[] = "LAST-MODIFIED:". gmdate('Ymd\THis\Z', $task->d_edited);
            $a[] = $this->utf8Chunks("SUMMARY:". $task->title);
            if ($task->priority != 0 && isset($mttToIcalPrio[$task->priority])) {
                $a[] = "PRIORITY:". $mttToIcalPrio[$task->priority];
            }
            $dda = explode('-', $task->duedate);
            $a[] = "DTSTART;VALUE=DATE:".sprintf("%u%02u%02u", $dda[0], $dda[1], $dda[2]);
            $a[] = "DTEND;VALUE=DATE:".date(
                'Ymd',
                mktime(1, 1, 1, (int)$dda[1], (int)$dda[2], (int)$dda[0]) + 86400
            );

            $descr = [];
            if (count($task->tagNames)) {
                $descr[] = Lang::instance()->get('tags'). ": ". implode(', ', $task->tagNames);
            }
            if ($task->note && $task->note != '') {
                $descr[] = Lang::instance()->get('note'). ": ". $task->note;
            }
            if ($descr) {
                $a[] = $this->utf8Chunks(
                    "DESCRIPTION:". str_replace("\n", '\\n', implode("\n", $descr))
                );
            }

            $a[] = "END:VEVENT\r\n";
            $s .= implode("\r\n", $a);
        }

        $s .= "END:VCALENDAR\r\n";
        header('Content-type: text/calendar; charset=utf-8');
        header('Content-disposition: attachment; filename=list_'. (int)$this->list->id. '.ics');
        print $s;
    }

    private function utf8Chunks(string $text, int $chunklen = 75, string $delimiter = "\r\n\t"): string
    {
        if ($text == '') {
            return '';
        }
        preg_match_all('/./u', $text, $m);
        $chars = $m[0];
        $a = [];
        $s = '';
        $max = count($chars);
        for ($i = 0; $i < $max; $i++) {
            $ch = $chars[$i];
            if (strlen($s) + strlen($ch) > $chunklen) {
                $a[] = $s;
                $s = $ch;
            }
            else {
                $s .= $ch;
            }
        }
        if ($s != '') {
            $a[] = $s;
        }
        return implode($delimiter, $a);
    }

}
