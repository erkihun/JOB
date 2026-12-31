{{-- First rows of a notice's table. It sits above the card's link so that it can be scrolled sideways. --}}
@if($table = $item->tablePreview())
<div class="relative z-10">
    <div class="announcement-content text-sm text-gray-800">{!! $table['html'] !!}</div>
    @if($table['more'] > 0)
    <a href="{{ $item->url }}" class="text-sm font-bold text-gray-600 hover:underline">{{ trans_choice('notices.more_rows', $table['more'], ['count' => number_format($table['more'])]) }}</a>
    @endif
</div>
@endif
