<select class="am-input" data-an-range title="{{ __('monitor::plugins.analytics.period') }}">
    @foreach($ranges as $days => $key)
        <option value="{{ $days }}" @if($days === $range) selected @endif>{{ __('monitor::plugins.analytics.range.' . $key) }}</option>
    @endforeach
</select>
<select class="am-input" data-an-device title="{{ __('monitor::plugins.analytics.device') }}">
    <option value="all">{{ __('monitor::plugins.analytics.devices.all') }}</option>
    <option value="desktop">{{ __('monitor::plugins.analytics.devices.desktop') }}</option>
    <option value="tablet">{{ __('monitor::plugins.analytics.devices.tablet') }}</option>
    <option value="mobile">{{ __('monitor::plugins.analytics.devices.mobile') }}</option>
</select>
<button type="button" class="ws-btn" data-an-reload><i class="fa-solid fa-rotate"></i>{{ __('monitor::plugins.analytics.reload') }}</button>
