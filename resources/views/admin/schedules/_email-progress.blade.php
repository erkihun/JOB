{{-- While emails to applicants are waiting: shows how many have gone out, and keeps them going while the page is open. --}}
@inject('emailProgress', 'App\Services\Notifications\ApplicantEmailProgress')
@php($progress = $emailProgress->read())
@if($progress['waiting'] > 0 || (session('emails_started') && $progress['total'] > 0))
<section class="card" aria-labelledby="email-progress-title"
         x-data="{
            ...@js($progress),
            url: @js(route('admin.schedules.email-progress')),
            texts: @js(['count' => __('messages.email_progress_count'), 'failed' => __('messages.email_progress_failed')]),
            timer: null, offline: false, stalled: false, changedAt: Date.now(),
            init() { this.plan() },
            destroy() { clearTimeout(this.timer); this.timer = null; this.url = null },
            plan() { if (this.waiting > 0 && ! this.stalled && this.url) this.timer = setTimeout(() => this.ask(), 5000) },
            fill(text) { return text.replace(':sent', this.sent).replace(':total', this.total).replace(':failed', this.failed) },
            async ask() {
                try {
                    const response = await fetch(this.url, { headers: { Accept: 'application/json' } });
                    if (! response.ok || response.redirected) throw new Error(response.status);
                    const now = await response.json();
                    if (now.sent !== this.sent || now.waiting !== this.waiting) this.changedAt = Date.now();
                    Object.assign(this, now, { offline: false });
                } catch (error) {
                    this.offline = true;
                }
                this.stalled = this.waiting > 0 && Date.now() - this.changedAt > 5 * 60 * 1000;
                this.plan();
            },
         }">
    <div class="card-body">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="email-progress-title" class="card-title" x-text="waiting > 0 ? @js(__('messages.email_progress_sending')) : @js(__('messages.email_progress_done'))">{{ $progress['waiting'] > 0 ? __('messages.email_progress_sending') : __('messages.email_progress_done') }}</h2>
            <p class="text-sm font-semibold tabular-nums text-gray-900" x-text="fill(texts.count)">{{ __('messages.email_progress_count', $progress) }}</p>
        </div>
        <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-200" role="progressbar" aria-labelledby="email-progress-title"
             aria-valuemin="0" :aria-valuemax="total" :aria-valuenow="sent">
            <div class="h-2 rounded-full bg-brand transition-all" :style="`width: ${total ? 100 * sent / total : 0}%`"></div>
        </div>
        <p class="mt-3 text-sm text-gray-600" x-show="waiting > 0 && ! stalled && ! offline">{{ __('messages.email_progress_keep_open') }}</p>
        <p class="mt-3 text-sm text-red-700" role="alert" x-show="offline && ! stalled" x-cloak>{{ __('messages.email_progress_offline') }}</p>
        <p class="mt-3 text-sm text-red-700" role="alert" x-show="stalled" x-cloak>{{ __('messages.email_progress_stalled') }}</p>
        <p class="mt-3 text-sm text-red-700" x-show="failed > 0" x-text="fill(texts.failed)" x-cloak></p>
    </div>
</section>
@endif
