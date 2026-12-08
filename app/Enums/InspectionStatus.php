<?php

namespace App\Enums;

enum InspectionStatus: string
{
    case ToDo = 'to_do';
    case InProgress = 'in_progress';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::ToDo => 'To do',
            self::InProgress => 'In progress',
            self::Completed => 'Done',
        };
    }
}
