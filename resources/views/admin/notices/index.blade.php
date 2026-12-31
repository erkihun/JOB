@extends('layouts.admin')
@section('title', __('notices.title'))

@section('content')
@php
    $tones = ['visible' => 'success', 'scheduled' => 'info', 'hidden' => 'gray', 'expired' => 'warning'];
    $tz = \App\Models\PublicNotice::TIMEZONE;
@endphp
<div class="space-y-6">

    <x-admin.page-header :title="__('notices.title')"
                         :description="__('notices.intro')"
                         :crumbs="[['label' => __('menus.recruitment')], ['label' => __('notices.title')]]">
        @if($notices)
        <a href="{{ route('admin.notices.create') }}" class="btn btn-primary">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 4v16m8-8H4"/></svg>
            {{ __('notices.add') }}
        </a>
        @endif
    </x-admin.page-header>

    @if(! $notices)
    <div class="card">
        <x-admin.empty :title="__('notices.not_ready_title')" :text="__('notices.not_ready')" />
    </div>
    @else
    <x-admin.filters :reset="route('admin.notices.index')" :active="request()->hasAny(['search', 'type'])">
        <div class="lg:col-span-2">
            <label for="search" class="form-label">{{ __('messages.search') }}</label>
            <input type="search" id="search" name="search" value="{{ request('search') }}" placeholder="{{ __('notices.field_title') }}" class="form-input">
        </div>
        <div>
            <label for="type" class="form-label">{{ __('notices.field_type') }}</label>
            <select id="type" name="type" class="form-select">
                <option value="">{{ __('notices.all_types') }}</option>
                @foreach(\App\Enums\PublicNoticeType::cases() as $type)
                <option value="{{ $type->value }}" @selected(request('type') === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
        </div>
    </x-admin.filters>

    <x-admin.table-card :meta="trans_choice('messages.records_count', $notices->total(), ['count' => number_format($notices->total())])">
        <table class="min-w-full divide-y divide-gray-100 text-sm">
            <thead class="table-header">
                <tr>
                    <th class="table-th">{{ __('notices.field_title') }}</th>
                    <th class="table-th hidden md:table-cell">{{ __('notices.field_type') }}</th>
                    <th class="table-th">{{ __('vacancies.status') }}</th>
                    <th class="table-th-right"><span class="sr-only">{{ __('messages.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($notices as $notice)
                @php
                    $state = $notice->state();
                    $shownFrom = $notice->published_at?->copy()->setTimezone($tz);
                @endphp
                <tr class="table-row">
                    <td class="table-td">
                        <a href="{{ route('admin.notices.edit', $notice) }}" class="font-semibold text-gray-900 hover:text-brand">{{ $notice->text('title') }}</a>
                        <p class="text-xs text-gray-600">
                            @if($notice->is_urgent)<span class="font-semibold text-red-700">{{ __('notices.urgent') }}</span> · @endif
                            {{ $notice->author?->name ?? '—' }}
                        </p>
                    </td>
                    <td class="table-td table-td-muted hidden md:table-cell">{{ $notice->type->label() }}</td>
                    <td class="table-td">
                        <x-admin.status :tone="$tones[$state]" :label="__('notices.state.'.$state)" />
                        @if($shownFrom && $state !== 'hidden')
                        <p class="mt-0.5 text-xs text-gray-600">
                            {{ et_date($shownFrom, 'M d, Y') }}@if($state === 'scheduled'), {{ et_time($shownFrom->format('H:i')) }}@endif
                            @if($notice->visible_until) · {{ __('notices.until', ['date' => et_date($notice->visible_until, 'M d, Y')]) }}@endif
                        </p>
                        @endif
                    </td>
                    <td class="table-td">
                        <div class="table-actions">
                            <a href="{{ route('admin.notices.edit', $notice) }}" class="btn btn-secondary btn-sm">{{ __('messages.edit') }}</a>
                            <x-admin.row-menu>
                                <a href="{{ route('announcements.notices.show', $notice) }}" target="_blank" rel="noopener" class="menu-item">{{ __('messages.view') }}</a>
                                <div class="menu-divider"></div>
                                <form method="POST" action="{{ route('admin.notices.destroy', $notice) }}" onsubmit="return confirm(@js(__('notices.confirm_delete')))">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="menu-item menu-item-danger">{{ __('messages.delete') }}</button>
                                </form>
                            </x-admin.row-menu>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="4">
                    <x-admin.empty :text="request()->hasAny(['search', 'type']) ? __('messages.empty_filtered') : __('notices.empty')">
                        <a href="{{ route('admin.notices.create') }}" class="btn btn-primary btn-sm">{{ __('notices.add') }}</a>
                    </x-admin.empty>
                </td></tr>
                @endforelse
            </tbody>
        </table>
        <x-slot:footer>{{ $notices->links() }}</x-slot:footer>
    </x-admin.table-card>
    @endif
</div>
@endsection
