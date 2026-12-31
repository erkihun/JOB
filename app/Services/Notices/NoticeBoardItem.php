<?php

declare(strict_types=1);

namespace App\Services\Notices;

use App\Models\PublicNotice;
use App\Models\RecruitmentAnnouncement;
use App\Services\SanitizeHtml;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/** One entry of the public announcements list, whichever kind it comes from. */
final readonly class NoticeBoardItem
{
    /** Table rows shown before the reader opens the notice. */
    private const PREVIEW_ROWS = 6;

    private function __construct(
        public string $title,
        public string $url,
        public string $text,
        public ?CarbonInterface $publishedAt,
        public string $label,
        public string $tone,
        public bool $urgent = false,
        public ?string $locale = null,
        private string $html = '',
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
            html: (string) $announcement->content,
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
            html: $notice->text('content'),
        );
    }

    public function excerpt(int $length): string
    {
        return Str::limit($this->text, $length);
    }

    /**
     * The first rows of the first table, as a table, and how many rows are left out.
     *
     * @return array{html: string, more: int}|null
     */
    public function tablePreview(): ?array
    {
        $start = stripos($this->html, '<table');
        if ($start === false) {
            return null;
        }

        $end = $start;
        for ($rows = 0; $rows < self::PREVIEW_ROWS && ($next = stripos($this->html, '</tr>', $end)) !== false; $rows++) {
            $end = $next + strlen('</tr>');
        }
        // Rows that hold pages of text are no preview.
        if ($rows === 0 || $end - $start > 30_000) {
            return null;
        }

        return [
            // The purifier closes the tags that the cut left open.
            'html' => app(SanitizeHtml::class)->forDisplay(substr($this->html, $start, $end - $start)),
            'more' => max(0, substr_count(strtolower($this->html), '<tr') - $rows),
        ];
    }

    /** The words outside the tables: a table read as one long line makes no sense. */
    private static function plain(string $html): string
    {
        if (($start = stripos($html, '<table')) !== false) {
            $before = substr($html, 0, $start);
            $html = trim(html_entity_decode(strip_tags($before)), " \n\r\t\u{A0}") !== '' ? $before
                : substr($html, (int) strripos($html, '</table>'));
        }

        return Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', $html))));
    }
}
