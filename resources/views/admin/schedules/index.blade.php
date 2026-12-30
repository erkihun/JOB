@extends('layouts.admin')
@section('title', __('menus.schedules'))
@section('content')
@php
    $locale = app()->getLocale();
    $typeStyles = [
        'exam'      => ['badge-info', 'border-l-blue-600 bg-blue-50 text-blue-900'],
        'interview' => ['badge-warning', 'border-l-amber-500 bg-amber-50 text-amber-900'],
        'practical' => ['badge-success', 'border-l-emerald-600 bg-emerald-50 text-emerald-900'],
    ];
    $user = auth()->user();
    $canRecord = fn ($schedule) => $user->hasAnyRole(['super_admin', 'admin', 'hr_manager'])
        || $user->hasPermissionTo($schedule->type->isExamLike() ? 'exams.record-results' : 'interviews.record-results');
    // Results for recorders, edit for managers, otherwise no link (e.g. HR officers only view).
    $scheduleUrl = fn ($schedule) => $canRecord($schedule) ? route('admin.schedules.results', $schedule)
        : ($user->can('schedules.manage') ? route('admin.schedules.edit', $schedule) : null);
    // A joint session (one row per position) is a single calendar entry for people who can invite to it.
    $calendarEntries = fn ($items) => $items
        ->groupBy(fn ($s) => $user->can($s->type->invitePermission()) ? $s->sessionKey() : $s->id)
        ->map(fn ($group) => (object) [
            'schedule' => $group->first(),
            'positions' => $group->count(),
            'vacancies' => $group->map(fn ($s) => $s->vacancy?->title)->filter()->implode(', '),
            'url' => $group->count() > 1 ? route('admin.schedules.bulk-invite', ['session' => $group->first()->id]) : $scheduleUrl($group->first()),
        ])->values();
    $keep = request()->only(['vacancy_id', 'type']);
    $monthUrl = fn ($m) => route('admin.schedules.index', $keep + ['view' => 'calendar', 'month' => $m->format($locale === 'am' ? 'Y-m-d' : 'Y-m')]);
    $weekdays = collect(range(0, 6))->map(fn ($i) => $gridStart->copy()->addDays($i)->locale($locale)->translatedFormat('D'));
    $isInMonth = fn (string $date) => $date >= $month->toDateString() && $date <= $monthEnd->toDateString();
    $dayNumber = fn ($day) => ltrim(et_date($day, 'd'), '0');
    $monthTotal = $calendarSchedules->filter(fn ($items, $date) => $isInMonth($date))->flatten()->count();
@endphp
<div class="space-y-5" x-data="{}">

    <x-admin.page-header :title="__('menus.schedules')" :description="__('messages.schedules_intro')">
        @canany(['exams.assign-applicants', 'interviews.assign-applicants'])
        <button type="button" class="btn btn-secondary" @click="$refs.emailDialog.showModal()">{{ __('messages.email_called') }}</button>
        <a href="{{ route('admin.schedules.bulk-invite') }}" class="btn btn-secondary">{{ __('messages.bulk_invite') }}</a>
        @endcanany
        @can('schedules.manage')
        <a href="{{ route('admin.schedules.create') }}" class="btn btn-primary">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
            {{ __('messages.add_schedule') }}
        </a>
        @endcan
    </x-admin.page-header>

    @canany(['exams.assign-applicants', 'interviews.assign-applicants'])
    @include('admin.schedules._email-progress')
    @endcanany

    {{-- Filters + view switch --}}
    <form method="GET" class="filter-bar">
        <input type="hidden" name="view" value="{{ $view }}">
        @if($view === 'calendar')<input type="hidden" name="month" value="{{ $month->toDateString() }}">@endif
        <div class="filter-field-lg">
            <label for="f-vacancy" class="form-label">{{ __('menus.vacancies') }}</label>
            <select id="f-vacancy" name="vacancy_id" class="form-select">
                <option value="">{{ __('messages.all_vacancies') }}</option>
                @foreach($vacancies as $v)
                <option value="{{ $v->id }}" @selected(request('vacancy_id') === $v->id)>{{ $v->code }} — {{ $v->title }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-field">
            <label for="f-type" class="form-label">{{ __('dashboard.table.type') }}</label>
            <select id="f-type" name="type" class="form-select">
                <option value="">{{ __('messages.all_types') }}</option>
                @foreach($types as $t)
                <option value="{{ $t->value }}" @selected(request('type') === $t->value)>{{ $t->getLabel() }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">{{ __('messages.filter') }}</button>
            @if(request()->hasAny(['vacancy_id', 'type']))
            <a href="{{ route('admin.schedules.index', ['view' => $view]) }}" class="btn btn-ghost">{{ __('messages.reset') }}</a>
            @endif
        </div>
        <div class="ml-auto flex rounded-lg bg-gray-100 p-0.5 text-sm font-semibold" role="group" aria-label="{{ __('messages.view_mode') }}">
            @foreach(['calendar' => __('messages.calendar'), 'list' => __('messages.list')] as $mode => $label)
            <a href="{{ route('admin.schedules.index', $keep + ['view' => $mode]) }}"
               @if($view === $mode) aria-current="page" @endif
               class="rounded-md px-3 py-1.5 {{ $view === $mode ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">{{ $label }}</a>
            @endforeach
        </div>
    </form>

    @if($view === 'calendar')
    {{-- ══════════════════ Calendar ══════════════════ --}}
    <section class="card overflow-hidden" aria-labelledby="calendar-title">
        <div class="card-header">
            <div class="flex items-center gap-2">
                <a href="{{ $monthUrl($month->copy()->subDay()) }}" class="btn btn-secondary btn-sm btn-icon" aria-label="{{ __('public.previous') }}">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <h2 id="calendar-title" class="card-title min-w-44 text-center">{{ et_date($month, 'F Y') }}</h2>
                <a href="{{ $monthUrl($monthEnd->copy()->addDay()) }}" class="btn btn-secondary btn-sm btn-icon" aria-label="{{ __('public.next') }}">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M9 5l7 7-7 7"/></svg>
                </a>
                @unless($isInMonth(today()->toDateString()))
                <a href="{{ $monthUrl(now()) }}" class="btn btn-ghost btn-sm">{{ __('messages.today') }}</a>
                @endunless
            </div>
            <div class="flex flex-wrap items-center gap-3 text-[13px] text-gray-700">
                <span>{{ trans_choice('messages.sessions_this_month', $monthTotal, ['count' => $monthTotal]) }}</span>
                @foreach($types as $t)
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm border-l-4 {{ $typeStyles[$t->value][1] ?? '' }}"></span>{{ $t->getLabel() }}</span>
                @endforeach
            </div>
        </div>

        {{-- Month grid (tablet and up) --}}
        <div class="hidden md:block">
            <div class="grid grid-cols-7 border-b border-gray-200 bg-gray-50">
                @foreach($weekdays as $day)
                <div class="px-2 py-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-600">{{ $day }}</div>
                @endforeach
            </div>
            <div class="grid grid-cols-7">
                @for($day = $gridStart->copy(); $day->lte($gridEnd); $day->addDay())
                @php
                    $items = $calendarEntries($calendarSchedules->get($day->toDateString(), collect()));
                    $inMonth = $isInMonth($day->toDateString());
                    $isToday = $day->isToday();
                @endphp
                <div class="min-h-28 border-b border-r border-gray-100 p-1.5 {{ $inMonth ? 'bg-white' : 'bg-gray-50' }} {{ $day->dayOfWeekIso === 7 ? 'border-r-0' : '' }}">
                    <div class="mb-1 flex items-center justify-between px-1">
                        <span class="flex h-6 min-w-6 items-center justify-center rounded-full px-1 text-[13px] font-semibold
                                     {{ $isToday ? 'bg-brand text-white' : ($inMonth ? 'text-gray-900' : 'text-gray-500') }}"
                              @if($isToday) aria-current="date" @endif>{{ $dayNumber($day) }}</span>
                    </div>
                    <ul class="space-y-1">
                        @foreach($items->take(3) as $entry)
                        @php $s = $entry->schedule; @endphp
                        <li>
                            <a @if($entry->url) href="{{ $entry->url }}" @endif
                               title="{{ et_time($s->start_time, $s->end_time) }} · {{ $s->title }} · {{ $entry->vacancies }} · {{ $s->venue }}"
                               class="block truncate rounded border-l-4 px-1.5 py-1 text-xs font-medium hover:brightness-95 {{ $typeStyles[$s->type->value][1] ?? '' }}">
                                <span class="block font-semibold tabular-nums" style="white-space: normal">{{ et_time($s->start_time) }}</span> {{ $s->title }}
                                @if($entry->positions > 1)<span class="block truncate font-normal">{{ trans_choice('messages.positions_count', $entry->positions, ['count' => $entry->positions]) }}</span>@endif
                            </a>
                            @can('schedules.manage')
                            <a href="{{ route('admin.schedules.edit', $s) }}" class="link-action px-1.5 text-xs" aria-label="{{ __('messages.edit') }}: {{ $s->title }}">{{ __('messages.edit') }}</a>
                            @endcan
                        </li>
                        @endforeach
                        @if($items->count() > 3)
                        <li class="px-1.5 text-xs font-semibold text-gray-700">{{ __('messages.more_count', ['count' => $items->count() - 3]) }}</li>
                        @endif
                    </ul>
                </div>
                @endfor
            </div>
        </div>

        {{-- Agenda (phones) --}}
        <div class="divide-y divide-gray-100 md:hidden">
            @forelse($calendarSchedules->filter(fn ($i, $date) => $isInMonth($date)) as $date => $items)
            @php $d = \Illuminate\Support\Carbon::parse($date); @endphp
            <div class="flex gap-3 px-4 py-3">
                <div class="w-12 shrink-0 text-center {{ $d->isToday() ? 'text-brand' : 'text-gray-900' }}">
                    <p class="text-xs font-semibold uppercase">{{ $d->copy()->locale($locale)->translatedFormat('D') }}</p>
                    <p class="text-xl font-bold">{{ $dayNumber($d) }}</p>
                </div>
                <ul class="min-w-0 flex-1 space-y-1.5">
                    @foreach($calendarEntries($items) as $entry)
                    @php $s = $entry->schedule; @endphp
                    <li>
                        <a @if($entry->url) href="{{ $entry->url }}" @endif
                           class="block rounded border-l-4 px-2.5 py-1.5 text-sm {{ $typeStyles[$s->type->value][1] ?? '' }}">
                            <span class="font-semibold">{{ et_time($s->start_time) }} · {{ $s->title }}</span>
                            <span class="block truncate text-xs opacity-80">{{ $entry->positions > 1 ? trans_choice('messages.positions_count', $entry->positions, ['count' => $entry->positions]) : $entry->vacancies }} · {{ $s->venue }}</span>
                        </a>
                        @can('schedules.manage')
                        <a href="{{ route('admin.schedules.edit', $s) }}" class="link-action px-1.5 text-[13px]" aria-label="{{ __('messages.edit') }}: {{ $s->title }}">{{ __('messages.edit') }}</a>
                        @endcan
                    </li>
                    @endforeach
                </ul>
            </div>
            @empty
            <x-admin.empty :title="__('messages.no_sessions_this_month')" />
            @endforelse
        </div>
    </section>

    @else
    {{-- ══════════════════ List ══════════════════ --}}
    <div class="table-wrap">
        <div class="table-scroll">
            <table class="min-w-full">
                <thead class="table-header">
                    <tr>
                        <th class="table-th">{{ __('messages.title') }}</th>
                        <th class="table-th">{{ __('dashboard.table.type') }}</th>
                        <th class="table-th hidden sm:table-cell">{{ __('menus.vacancies') }}</th>
                        <th class="table-th">{{ __('dashboard.table.date') }}</th>
                        <th class="table-th hidden md:table-cell">{{ __('dashboard.table.venue') }}</th>
                        <th class="table-th-right">{{ __('messages.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($schedules as $schedule)
                    <tr class="table-row">
                        <td class="table-td font-semibold">
                            @can('schedules.manage')
                            <a href="{{ route('admin.schedules.edit', $schedule) }}" class="link-action">{{ $schedule->title }}</a>
                            @else
                            {{ $schedule->title }}
                            @endcan
                        </td>
                        <td class="table-td"><span class="{{ $typeStyles[$schedule->type->value][0] ?? 'badge-gray' }} badge-dot">{{ $schedule->type->getLabel() }}</span></td>
                        <td class="table-td table-td-muted hidden sm:table-cell">{{ $schedule->vacancy?->title }}</td>
                        <td class="table-td tabular-nums">
                            {{ et_date($schedule->date) }}
                            <span class="block text-[13px] text-gray-600">{{ et_time($schedule->start_time, $schedule->end_time) }}</span>
                        </td>
                        <td class="table-td table-td-muted hidden md:table-cell">{{ $schedule->venue ?? '—' }}</td>
                        <td class="table-td">
                            <div class="table-actions">
                                @if($canRecord($schedule))
                                <a href="{{ route('admin.schedules.results', $schedule) }}" class="btn btn-secondary btn-sm">{{ __('messages.results') }}</a>
                                @endif
                                @can('schedules.manage')
                                <a href="{{ route('admin.schedules.edit', $schedule) }}" class="btn btn-secondary btn-sm">{{ __('messages.edit') }}</a>
                                <form method="POST" action="{{ route('admin.schedules.destroy', $schedule) }}" onsubmit="return confirm(@js(__('messages.confirm_delete')))">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-danger-soft btn-sm">{{ __('messages.delete') }}</button>
                                </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6"><x-admin.empty /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($schedules->hasPages())
        <div class="table-footer">{{ $schedules->links() }}</div>
        @endif
    </div>
    @endif

    @canany(['exams.assign-applicants', 'interviews.assign-applicants'])
    @php $calledCounts = $calledSessions->mapWithKeys(fn ($items) => [$items->first()->id => (int) $items->sum('called_count')]); @endphp
    <dialog x-ref="emailDialog" style="margin: auto" class="w-full max-w-lg rounded-2xl p-0 shadow-2xl backdrop:bg-slate-900/60" aria-labelledby="email-called-title">
        <form method="POST" action="{{ route('admin.schedules.email-called') }}" class="space-y-4 p-6"
              x-data="{ counts: @js((object) $calledCounts->all()), chosen: @js($calledCounts->keys()->all()), sending: false,
                        get people() { return this.chosen.reduce((sum, id) => sum + (this.counts[id] || 0), 0); } }"
              @submit="sending = true">
            @csrf
            <h2 id="email-called-title" class="text-lg font-bold text-gray-900">{{ __('messages.email_called') }}</h2>
            @if($calledSessions->isEmpty())
            <p class="text-sm text-gray-700">{{ __('messages.email_called_empty') }}</p>
            @else
            <p class="text-sm text-gray-600">{{ __('messages.email_called_intro') }}</p>
            <ul class="max-h-72 divide-y divide-gray-100 overflow-y-auto rounded-lg border border-gray-200">
                @foreach($calledSessions as $items)
                @php $s = $items->first(); @endphp
                <li>
                    <label class="flex cursor-pointer items-start gap-3 px-3 py-2.5 text-sm hover:bg-gray-50">
                        <input type="checkbox" name="session_ids[]" value="{{ $s->id }}" x-model="chosen" class="form-check mt-0.5" checked>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold text-gray-900">{{ $s->title }}</span>
                            <span class="block text-[13px] text-gray-600">{{ et_date($s->date) }} · {{ et_time($s->start_time, $s->end_time) }} · {{ $s->venue }}</span>
                            <span class="block text-[13px] text-gray-600">{{ trans_choice('messages.email_called_people', $calledCounts[$s->id], ['count' => $calledCounts[$s->id]]) }}</span>
                        </span>
                    </label>
                </li>
                @endforeach
            </ul>
            @endif
            <div class="flex justify-end gap-2 border-t border-gray-100 pt-4">
                <button type="button" class="btn btn-secondary" @click="$refs.emailDialog.close()">{{ __('messages.cancel') }}</button>
                @if($calledSessions->isNotEmpty())
                <button type="submit" class="btn btn-primary" :disabled="people === 0 || sending"
                        x-text="@js(__('messages.email_called_submit')).replace(':count', people)">{{ __('messages.email_called') }}</button>
                @endif
            </div>
        </form>
    </dialog>
    @endcanany
</div>
@endsection
