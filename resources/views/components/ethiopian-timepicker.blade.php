{{--
    Time field on the 12-hour Ethiopian clock (Amharic pages). It submits the usual
    24-hour "HH:MM", so validation and storage do not change. Extra attributes such
    as x-model go to the submitted input.
--}}
@props(['name', 'id' => null, 'value' => null, 'invalid' => false])
@php
    $id ??= $name;
    $parts = preg_match('/^(\d{2}):(\d{2})/', (string) $value, $m) ? [$m[1], $m[2]] : ['', '00'];
    $clock = __('messages.et_clock');
    // The Ethiopian day starts at 6:00 in the morning.
    $periods = [$clock['morning'] => range(6, 11), $clock['day'] => range(12, 17), $clock['evening'] => range(18, 23), $clock['night'] => range(0, 5)];
@endphp
<div class="flex flex-wrap gap-2"
     x-data="{
        etHour: @js($parts[0]), etMinute: @js($parts[1]),
        syncTime() {
            const input = this.$refs.time;
            input.value = this.etHour === '' ? '' : this.etHour + ':' + this.etMinute;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
     }">
    <input type="hidden" x-ref="time" name="{{ $name }}" value="{{ $parts[0] === '' ? '' : implode(':', $parts) }}" {{ $attributes }}>
    <select id="{{ $id }}" x-model="etHour" @change.stop="syncTime()" style="flex: 1 1 8.5rem; width: auto; min-width: 0"
            class="form-select {{ $invalid ? 'form-input-error' : '' }}">
        <option value="">{{ __('messages.et_clock_choose') }}</option>
        @foreach($periods as $period => $hours)
        <optgroup label="{{ $period }}">
            @foreach($hours as $hour)
            <option value="{{ sprintf('%02d', $hour) }}" @selected($parts[0] === sprintf('%02d', $hour))>{{ $period }} {{ ($hour + 5) % 12 + 1 }} {{ $clock['name'] }}</option>
            @endforeach
        </optgroup>
        @endforeach
    </select>
    <select x-model="etMinute" @change.stop="syncTime()" aria-label="{{ __('messages.et_clock_minute') }}" style="flex: 1 1 6.5rem; width: auto; min-width: 0"
            class="form-select {{ $invalid ? 'form-input-error' : '' }}">
        @foreach(range(0, 59) as $minute)
        <option value="{{ sprintf('%02d', $minute) }}" @selected($parts[1] === sprintf('%02d', $minute))>{{ sprintf('%02d', $minute) }} {{ __('messages.et_clock_minute') }}</option>
        @endforeach
    </select>
</div>
