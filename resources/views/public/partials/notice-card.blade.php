{{-- One announcement or general notice; the whole card is a link. --}}
<article class="group relative flex min-w-0 flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-6 transition hover:border-brand/50 hover:shadow-card-hover">
    <p class="flex flex-wrap items-center gap-2">
        <time datetime="{{ $item->publishedAt?->toDateString() }}" class="text-sm font-bold text-gray-500">{{ et_date($item->publishedAt, 'd M Y') }}</time>
        <span class="badge-{{ $item->tone }}">{{ $item->label }}</span>
        @if($item->urgent)<span class="badge-danger">{{ __('notices.urgent') }}</span>@endif
    </p>
    <h3 @if($item->locale) lang="{{ $item->locale }}" @endif class="text-lg font-extrabold leading-snug text-gray-900">
        <a href="{{ $item->url }}" class="after:absolute after:inset-0 after:rounded-2xl group-hover:text-brand">{{ $item->title }}</a>
    </h3>
    <p class="line-clamp-3 text-[15px] leading-relaxed text-gray-600">{{ $item->excerpt($length ?? 200) }}</p>
    @include('public.partials.notice-table')
    <span class="mt-auto pt-2 text-[15px] font-bold text-brand">{{ __('public.read_more') }} →</span>
</article>
