@extends('layouts.admin')
@section('title', __('messages.bulk_invite'))
@section('content')
@php
    $user = auth()->user();
    $typeBadges = ['exam' => 'badge-info', 'interview' => 'badge-warning', 'practical' => 'badge-success'];
    $canOpenResults = fn ($s) => $user->hasAnyRole(['super_admin', 'admin', 'hr_manager'])
        || $user->can($s->type->isExamLike() ? 'exams.record-results' : 'interviews.record-results');
    // Selectable rows: the people each would invite (counted once across positions), and which position + stage it is for.
    $rows = $schedules->filter(fn ($s) => $s->pending_count > 0)
        ->mapWithKeys(fn ($s) => [$s->id => ['people' => $s->pendingApplications->map(fn ($a) => $a->applicant_id.'|'.$s->vacancy->announcement_id)->all(), 'slot' => $s->vacancy_id.'|'.$s->type->value, 'group' => md5($s->sessionKey())]]);
    // Opened for one joint session: all its positions are ready to go.
    $preselected = array_values(array_intersect(
        (array) old('schedule_ids', $session ? $rows->keys()->all() : []), $rows->keys()->all(),
    ));
    $skipped = session('bulk_skipped', []);
    $skippedTotal = (int) session('bulk_skipped_total', 0);
@endphp
<div class="space-y-5">
    <x-admin.page-header :title="__('messages.bulk_invite')" :description="__('messages.bulk_invite_intro')"
                         :crumbs="[['label' => __('menus.schedules'), 'url' => route('admin.schedules.index')], ['label' => __('messages.bulk_invite')]]">
        @if($session)
        <a href="{{ route('admin.schedules.bulk-invite') }}" class="btn btn-secondary">{{ __('messages.bulk_invite_show_all') }}</a>
        @endif
    </x-admin.page-header>

    @include('admin.schedules._email-progress')

    @if(session('bulk_single') > 0)
    <p class="text-sm text-gray-700">{{ trans_choice('messages.bulk_invite_single', session('bulk_single'), ['count' => session('bulk_single')]) }}</p>
    @endif

    @if($skippedTotal > 0)
    <section class="card overflow-hidden" aria-labelledby="skipped-title">
        <div class="card-header">
            <div>
                <h2 id="skipped-title" class="card-title">{{ trans_choice('messages.bulk_invite_skipped', $skippedTotal, ['count' => $skippedTotal]) }}</h2>
                @if($skippedTotal > count($skipped))
                <p class="card-description">{{ __('messages.bulk_invite_skipped_first', ['count' => count($skipped)]) }}</p>
                @endif
            </div>
        </div>
        <ul class="max-h-72 divide-y divide-gray-100 overflow-y-auto text-sm">
            @foreach($skipped as $row)
            <li class="px-5 py-2.5">
                <p class="font-semibold text-gray-900">{{ $row['name'] }} <span class="font-mono text-xs font-normal text-gray-600">{{ $row['reference'] }}</span></p>
                <p class="text-[13px] text-gray-600">{{ $row['position'] }} · {{ $row['reason'] }}</p>
            </li>
            @endforeach
        </ul>
    </section>
    @endif

    @if($hiddenCount > 0)
    <p class="text-sm text-gray-700">{{ trans_choice('messages.bulk_invite_hidden', $hiddenCount, ['count' => $hiddenCount]) }}</p>
    @endif

    @if($sessions->isEmpty())
    <section class="card">
        <x-admin.empty :title="$hiddenCount > 0 ? __('messages.bulk_invite_no_passed') : __('messages.bulk_invite_empty')" :text="$hiddenCount > 0 ? null : __('messages.bulk_invite_empty_hint')">
            @can('schedules.manage')
            <a href="{{ route('admin.schedules.create') }}" class="btn btn-primary">{{ __('messages.add_schedule') }}</a>
            @endcan
        </x-admin.empty>
    </section>
    @else
    <form method="POST" action="{{ route('admin.schedules.bulk-invite.store') }}" class="space-y-5"
          x-data="{
              rows: @js($rows->isEmpty() ? (object) [] : $rows),
              selected: @js($preselected),
              sending: false,
              ids(group) { return Object.keys(this.rows).filter(id => !group || this.rows[id].group === group); },
              {{-- One session per position and stage: the first one wins. --}}
              choosable(group) {
                  const slots = new Set();
                  return this.ids(group).filter(id => !slots.has(this.rows[id].slot) && slots.add(this.rows[id].slot));
              },
              isAll(group) { const c = this.choosable(group); return c.length > 0 && c.every(id => this.selected.includes(id)); },
              toggle(group) {
                  const choose = this.choosable(group), all = this.isAll(group);
                  const slots = choose.map(id => this.rows[id].slot);
                  const rest = this.selected.filter(id => !this.ids(group).includes(id) && (all || !slots.includes(this.rows[id].slot)));
                  this.selected = all ? rest : [...rest, ...choose];
              },
              get people() { return new Set(this.selected.flatMap(id => this.rows[id]?.people || [])).size; },
              fill(text) { return text.replace(':positions', this.selected.length).replace(':people', this.people); },
              submit(event) {
                  if (this.sending || !confirm(this.fill(@js(__('messages.bulk_invite_confirm'))))) { event.preventDefault(); return; }
                  this.sending = true;
              },
          }" @submit="submit($event)">
        @csrf
        @if($session)<input type="hidden" name="session" value="{{ $session->id }}">@endif

        <div class="card sticky top-20 z-10 flex flex-wrap items-center gap-4 px-5 py-3.5">
            <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-gray-900">
                <input type="checkbox" class="form-check" :checked="isAll()" @change="toggle()" @disabled($rows->isEmpty())>
                {{ __('messages.bulk_invite_all_positions') }}
            </label>
            <p class="text-sm text-gray-700" aria-live="polite" x-text="fill(@js(__('messages.bulk_invite_summary')))"></p>
            <button type="submit" class="btn btn-primary ml-auto" :disabled="selected.length === 0 || sending">{{ __('messages.bulk_invite_submit') }}</button>
        </div>

        @foreach($sessions as $key => $items)
        @php $first = $items->first(); $group = md5($key); $total = $items->sum('pending_count'); @endphp
        <section class="card overflow-hidden" aria-labelledby="session-{{ $group }}">
            <div class="card-header">
                <div class="min-w-0">
                    <h2 id="session-{{ $group }}" class="card-title">{{ $first->title }}</h2>
                    <p class="card-description">
                        {{ et_date($first->date) }} · {{ et_time($first->start_time, $first->end_time) }} · {{ $first->venue }}
                    </p>
                    @unless($first->starts_at?->isFuture())
                    <p class="mt-1 text-[13px] font-semibold text-amber-800">{{ __('messages.bulk_invite_passed') }}</p>
                    @endunless
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <span class="{{ $typeBadges[$first->type->value] ?? 'badge-gray' }} badge-dot">{{ $first->type->getLabel() }}</span>
                    @can('schedules.manage')
                    <a href="{{ route('admin.schedules.edit', $first) }}" class="btn btn-secondary btn-sm">{{ __('messages.edit') }}</a>
                    @endcan
                    @if($items->count() > 1 && $total > 0)
                    <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-gray-800">
                        <input type="checkbox" class="form-check" :checked="isAll('{{ $group }}')" @change="toggle('{{ $group }}')">
                        {{ __('messages.select_all') }}
                    </label>
                    @endif
                </div>
            </div>
            <ul class="divide-y divide-gray-100">
                @foreach($items as $s)
                <li class="flex flex-wrap items-center gap-4 px-5 py-3 text-sm">
                    <label class="flex min-w-0 flex-1 items-center gap-3 {{ $s->pending_count > 0 ? 'cursor-pointer' : '' }}">
                        <input type="checkbox" name="schedule_ids[]" value="{{ $s->id }}" x-model="selected" class="form-check"
                               @disabled($s->pending_count === 0) @checked(in_array($s->id, $preselected, true))>
                        <span class="min-w-0">
                            <span class="block text-gray-900">{{ $s->vacancy?->title }}</span>
                            @if($s->vacancy?->code)<span class="font-mono text-xs text-gray-600">{{ $s->vacancy->code }}</span>@endif
                        </span>
                    </label>
                    <span class="tabular-nums {{ $s->pending_count > 0 ? 'font-semibold text-gray-900' : 'text-gray-600' }}">{{ trans_choice('messages.bulk_invite_pending', $s->pending_count, ['count' => $s->pending_count]) }}</span>
                    <span class="tabular-nums text-gray-600">{{ __('messages.bulk_invite_already', ['count' => $s->assigned_applicants_count]) }}</span>
                    @if($canOpenResults($s))
                    <a href="{{ route('admin.schedules.results', $s) }}" class="btn btn-secondary btn-sm">{{ __('messages.results') }}</a>
                    @endif
                    @if($s->pending_count > 0)
                    <details class="w-full">
                        <summary class="cursor-pointer text-[13px] font-semibold text-gray-700">{{ __('messages.bulk_invite_show_names') }}</summary>
                        <ul class="mt-2 max-h-72 divide-y divide-gray-100 overflow-y-auto">
                            @foreach($s->pendingApplications as $application)
                            <li class="py-1.5 text-gray-900">{{ $application->applicant?->full_name ?? '—' }} <span class="font-mono text-xs text-gray-600">{{ $application->reference_number }}</span>
                                @if(isset($multiPosition[$application->applicant_id.'|'.$s->vacancy->announcement_id]))<span class="badge-warning">{{ __('messages.bulk_invite_multi') }}</span>@endif
                            </li>
                            @endforeach
                        </ul>
                    </details>
                    @endif
                </li>
                @endforeach
            </ul>
        </section>
        @endforeach
    </form>
    @endif
</div>
@endsection
