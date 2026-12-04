<label class="flex items-center gap-2 text-sm text-[#52606d]">
    {{ $label }}
    <select class="am-input" data-perf-window>
        @foreach($windows as $minutes)
            <option value="{{ $minutes }}" @if($minutes === $current) selected @endif>{{ $minutes }} {{ __('monitor::plugins.min') }}</option>
        @endforeach
    </select>
</label>
