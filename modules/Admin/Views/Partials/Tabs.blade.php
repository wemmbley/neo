<div class="admin-card mb-5">
    @foreach([1, 2] as $row)
        @php($line = array_values(array_filter($tabs, static fn (array $t): bool => (int) ($t['row'] ?? 1) === $row)))
        @if($line !== [])
            <div class="flex flex-wrap gap-1 px-3 text-sm {{ $row === 1 ? 'border-b border-[#e5e9f0] pt-2' : 'border-b border-[#e5e9f0] bg-white pt-1.5' }}">
                @foreach($line as $tab)
                    <button type="button" w-on="click:tab('{{ $set }}', {{ $tab['index'] }})"
                            w-class="{ 'border-[#2d7ff9] font-medium text-[#1d2733]': ui.{{ $set }} === {{ $tab['index'] }}, 'border-transparent text-[#52606d] hover:text-[#1d2733]': ui.{{ $set }} !== {{ $tab['index'] }} }"
                            class="-mb-px inline-flex items-center gap-2 border-b-2 {{ $row === 1 ? 'px-4 py-2' : 'px-3 py-1.5 text-[13px]' }} transition">
                        @if(!empty($tab['icon'])){!! $tab['icon'] !!}@endif
                        {{ $tab['title'] }}
                        @if(($tab['errors'] ?? 0) > 0)
                            <span class="inline-flex min-w-[1.25rem] items-center justify-center rounded-full bg-red-500 px-1.5 text-[11px] font-semibold leading-5 text-white" title="{{ __('admin::ui.form.tab_errors') }}">{{ $tab['errors'] }}</span>
                        @endif
                    </button>
                @endforeach
            </div>
        @endif
    @endforeach
    @foreach($tabs as $tab)
        <div class="p-5" w-class="{ 'hidden': ui.{{ $set }} !== {{ $tab['index'] }} }">{!! $tab['content'] !!}</div>
    @endforeach
</div>
