<div class="admin-card mb-5">
    <div class="flex flex-wrap gap-1 border-b border-[#e5e9f0] px-3 pt-2 text-sm">
        @foreach($tabs as $tab)
            <button type="button" w-on="click:tab('{{ $set }}', {{ $tab['index'] }})"
                    w-class="{ 'border-[#2d7ff9] font-medium text-[#1d2733]': ui.{{ $set }} === {{ $tab['index'] }}, 'border-transparent text-[#52606d] hover:text-[#1d2733]': ui.{{ $set }} !== {{ $tab['index'] }} }"
                    class="-mb-px inline-flex items-center gap-2 border-b-2 px-4 py-2 transition">
                {{ $tab['title'] }}
                @if(($tab['errors'] ?? 0) > 0)
                    <span class="inline-flex min-w-[1.25rem] items-center justify-center rounded-full bg-red-500 px-1.5 text-[11px] font-semibold leading-5 text-white" title="{{ __('admin::ui.form.tab_errors') }}">{{ $tab['errors'] }}</span>
                @endif
            </button>
        @endforeach
    </div>
    @foreach($tabs as $tab)
        <div class="p-5" w-class="{ 'hidden': ui.{{ $set }} !== {{ $tab['index'] }} }">{!! $tab['content'] !!}</div>
    @endforeach
</div>
