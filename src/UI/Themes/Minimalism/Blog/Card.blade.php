{{-- Карточка записи в ленте: $card (title, excerpt, url, cover, iso, text, categories). --}}
<article class="flex flex-col gap-4 border-b border-slate-100 py-8 sm:flex-row" itemscope itemtype="http://schema.org/NewsArticle">
    @if($card['cover'])
        <a href="{{ $card['url'] }}" class="block shrink-0 sm:w-56"><img class="h-36 w-full rounded-lg object-cover" src="{{ $card['cover'] }}" alt="{{ $card['title'] }}" loading="lazy"></a>
    @endif
    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
            <time itemprop="datePublished" datetime="{{ $card['iso'] }}">{{ $card['text'] }}</time>
            @foreach($card['categories'] as $cat)<a class="rounded-full bg-slate-100 px-2.5 py-0.5 text-slate-700 hover:bg-slate-200" href="{{ $cat['url'] }}">{{ $cat['name'] }}</a>@endforeach
        </div>
        <h2 class="mt-2 text-xl font-semibold leading-snug tracking-tight"><a href="{{ $card['url'] }}" itemprop="url"><span itemprop="headline">{{ $card['title'] }}</span></a></h2>
        @if($card['excerpt'] !== '')<p class="mt-2 text-slate-600" itemprop="description">{{ $card['excerpt'] }}</p>@endif
        <a href="{{ $card['url'] }}" class="mt-3 inline-block text-sm font-medium text-slate-900 underline decoration-slate-300 underline-offset-4 hover:decoration-slate-900">{{ __('cms::cms.theme.read_more') }}</a>
    </div>
</article>
