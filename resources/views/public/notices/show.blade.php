@extends('layouts.public')
@section('title', $notice->text('title'))

@section('content')
@include('public.partials.rich-text-tables')

<x-public.page-header :title="$notice->text('title')"
                      :crumbs="[['label' => __('menus.announcements'), 'url' => route('announcements.index')], ['label' => Str::limit($notice->text('title'), 40)]]"
                      width="max-w-4xl">
    <div class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-[15px] text-gray-700">
        <span class="badge-{{ $notice->type->tone() }}">{{ $notice->type->label() }}</span>
        @if($notice->is_urgent)<span class="badge-danger">{{ __('notices.urgent') }}</span>@endif
        @if($notice->published_at)
        @php($publishedAt = $notice->published_at->copy()->setTimezone(\App\Models\PublicNotice::TIMEZONE))
        <p class="inline-flex items-center gap-2">
            <x-public.icon name="calendar" class="h-4 w-4 text-gray-500" />
            {{ __('public.published_on') }}
            <time datetime="{{ $publishedAt->toDateString() }}" class="font-bold text-gray-900">{{ et_date($publishedAt, 'd M Y') }}</time>
        </p>
        @endif
    </div>
</x-public.page-header>

<div class="mx-auto max-w-4xl space-y-6 px-4 py-10 sm:px-6 lg:px-8">
    @unless($notice->isVisible())
    <p class="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[15px] font-semibold text-amber-900" role="status">
        <x-public.icon name="info" class="h-5 w-5" />
        {{ __('notices.preview_note') }}
    </p>
    @endunless

    @if(filled($notice->text('content')))
    <article lang="{{ $notice->textLocale('content') }}"
             class="announcement-content prose prose-sm max-w-none rounded-2xl border border-gray-200 bg-white p-6 text-gray-800 sm:prose-base sm:p-10
                    prose-headings:text-gray-900 prose-a:text-brand prose-strong:text-gray-900">
        {!! $notice->renderableHtml() !!}
    </article>
    @endif

    @if($notice->attachment_path)
        @if($notice->attachmentIsImage())
        <a href="{{ route('announcements.notices.file', $notice) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-2xl border border-gray-200 bg-white">
            <img src="{{ route('announcements.notices.file', $notice) }}" alt="{{ $notice->text('title') }}" class="w-full" loading="lazy">
        </a>
        @else
        <a href="{{ route('announcements.notices.file', $notice) }}" target="_blank" rel="noopener"
           class="flex items-center gap-4 rounded-2xl border border-gray-200 bg-white p-5 transition hover:border-brand/50 hover:shadow-card-hover">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-brand-muted text-brand"><x-public.icon name="file-text" class="h-6 w-6" /></span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-[15px] font-bold text-gray-900">{{ $notice->attachment_name }}</span>
                <span class="block text-sm font-bold text-brand">{{ __('notices.open_file') }}</span>
            </span>
        </a>
        @endif
    @endif

    <a href="{{ route('announcements.index') }}" class="inline-flex items-center gap-1.5 text-[15px] font-bold text-brand hover:underline">
        <x-public.icon name="arrow-left" class="h-4 w-4" />
        {{ __('public.back_to_announcements') }}
    </a>
</div>
@endsection
