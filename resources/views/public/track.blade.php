@extends('layouts.public')
@use('App\Enums\ApplicationStatus', 'S')

@section('title', __('applications.track_title'))

@section('content')
<x-public.page-header :title="__('applications.track_title')"
                      :subtitle="__('applications.track_subtitle')"
                      :crumbs="[['label' => __('menus.track_application')]]"
                      width="max-w-3xl" />

<div class="mx-auto max-w-3xl px-4 pb-16 sm:px-6 lg:px-8">

    @isset($application)
    @php
        $status = $application->status;
        $value  = $status->value;
        $locale = app()->getLocale();

        // Tone of the status banner: colour, icon and a few-word heading.
        [$tone, $icon] = match ($status) {
            S::Selected, S::PassedScreening, S::ShortlistedExam, S::ShortlistedInterview => ['green', 'check-circle'],
            S::FailedScreening, S::NotSelected                                          => ['red', 'x-circle'],
            S::CorrectionRequired                                                       => ['orange', 'alert'],
            S::Withdrawn                                                                => ['gray', 'x-circle'],
            default                                                                     => ['blue', 'clock'],
        };
        $banner = [
            'green'  => ['wrap' => 'bg-green-50 ring-green-200',   'icon' => 'bg-green-600 text-white',  'text' => 'text-green-900'],
            'red'    => ['wrap' => 'bg-red-50 ring-red-200',       'icon' => 'bg-red-600 text-white',    'text' => 'text-red-900'],
            'orange' => ['wrap' => 'bg-orange-50 ring-orange-200', 'icon' => 'bg-orange-500 text-white', 'text' => 'text-orange-900'],
            'gray'   => ['wrap' => 'bg-gray-100 ring-gray-200',    'icon' => 'bg-gray-500 text-white',   'text' => 'text-gray-900'],
            'blue'   => ['wrap' => 'bg-blue-50 ring-blue-200',     'icon' => 'bg-blue-600 text-white',   'text' => 'text-blue-900'],
        ][$tone];

        $vacancy      = $application->vacancy;
        $vacancyTitle = is_array($vacancy?->title)
            ? ($vacancy->title[$locale] ?? $vacancy->title['en'] ?? '')
            : ($vacancy?->getTranslation('title', $locale, false) ?: $vacancy?->getTranslation('title', 'en', false));
        $institution  = $vacancy?->institution?->displayName();
        $statusLabel  = $locale === 'am' ? $status->labelAmharic() : $status->label();
        $meaning      = __('applications.track_meaning.'.$value);
        $meaning      = $meaning === 'applications.track_meaning.'.$value ? null : $meaning;

        // Five stages. A stage is done once the status is in its list.
        $steps = [
            ['label' => __('applications.step_submitted'), 'icon' => 'file-text',       'in' => ['submitted', 'under_review', 'correction_required', 'passed_screening', 'failed_screening', 'shortlisted_exam', 'exam_completed', 'shortlisted_interview', 'interview_completed', 'selected', 'waitlisted', 'not_selected']],
            ['label' => __('applications.step_screened'),  'icon' => 'clipboard-check', 'in' => ['passed_screening', 'failed_screening', 'shortlisted_exam', 'exam_completed', 'shortlisted_interview', 'interview_completed', 'selected', 'waitlisted', 'not_selected']],
            ['label' => __('applications.step_exam'),      'icon' => 'academic',        'in' => ['shortlisted_exam', 'exam_completed', 'shortlisted_interview', 'interview_completed', 'selected', 'waitlisted', 'not_selected']],
            ['label' => __('applications.step_interview'), 'icon' => 'users',           'in' => ['shortlisted_interview', 'interview_completed', 'selected', 'waitlisted', 'not_selected']],
            ['label' => __('applications.step_final'),     'icon' => 'check-circle',    'in' => ['selected', 'waitlisted', 'not_selected']],
        ];
        $doneCount = collect($steps)->filter(fn ($s) => in_array($value, $s['in'], true))->count();
        // The application stopped here: later stages will never happen.
        $stopped = in_array($value, ['failed_screening', 'not_selected', 'withdrawn'], true);
    @endphp

    <section class="mt-8 overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-card" aria-labelledby="result-heading">

        {{-- Status: the answer first, in plain words --}}
        <div class="p-3 sm:p-7" aria-live="polite">
            <div class="flex flex-col gap-3 rounded-xl p-4 ring-1 ring-inset sm:flex-row sm:items-start sm:gap-4 sm:rounded-2xl sm:p-5 {{ $banner['wrap'] }}">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full sm:h-11 sm:w-11 {{ $banner['icon'] }}">
                    <x-public.icon :name="$icon" class="h-6 w-6" />
                </span>
                <div class="min-w-0 {{ $banner['text'] }}">
                    <p class="text-sm font-semibold opacity-80">{{ __('applications.status') }}</p>
                    <h2 id="result-heading" class="text-xl font-extrabold leading-snug sm:text-2xl">{{ $statusLabel }}</h2>
                    @if($meaning)
                        <p class="mt-2 text-[15px] leading-relaxed">{{ $meaning }}</p>
                    @endif
                </div>
            </div>

            @if($status === S::CorrectionRequired && $application->screening_remark)
                <div class="mt-4 rounded-xl border border-orange-200 bg-white p-4">
                    <p class="text-sm font-bold text-orange-900">{{ __('applications.correction_required_note') }}</p>
                    <p class="mt-1.5 whitespace-pre-line text-[15px] text-gray-800">{{ $application->screening_remark }}</p>
                </div>
            @endif
        </div>

        {{-- Details --}}
        <dl class="grid gap-x-6 gap-y-5 border-t border-gray-100 p-5 sm:grid-cols-2 sm:p-7">
            <div x-data="{ copied: false }">
                <dt class="text-sm font-semibold text-gray-500">{{ __('applications.reference_number') }}</dt>
                <dd class="mt-1 flex items-center gap-2">
                    <span class="font-mono text-lg font-bold tracking-wide text-gray-900">{{ $application->reference_number }}</span>
                    <button type="button"
                            @click="navigator.clipboard?.writeText(@js($application->reference_number)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                            class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-semibold text-brand hover:bg-brand-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">
                        <x-public.icon name="copy" class="h-4 w-4" x-show="!copied" />
                        <x-public.icon name="check" class="h-4 w-4" x-show="copied" x-cloak />
                        <span x-text="copied ? @js(__('applications.track_copied')) : @js(__('applications.track_copy'))">{{ __('applications.track_copy') }}</span>
                    </button>
                </dd>
            </div>
            <div>
                <dt class="text-sm font-semibold text-gray-500">{{ __('applications.submitted_at') }}</dt>
                <dd class="mt-1 text-[15px] font-bold text-gray-900">{{ $application->submitted_at ? et_date($application->submitted_at, 'd M Y, H:i') : '—' }}</dd>
            </div>
            <div class="{{ $institution ? '' : 'sm:col-span-2' }}">
                <dt class="text-sm font-semibold text-gray-500">{{ __('vacancies.position') }}</dt>
                <dd class="mt-1 text-[15px] font-bold text-gray-900">{{ $vacancyTitle ?: '—' }}</dd>
            </div>
            @if($institution)
            <div>
                <dt class="text-sm font-semibold text-gray-500">{{ __('applications.institution') }}</dt>
                <dd class="mt-1 text-[15px] font-bold text-gray-900">{{ $institution }}</dd>
            </div>
            @endif
        </dl>

        {{-- Progress: vertical on phones, horizontal from small screens up --}}
        <div class="border-t border-gray-100 p-5 sm:p-7">
            <h3 class="mb-5 text-base font-extrabold text-gray-900">{{ __('applications.progress') }}</h3>
            <ol class="grid gap-5 sm:grid-cols-5 sm:gap-0">
                @foreach($steps as $step)
                @php
                    $n         = $loop->iteration;
                    $done      = $n <= $doneCount;
                    $isCurrent = $n === max($doneCount, 1);
                    $failHere  = $isCurrent && $stopped;
                    $skipped   = $stopped && $n > $doneCount;
                    $circle = match (true) {
                        $failHere  => 'bg-red-600 text-white ring-red-100',
                        $done      => 'bg-brand text-white ring-brand/15',
                        $skipped   => 'border border-dashed border-gray-300 bg-gray-50 text-gray-300 ring-transparent',
                        default    => 'border border-gray-300 bg-white text-gray-500 ring-transparent',
                    };
                    $line = $n < $doneCount ? 'bg-brand' : ($stopped ? 'bg-gray-100' : 'bg-gray-200');
                    $note = $failHere || ($isCurrent && ! $stopped)
                        ? __('applications.track_step_current')
                        : ($skipped ? __('applications.track_step_not_reached') : null);
                @endphp
                <li class="relative flex items-center gap-3 sm:flex-col sm:gap-2 sm:text-center" @if($isCurrent) aria-current="step" @endif>
                    @unless($loop->last)
                        <span class="absolute left-[1.1875rem] top-10 h-[calc(100%-0.75rem)] w-0.5 sm:left-1/2 sm:top-5 sm:h-0.5 sm:w-full {{ $line }}" aria-hidden="true"></span>
                    @endunless
                    <span class="relative z-10 flex h-10 w-10 shrink-0 items-center justify-center rounded-full ring-4 {{ $circle }}">
                        @if($failHere)
                            <x-public.icon name="x" class="h-5 w-5" />
                        @elseif($done)
                            <x-public.icon name="check" class="h-5 w-5" />
                        @else
                            <x-public.icon :name="$step['icon']" class="h-5 w-5" />
                        @endif
                    </span>
                    <span class="sm:px-1">
                        <span class="block text-[15px] sm:text-sm {{ $done ? 'font-bold text-gray-900' : ($skipped ? 'text-gray-400' : 'text-gray-600') }}">{{ $step['label'] }}</span>
                        @if($note)
                            <span class="block text-xs font-semibold {{ $failHere ? 'text-red-700' : ($skipped ? 'text-gray-400' : 'text-brand') }}">{{ $note }}</span>
                        @endif
                    </span>
                </li>
                @endforeach
            </ol>
        </div>

        {{-- Next actions --}}
        <div class="flex flex-col gap-3 border-t border-gray-100 bg-gray-50 p-5 sm:flex-row sm:items-center sm:px-7">
            @if($status === S::CorrectionRequired)
                <a href="{{ route('login') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-orange-600 px-5 text-[15px] font-bold text-white transition hover:bg-orange-700">
                    {{ __('applications.login_to_update') }} <x-public.icon name="arrow-right" class="h-4 w-4" />
                </a>
            @else
                <a href="{{ route('login') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-brand px-5 text-[15px] font-bold text-white transition hover:bg-brand-dark">
                    <x-public.icon name="login" class="h-4 w-4" /> {{ __('applications.track_sign_in_details') }}
                </a>
            @endif
            @if($stopped)
                <a href="{{ route('vacancies.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-5 text-[15px] font-bold text-gray-800 transition hover:border-brand hover:text-brand">
                    <x-public.icon name="briefcase" class="h-4 w-4" /> {{ __('public.browse_vacancies') }}
                </a>
            @endif
        </div>
    </section>

    <div class="mt-8">
        @include('public._track_form', ['compact' => true])
    </div>

    @else

    <div class="mt-8">
        @include('public._track_form')
    </div>

    <div class="mt-6 flex items-start gap-4 rounded-2xl border border-gray-200 bg-white p-5 sm:p-6">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-muted text-brand"><x-public.icon name="login" class="h-5 w-5" /></span>
        <div class="min-w-0 flex-1">
            <p class="text-base font-extrabold text-gray-900">{{ __('public.track_login_title') }}</p>
            <p class="mt-1 text-[15px] leading-relaxed text-gray-600">{{ __('public.track_login_desc') }}</p>
            <a href="{{ route('login') }}" class="mt-2 inline-flex items-center gap-1.5 text-[15px] font-bold text-brand hover:underline">
                {{ __('menus.login') }} <x-public.icon name="arrow-right" class="h-4 w-4" />
            </a>
        </div>
    </div>
    @endisset
</div>
@endsection
