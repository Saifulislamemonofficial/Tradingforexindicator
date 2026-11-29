<?php

namespace App\Enums;

/** Journal note category. */
enum NoteType: string
{
    case General = 'general';
    case Lesson = 'lesson';
    case Mistake = 'mistake';
    case Idea = 'idea';
    case Review = 'review';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }
}
