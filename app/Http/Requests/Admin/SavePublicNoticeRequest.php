<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\PublicNoticeType;
use App\Models\PublicNotice;
use App\Services\SanitizeHtml;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SavePublicNoticeRequest extends FormRequest
{
    /**
     * Counts the HTML, not just the words: a table of 900 people pasted from Word is about
     * 500,000 characters. This only stops something that could not be saved or shown.
     */
    public const MAX_CONTENT = 3_000_000;

    public function authorize(): bool
    {
        return $this->user()?->can(PublicNotice::PERMISSION) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $current = $this->notice()?->visible_until?->toDateString();

        return [
            'type' => ['required', Rule::enum(PublicNoticeType::class)],
            'title' => ['required', 'array'],
            'title.am' => ['required', 'string', 'max:255'],
            'title.en' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'array'],
            // A notice may be just a file, such as a scanned letter.
            'content.am' => [Rule::requiredIf(! $this->willHaveAttachment()), 'nullable', 'string', 'max:'.self::MAX_CONTENT],
            'content.en' => ['nullable', 'string', 'max:'.self::MAX_CONTENT],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'remove_attachment' => ['boolean'],
            'is_urgent' => ['boolean'],
            'mode' => ['required', 'in:hidden,now,schedule'],
            'publish_date' => ['nullable', 'required_if:mode,schedule', 'date_format:Y-m-d'],
            'publish_time' => ['nullable', 'required_if:mode,schedule', 'date_format:H:i'],
            'has_end' => ['boolean'],
            'visible_until' => ['nullable', 'required_if:has_end,true', 'date_format:Y-m-d',
                // An ended notice can still be corrected without moving its end date.
                Rule::when($this->boolean('has_end') && $this->input('visible_until') !== $current, ['after_or_equal:'.PublicNotice::today()])],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && ! $this->fitsDatabase()) {
                $validator->errors()->add('content.am', __('notices.text_too_long'));
            }
        }, function (Validator $validator): void {
            $publishAt = $validator->errors()->isEmpty() ? $this->publishAt() : null;
            if ($publishAt === null) {
                return;
            }
            if ($publishAt->isPast()) {
                $validator->errors()->add('publish_date', __('notices.schedule_in_future'));
            } elseif ($this->boolean('has_end') && $this->input('visible_until') < $publishAt->toDateString()) {
                $validator->errors()->add('visible_until', __('notices.end_after_publish'));
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'type' => __('notices.field_type'),
            'title.am' => __('notices.field_title').' (አማርኛ)',
            'title.en' => __('notices.field_title').' (English)',
            'content.am' => __('notices.field_content').' (አማርኛ)',
            'content.en' => __('notices.field_content').' (English)',
            'attachment' => __('notices.field_file'),
            'publish_date' => __('messages.ann_publish_on'),
            'publish_time' => __('dashboard.table.time'),
            'visible_until' => __('notices.field_until'),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'content.am.required' => __('notices.text_or_file'),
            'content.*.max' => __('notices.text_too_long'),
            'publish_date.required_if' => __('notices.schedule_required'),
            'publish_time.required_if' => __('notices.schedule_required'),
            'visible_until.required_if' => __('notices.end_required'),
        ];
    }

    public function publishAt(): ?CarbonImmutable
    {
        return $this->input('mode') !== 'schedule' ? null
            : CarbonImmutable::createFromFormat('Y-m-d H:i', $this->input('publish_date').' '.$this->input('publish_time'), PublicNotice::TIMEZONE);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_urgent' => $this->boolean('is_urgent'),
            'has_end' => $this->boolean('has_end'),
            'remove_attachment' => $this->boolean('remove_attachment'),
        ]);
    }

    /** What was typed goes back to the form through the session, which has the same limit. */
    protected function failedValidation(ValidatorContract $validator): void
    {
        $bytes = strlen((string) json_encode($this->input('content')));
        if ($bytes > 500_000 && ($limit = self::databaseLimit()) !== null && $bytes * 1.5 > $limit) {
            request()->merge(['content' => []]);
        }

        parent::failedValidation($validator);
    }

    /** MySQL and MariaDB refuse a query above their own limit, which the hosting decides. */
    private function fitsDatabase(): bool
    {
        $bytes = fn (array $texts): int => strlen((string) json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $content = array_filter((array) $this->input('content'));

        // Room for the rest of the query. A small text always fits, so it needs no lookup.
        if ($bytes($content) < 500_000 || ($limit = self::databaseLimit()) === null || $bytes($content) < $limit - 65_536) {
            return true;
        }

        return $bytes(array_map(app(SanitizeHtml::class)->clean(...), $content)) < $limit - 65_536;
    }

    private static function databaseLimit(): ?int
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) ? (int) DB::scalar('select @@max_allowed_packet') : null;
    }

    private function notice(): ?PublicNotice
    {
        return $this->route('notice');
    }

    private function willHaveAttachment(): bool
    {
        return $this->hasFile('attachment')
            || ($this->notice()?->attachment_path !== null && ! $this->boolean('remove_attachment'));
    }
}
