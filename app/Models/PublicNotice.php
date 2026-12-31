<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PublicNoticeType;
use App\Models\Concerns\HasOrderedUuid;
use App\Services\SanitizeHtml;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * Any notice for the public site that is not a recruitment announcement: exam
 * calls, results, date changes. It has no application period and no stages.
 */
class PublicNotice extends Model
{
    use HasFactory, HasOrderedUuid, HasTranslations, SoftDeletes;

    /** Dates typed by staff are Ethiopian wall-clock dates, whatever APP_TIMEZONE is. */
    public const TIMEZONE = 'Africa/Addis_Ababa';

    /** Needed to write, publish and remove notices. */
    public const PERMISSION = 'recruitment-announcements.publish';

    /** @var list<string> */
    public array $translatable = ['title', 'content'];

    protected $fillable = [
        'type', 'title', 'content', 'attachment_path', 'attachment_name',
        'is_urgent', 'is_published', 'published_at', 'visible_until', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => PublicNoticeType::class,
            'is_urgent' => 'boolean',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'visible_until' => 'date',
        ];
    }

    public static function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @param  Builder<PublicNotice>  $query */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where('published_at', '<=', now())
            ->where(fn (Builder $q) => $q->whereNull('visible_until')->orWhereDate('visible_until', '>=', self::today()));
    }

    /** hidden | scheduled | expired | visible */
    public function state(): string
    {
        return match (true) {
            ! $this->is_published || $this->published_at === null => 'hidden',
            $this->visible_until !== null && $this->visible_until->toDateString() < self::today() => 'expired',
            $this->published_at->isFuture() => 'scheduled',
            default => 'visible',
        };
    }

    public function isVisible(): bool
    {
        return ! $this->trashed() && $this->state() === 'visible';
    }

    /** The text in the visitor's language, or in the other one when it was not translated. */
    public function text(string $field): string
    {
        return (string) $this->getTranslation($field, $this->textLocale($field), false);
    }

    public function textLocale(string $field): string
    {
        $locale = app()->getLocale() === 'en' ? 'en' : 'am';
        $other = $locale === 'en' ? 'am' : 'en';

        return filled($this->getTranslation($field, $locale, false)) ? $locale : $other;
    }

    public function renderableHtml(): string
    {
        return app(SanitizeHtml::class)->forDisplay($this->text('content'));
    }

    public function attachmentIsImage(): bool
    {
        return in_array(strtolower(pathinfo((string) $this->attachment_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
    }
}
