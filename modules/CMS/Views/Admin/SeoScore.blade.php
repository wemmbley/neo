{{-- Карточка SEO-оценки: видна на вкладке SEO (ui.tabs1). Пересчёт при наборе: cms-admin.min.js. --}}
<div class="admin-card p-4" w-class="{ 'hidden': ui.tabs1 !== {{ $seoTabIndex }} }"
     data-cms-seo data-rules="{{ $rulesJson }}" data-words="{{ $words }}">
    <div class="flex items-baseline justify-between">
        <h3 class="text-sm font-semibold text-[#1d2733]">{{ __('cms::cms.seo.score') }}</h3>
        <span class="text-2xl font-semibold text-[#1d2733]" data-cms-seo-score>{{ $score['score'] }}</span>
    </div>
    <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-[#eef1f6]">
        <div class="h-full rounded-full transition-all" data-cms-seo-bar style="width: {{ $score['score'] }}%; background: {{ $barColor }}"></div>
    </div>
    <ul class="mt-4 space-y-2 text-xs" data-cms-seo-list>
        @foreach($checks as $check)
            <li class="flex gap-2">
                <span class="mt-0.5 inline-block h-2 w-2 shrink-0 rounded-full" style="background: {{ $check['color'] }}"></span>
                <span class="text-[#1d2733]">{{ $check['label'] }}<span class="block text-[#8795a8]">{{ $check['hint'] }}</span></span>
            </li>
        @endforeach
    </ul>
</div>
