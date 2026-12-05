{{-- Виджет дашборда «Контент»: записи, страницы, комментарии. Данные: $tiles (label, icon, url, total, note). --}}
<div class="admin-card p-5">
    <div class="mb-3 flex items-center justify-between text-sm text-[#52606d]">
        <span>{{ __('cms::cms.widget.title') }}</span>
        <i class="fa-solid fa-pen-nib text-[#8795a8]"></i>
    </div>
    <div class="grid gap-4 sm:grid-cols-3">
        @foreach($tiles as $tile)
            <a href="{{ $tile['url'] }}" class="group block rounded-lg border border-[#eef1f6] bg-[#fafbfd] px-4 py-3 transition hover:border-[#2d7ff9] hover:bg-white">
                <div class="flex items-center justify-between text-xs text-[#52606d]">
                    <span>{{ $tile['label'] }}</span>
                    <i class="{{ $tile['icon'] }} text-[#8795a8] group-hover:text-[#2d7ff9]"></i>
                </div>
                <div class="mt-1 text-3xl font-semibold text-[#1d2733]">{{ $tile['total'] }}</div>
                <div class="mt-0.5 text-xs text-[#8795a8]">{{ $tile['note'] }}</div>
            </a>
        @endforeach
    </div>
</div>
