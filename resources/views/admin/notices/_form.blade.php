@php
    $isEdit = $notice->exists;
    $isAm = app()->getLocale() === 'am';
    $tz = \App\Models\PublicNotice::TIMEZONE;
    $state = $notice->state();
    $live = $isEdit && in_array($state, ['visible', 'expired'], true);
    $mode = old('mode', $isEdit ? ['hidden' => 'hidden', 'scheduled' => 'schedule'][$state] ?? 'now' : 'now');
    $scheduledFor = $state === 'scheduled' ? $notice->published_at->copy()->setTimezone($tz) : null;
    $publishDate = old('publish_date', $scheduledFor?->format('Y-m-d') ?? '');
    $publishTime = old('publish_time', $scheduledFor?->format('H:i') ?? '09:00');
    $until = old('visible_until', $notice->visible_until?->toDateString() ?? '');
    $hasEnd = (bool) old('has_end', $notice->visible_until !== null);
    $today = \App\Models\PublicNotice::today();
    $value = fn (string $field, string $locale) => old("$field.$locale", $notice->getTranslation($field, $locale, false));
    $hasEnglish = filled($value('title', 'en')) || filled($value('content', 'en')) || $errors->hasAny(['title.en', 'content.en']);
@endphp

<div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start"
     x-data="{ mode: @js($mode), hasEnd: @js($hasEnd), english: @js($hasEnglish) }">

    <div class="space-y-6">
        <section class="card" aria-labelledby="notice-main">
            <h2 id="notice-main" class="card-title border-b border-gray-100 px-5 py-4 sm:px-6">{{ __('notices.section_notice') }}</h2>
            <div class="space-y-5 p-5 sm:p-6">
                <div class="max-w-sm">
                    <label for="type" class="form-label">{{ __('notices.field_type') }} <span class="form-required">*</span></label>
                    <select id="type" name="type" class="form-select @error('type') form-input-error @enderror">
                        @foreach(\App\Enums\PublicNoticeType::cases() as $type)
                        <option value="{{ $type->value }}" @selected(old('type', $notice->type?->value) === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    @error('type')<p class="form-error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="title-am" class="form-label">{{ __('notices.field_title') }} (አማርኛ) <span class="form-required">*</span></label>
                    <input type="text" id="title-am" name="title[am]" lang="am" maxlength="255" value="{{ $value('title', 'am') }}"
                           placeholder="{{ __('notices.title_placeholder') }}"
                           class="form-input text-base @error('title.am') form-input-error @enderror">
                    @error('title.am')<p class="form-error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="content-am" class="form-label">{{ __('notices.field_content') }} (አማርኛ)</label>
                    <p class="form-hint mb-2 mt-0">{{ __('notices.content_hint') }}</p>
                    <textarea id="content-am" name="content[am]" lang="am" rows="14"
                              class="js-rich-text form-textarea @error('content.am') form-input-error @enderror">{{ $value('content', 'am') }}</textarea>
                    @error('content.am')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="card" aria-labelledby="notice-file">
            <h2 id="notice-file" class="card-title border-b border-gray-100 px-5 py-4 sm:px-6">{{ __('notices.field_file') }}</h2>
            <div class="space-y-3 p-5 sm:p-6">
                @if($notice->attachment_path)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-gray-50 px-3 py-2 text-sm">
                    <span class="min-w-0 text-gray-700">{{ __('notices.file_current') }}:
                        <a href="{{ route('announcements.notices.file', $notice) }}" target="_blank" rel="noopener" class="font-semibold text-brand hover:underline">{{ $notice->attachment_name }}</a>
                    </span>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="remove_attachment" value="1" @checked(old('remove_attachment'))
                               class="h-4 w-4 rounded border-gray-300 text-brand focus:ring-brand">
                        {{ __('notices.file_remove') }}
                    </label>
                </div>
                @endif
                <label for="attachment" class="sr-only">{{ __('notices.field_file') }}</label>
                <input type="file" id="attachment" name="attachment" accept=".pdf,image/jpeg,image/png,image/webp"
                       class="block text-sm text-gray-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-brand-muted file:text-brand hover:file:bg-brand/10 cursor-pointer">
                <p class="form-hint">{{ __('notices.file_hint') }}</p>
                @error('attachment')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="card">
            <button type="button" @click="english = !english" :aria-expanded="english.toString()" aria-controls="notice-english"
                    class="flex w-full items-center justify-between gap-3 px-5 py-4 text-left sm:px-6">
                <span>
                    <span class="card-title block">{{ __('notices.english') }}</span>
                    <span class="block text-sm text-gray-600">{{ __('notices.english_hint') }}</span>
                </span>
                <svg class="h-5 w-5 shrink-0 text-gray-500 transition" :class="english && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div id="notice-english" x-show="english" x-cloak class="space-y-5 border-t border-gray-100 p-5 sm:p-6">
                <div>
                    <label for="title-en" class="form-label">{{ __('notices.field_title') }} (English)</label>
                    <input type="text" id="title-en" name="title[en]" lang="en" maxlength="255" value="{{ $value('title', 'en') }}"
                           class="form-input text-base @error('title.en') form-input-error @enderror">
                    @error('title.en')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="content-en" class="form-label">{{ __('notices.field_content') }} (English)</label>
                    <textarea id="content-en" name="content[en]" lang="en" rows="14"
                              class="js-rich-text form-textarea @error('content.en') form-input-error @enderror">{{ $value('content', 'en') }}</textarea>
                    @error('content.en')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>
    </div>

    <aside class="space-y-6 lg:sticky lg:top-24">
        <section class="card" aria-labelledby="notice-publish">
            <h2 id="notice-publish" class="card-title border-b border-gray-100 px-5 py-4">{{ __('messages.ann_publishing') }}</h2>
            <div class="space-y-3 p-5">
                @foreach([
                    'now' => [$live ? __('messages.published') : __('messages.ann_mode_now'), $live ? __('messages.ann_mode_live_since', ['date' => et_date($notice->published_at->copy()->setTimezone($tz))]) : __('notices.mode_now_hint'), 'M5 13l4 4L19 7'],
                    'schedule' => [__('messages.ann_mode_schedule'), __('messages.ann_mode_schedule_hint'), 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                    'hidden' => [__('notices.mode_hidden'), __('notices.mode_hidden_hint'), 'M6 18L18 6M6 6l12 12'],
                ] as $key => [$label, $hint, $icon])
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition"
                       :class="mode === '{{ $key }}' ? 'border-brand bg-brand-muted/60 ring-1 ring-brand' : 'border-gray-200 hover:border-gray-300'">
                    <input type="radio" name="mode" value="{{ $key }}" x-model="mode" @checked($mode === $key) class="sr-only">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg"
                          :class="mode === '{{ $key }}' ? 'bg-brand text-white' : 'bg-gray-100 text-gray-500'">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    </span>
                    <span>
                        <span class="block text-sm font-semibold text-gray-900">{{ $label }}</span>
                        <span class="block text-xs leading-snug text-gray-600">{{ $hint }}</span>
                    </span>
                </label>
                @endforeach
                @error('mode')<p class="form-error">{{ $message }}</p>@enderror

                <div x-show="mode === 'schedule'" x-cloak class="space-y-3 rounded-xl bg-gray-50 p-3">
                    @if($isAm)
                        <x-ethiopian-datepicker name="publish_date" :label="__('messages.ann_publish_on')" :value="$publishDate" :min="$today" />
                    @else
                        <div>
                            <label for="publish_date" class="form-label">{{ __('messages.ann_publish_on') }}</label>
                            <input type="date" id="publish_date" name="publish_date" min="{{ $today }}" value="{{ $publishDate }}" class="form-input @error('publish_date') form-input-error @enderror">
                            @error('publish_date')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    <div>
                        <label for="publish_time" class="form-label">{{ __('dashboard.table.time') }}</label>
                        @if($isAm)
                            <x-ethiopian-timepicker name="publish_time" :value="$publishTime" />
                        @else
                            <input type="time" id="publish_time" name="publish_time" value="{{ $publishTime }}" class="form-input">
                        @endif
                        @error('publish_time')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="space-y-4 p-5">
                <label class="flex items-start gap-3 text-sm">
                    <input type="hidden" name="is_urgent" value="0">
                    <input type="checkbox" name="is_urgent" value="1" @checked(old('is_urgent', $notice->is_urgent))
                           class="mt-0.5 h-4 w-4 rounded border-gray-300 text-brand focus:ring-brand">
                    <span>
                        <span class="block font-semibold text-gray-900">{{ __('notices.urgent') }}</span>
                        <span class="block text-xs text-gray-600">{{ __('notices.urgent_hint') }}</span>
                    </span>
                </label>
                <label class="flex items-start gap-3 text-sm">
                    <input type="hidden" name="has_end" value="0">
                    <input type="checkbox" name="has_end" value="1" x-model="hasEnd" @checked($hasEnd)
                           class="mt-0.5 h-4 w-4 rounded border-gray-300 text-brand focus:ring-brand">
                    <span>
                        <span class="block font-semibold text-gray-900">{{ __('notices.has_end') }}</span>
                        <span class="block text-xs text-gray-600">{{ __('notices.has_end_hint') }}</span>
                    </span>
                </label>
                <div x-show="hasEnd" x-cloak>
                    @if($isAm)
                        <x-ethiopian-datepicker name="visible_until" :label="__('notices.field_until')" :value="$until" :min="$today" />
                    @else
                        <label for="visible_until" class="form-label">{{ __('notices.field_until') }}</label>
                        <input type="date" id="visible_until" name="visible_until" min="{{ $today }}" value="{{ $until }}" class="form-input @error('visible_until') form-input-error @enderror">
                        @error('visible_until')<p class="form-error">{{ $message }}</p>@enderror
                    @endif
                </div>
            </div>
        </section>

        <div class="card card-body space-y-2">
            <button type="submit" class="btn btn-primary w-full justify-center">{{ __('notices.save') }}</button>
            <a href="{{ route('admin.notices.index') }}" class="btn btn-secondary w-full justify-center">{{ __('messages.cancel') }}</a>
        </div>
    </aside>
</div>

@include('admin.partials.rich-text-editor', ['selector' => '.js-rich-text'])
