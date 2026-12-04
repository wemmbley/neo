{{-- Сайдбар формы записи. Блоки привязаны к вкладкам Wex: на SEO только оценка, на остальных публикация, ссылка и история. --}}

<div class="space-y-4" w-class="{ 'hidden': ui.tabs1 === {{ $seoTabIndex }} }">
    <div class="admin-card p-4">
        <h3 class="mb-3 text-sm font-semibold text-[#1d2733]">{{ __('cms::cms.sidebar.publication') }}</h3>
        <dl class="space-y-2 text-sm">
            <div class="flex items-center justify-between gap-3">
                <dt class="text-[#52606d]">{{ __('cms::cms.post.status') }}</dt>
                <dd>
                    <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $statusClass }}">{{ $statusLabel }}</span>
                </dd>
            </div>
            @if($publishedAt)
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-[#52606d]">{{ __('cms::cms.post.published_at') }}</dt>
                    <dd class="text-[#1d2733]">{{ $publishedAt }}</dd>
                </div>
            @endif
            @if($author)
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-[#52606d]">{{ __('cms::cms.sidebar.author') }}</dt>
                    <dd class="truncate text-[#1d2733]">{{ $author }}</dd>
                </div>
            @endif
            @if($updatedAt)
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-[#52606d]">{{ __('cms::cms.sidebar.updated') }}</dt>
                    <dd class="text-[#1d2733]">{{ $updatedAt }}</dd>
                </div>
            @endif
        </dl>
        @if($permalink)
            <a href="{{ $permalink }}" target="_blank" rel="noopener" class="mt-3 block truncate text-xs text-[#2d7ff9] hover:underline">{{ $permalink }}</a>
        @endif
    </div>

    @if($shareUrl)
        <div class="admin-card p-4" data-cms-share-box data-url="{{ $shareUrl }}">
            <h3 class="mb-1 text-sm font-semibold text-[#1d2733]">{{ __('cms::cms.share.title') }}</h3>
            <p class="mb-3 text-xs text-[#8795a8]">{{ __('cms::cms.share.help') }}</p>
            <button type="button" data-cms-share class="w-full rounded-md border border-[#d5dbe5] bg-white px-3 py-1.5 text-sm font-medium text-[#1d2733] hover:bg-[#f5f7fa]">
                <i class="fa-solid fa-link mr-1 text-xs"></i>{{ __('cms::cms.share.button') }}
            </button>
            <div class="mt-3 hidden" data-cms-share-result>
                <input type="text" readonly data-cms-share-link class="w-full rounded-md border border-[#d5dbe5] bg-[#f5f7fa] px-2 py-1.5 text-xs text-[#1d2733]">
                <p class="mt-1 text-xs text-[#8795a8]" data-cms-share-expires></p>
            </div>
            <p class="mt-2 hidden text-xs text-red-600" data-cms-share-error>{{ __('cms::cms.share.failed') }}</p>
        </div>
    @endif

    @if($history !== [])
        <div class="admin-card p-4">
            <h3 class="mb-3 text-sm font-semibold text-[#1d2733]">{{ __('cms::cms.revisions.title') }}</h3>
            <ul class="space-y-3 text-xs">
                @foreach($history as $entry)
                    <li>
                        <div class="flex items-center justify-between gap-2 text-[#52606d]">
                            <span class="truncate">{{ $entry['who'] }}</span>
                            <span class="shrink-0">{{ $entry['when'] }}</span>
                        </div>
                        <div class="mt-0.5 text-[#1d2733]">{{ $entry['text'] }}</div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>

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
