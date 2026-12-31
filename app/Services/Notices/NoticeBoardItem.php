<?php

declare(strict_types=1);

namespace App\Services\Notices;

use App\Models\PublicNotice;
use App\Models\RecruitmentAnnouncement;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/** One entry of the public announcements list, whichever kind it comes from. */
final readonly class NoticeBoardItem
{
    private function __construct(
        public string $title,
        public string $url,
        public string $text,
        public ?CarbonInterface $publishedAt,
        public string $label,
        public string $tone,
        public bool $urgent = false,
        public ?string $locale = null,
    ) {}

    public static function fromAnnouncement(RecruitmentAnnouncement $announcement): self
    {
        return new self(
            title: $announcement->subject,
            url: route('announcements.show', $announcement),
            text: self::plain((string) $announcement->content),
            publishedAt: $announcement->published_at,
            label: __('notices.type.recruitment'),
            tone: 'gray',
        );
    }

    public static function fromNotice(PublicNotice $notice): self
    {
        return new self(
            title: $notice->text('title'),
            url: route('announcements.notices.show', $notice),
            // A notice can be just a file: then its name says what is inside.
            text: self::plain($notice->text('content')) ?: (string) $notice->attachment_name,
            publishedAt: $notice->published_at?->copy()->setTimezone(PublicNotice::TIMEZONE),
            label: $notice->type->label(),
            tone: $notice->type->tone(),
            urgent: $notice->is_urgent,
            locale: $notice->textLocale('title'),
        );
    }

    public function excerpt(int $length): string
    {
        return Str::limit($this->text, $length);
    }

    private static function plain(string $html): string
    {
        return Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', $html))));
    }
}
