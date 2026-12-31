<?php

declare(strict_types=1);

namespace App\Enums;

/** What a general notice is about. Shown as a label on the public site. */
enum PublicNoticeType: string
{
    case ExamCall = 'exam_call';
    case Result = 'result';
    case DateChange = 'date_change';
    case General = 'general';

    public function label(): string
    {
        return __('notices.type.'.$this->value);
    }

    /** Badge class suffix, see .badge-* in app.css. */
    public function tone(): string
    {
        return match ($this) {
            self::ExamCall => 'info',
            self::Result => 'success',
            self::DateChange => 'warning',
            self::General => 'gray',
        };
    }
}
