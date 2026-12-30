{{-- Lookup form for the Track Application page. $compact: shown under a result as "check another". --}}
@php
    $compact = $compact ?? false;
    $inputClass = 'h-12 w-full rounded-xl border bg-white pl-11 pr-3 text-base text-gray-900 transition placeholder:text-gray-400 focus:outline-none focus:ring-2';
    $refError = $errors->first('reference_number') ?: $errors->first('identifier');
@endphp

<form method="POST" action="{{ route('track.search') }}" id="track-form"
      class="rounded-2xl border border-gray-200 bg-white p-5 sm:p-7"
      x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
    @csrf

    @if($compact)
        <h2 class="mb-4 text-lg font-extrabold text-gray-900">{{ __('applications.track_check_another') }}</h2>
    @endif

    @if($refError)
        <div role="alert" class="mb-5 flex items-start gap-3 rounded-xl bg-red-50 p-4 text-[15px] text-red-800 ring-1 ring-inset ring-red-200">
            <x-public.icon name="alert" class="mt-0.5 h-5 w-5 shrink-0" />
            <p>{{ $refError }}</p>
        </div>
    @endif

    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label for="reference_number" class="block text-sm font-bold text-gray-800">
                {{ __('applications.reference_number') }}
            </label>
            <div class="relative mt-1.5">
                <x-public.icon name="hashtag" class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-400" />
                <input type="text" id="reference_number" name="reference_number" required maxlength="30"
                       value="{{ old('reference_number', $compact ? '' : request('reference_number', '')) }}"
                       placeholder="APP-{{ now()->year }}-000123" autocomplete="off" spellcheck="false" autocapitalize="characters"
                       @if(! $compact && ! old('reference_number')) autofocus @endif
                       aria-describedby="reference_number_hint" @if($refError) aria-invalid="true" @endif
                       class="{{ $inputClass }} font-mono uppercase tracking-wide placeholder:normal-case {{ $refError ? 'border-red-300 focus:border-red-500 focus:ring-red-500/20' : 'border-gray-300 focus:border-brand focus:ring-brand/20' }}">
            </div>
            <p id="reference_number_hint" class="mt-1.5 text-sm text-gray-500">{{ __('public.track_help_desc') }}</p>
        </div>

        <div>
            <label for="identifier" class="block text-sm font-bold text-gray-800">
                {{ __('applications.track_identifier_label') }}
            </label>
            <div class="relative mt-1.5">
                <x-public.icon name="mail" class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-400" />
                <input type="text" id="identifier" name="identifier" required maxlength="100"
                       value="{{ $compact ? '' : old('identifier') }}"
                       placeholder="{{ __('applications.track_identifier_placeholder') }}" autocomplete="email" spellcheck="false"
                       @if($refError) aria-invalid="true" @endif
                       class="{{ $inputClass }} {{ $refError ? 'border-red-300 focus:border-red-500 focus:ring-red-500/20' : 'border-gray-300 focus:border-brand focus:ring-brand/20' }}">
            </div>
            <p class="mt-1.5 flex items-start gap-1.5 text-sm text-gray-500">
                <x-public.icon name="lock" class="mt-0.5 h-4 w-4 shrink-0 text-gray-400" />
                {{ __('public.track_privacy_note') }}
            </p>
        </div>
    </div>

    <button type="submit" :disabled="busy"
            class="mt-6 inline-flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand px-7 text-base font-bold text-white transition hover:bg-brand-dark focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:opacity-70 sm:w-auto">
        <svg x-show="busy" x-cloak class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
        <x-public.icon name="search" class="h-5 w-5" x-show="!busy" />
        {{ __('applications.track_submit') }}
    </button>
</form>
