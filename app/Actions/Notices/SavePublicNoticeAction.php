<?php

declare(strict_types=1);

namespace App\Actions\Notices;

use App\Actions\Audit\LogAuditAction;
use App\Models\PublicNotice;
use App\Services\SanitizeHtml;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class SavePublicNoticeAction
{
    public function __construct(
        private readonly SanitizeHtml $sanitizer,
        private readonly LogAuditAction $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated SavePublicNoticeRequest input.
     */
    public function handle(PublicNotice $notice, array $data, ?UploadedFile $file, ?CarbonImmutable $publishAt, string $userId): PublicNotice
    {
        $isNew = ! $notice->exists;
        $before = $isNew ? null : $this->summary($notice);
        $oldFile = $notice->attachment_path;

        $notice->fill([
            'type' => $data['type'],
            // Empty strings clear a translation; a missing key would keep the old one.
            'title' => ['am' => trim($data['title']['am']), 'en' => trim($data['title']['en'] ?? '')],
            'content' => [
                'am' => $this->sanitizer->clean($data['content']['am'] ?? ''),
                'en' => $this->sanitizer->clean($data['content']['en'] ?? ''),
            ],
            'is_urgent' => $data['is_urgent'],
            'is_published' => $data['mode'] !== 'hidden',
            'published_at' => match ($data['mode']) {
                'schedule' => $publishAt?->setTimezone(config('app.timezone')),
                // Keeps the original date when a notice is corrected or shown again.
                'now' => $notice->published_at?->isPast() ? $notice->published_at : now(),
                default => $notice->published_at?->isPast() ? $notice->published_at : null,
            },
            'visible_until' => $data['has_end'] ? $data['visible_until'] : null,
        ]);
        $notice->created_by ??= $userId;

        if ($file !== null) {
            // Private disk: a file must not be reachable before its notice is published.
            $notice->attachment_path = $file->store('notices', 'local');
            $notice->attachment_name = mb_substr($file->getClientOriginalName(), 0, 255);
        } elseif ($data['remove_attachment']) {
            $notice->attachment_path = $notice->attachment_name = null;
        }

        $notice->save();

        if ($oldFile !== null && $oldFile !== $notice->attachment_path) {
            Storage::disk('local')->delete($oldFile);
        }

        $this->audit->handle($isNew ? 'public_notice_created' : 'public_notice_updated', 'public_notices',
            $notice->id, $before, $this->summary($notice));

        return $notice;
    }

    /** @return array<string, mixed> */
    private function summary(PublicNotice $notice): array
    {
        return [
            'title' => $notice->getTranslation('title', 'am', false),
            'type' => $notice->type->value,
            'state' => $notice->state(),
            'urgent' => $notice->is_urgent,
            'attachment' => $notice->attachment_name,
        ];
    }
}
