<div class="flex flex-col gap-2">
    @foreach($field->buttons as $button)
        @php
            $classes = 'inline-flex w-full items-center justify-center gap-2 rounded-md px-4 py-2 text-sm font-medium transition ' . (!empty($button['primary']) ? 'bg-[#2d7ff9] text-white hover:bg-[#1f6ee6]' : 'border border-[#d5dbe5] bg-white text-[#1d2733] hover:bg-[#f5f7fa]');
        @endphp
        @if(!empty($button['href']))
            {{-- Ссылка (например, «Открыть страницу»): не отправляет форму, открывается в новой вкладке. --}}
            <a href="{{ $button['href'] }}" target="_blank" rel="noopener" class="{{ $classes }}">
                @if(!empty($button['icon']))<i class="{{ $button['icon'] }} text-xs"></i>@endif
                {{ \Modules\Admin\UI::text((string) $button['label']) }}
            </a>
        @else
            <button type="submit" name="_action" value="{{ $button['value'] }}" class="{{ $classes }}">
                @if(!empty($button['icon']))<i class="{{ $button['icon'] }} text-xs"></i>@endif
                {{ \Modules\Admin\UI::text((string) $button['label']) }}
            </button>
        @endif
    @endforeach
</div>
