{{--
    Тема Minimalism: вывод записи. Тема переопределяет встроенный cms::Post: нет такого файла, берётся встроенный.
    Разметка schema.org NewsArticle нужна, чтобы Google видел даты публикации и обновления.
--}}
@include('theme::Layout.Header')

<main class="mx-auto w-full max-w-3xl px-4 py-12">
    <article itemscope itemtype="http://schema.org/NewsArticle">
        <meta itemprop="mainEntityOfPage" content="{{ $seo['url'] }}">
        <meta itemprop="author" content="{{ $siteName }}">
        <meta itemprop="publisher" content="{{ $siteName }}">
        @if($cover)<meta itemprop="image" content="{{ $cover }}">@endif
        <h1 class="text-4xl font-semibold leading-tight tracking-tight" itemprop="headline">{{ $title }}</h1>
        <div class="mt-3 text-sm text-slate-500">
            <time class="time sct" itemprop="datePublished" content="{{ $published['iso'] }}" data-format="%j% %m% %y%, %h%:%i% %tz%" datetime="{{ $published['datetime'] }}">{{ $published['text'] }}</time>
            <meta itemprop="dateModified" content="{{ $modified['iso'] }}">
        </div>
        @if($cover)<img class="mt-8 w-full rounded-lg" src="{{ $cover }}" alt="{{ $title }}">@endif
        <div class="mt-8 space-y-4 text-lg leading-relaxed" itemprop="articleBody">{!! $html !!}</div>
        @if($categories !== [] || $tags !== [])
            <div class="mt-10 flex flex-wrap gap-2 text-sm">
                @foreach($categories as $name)<span class="rounded-full bg-slate-100 px-3 py-1 text-slate-700">{{ $name }}</span>@endforeach
                @foreach($tags as $name)<span class="rounded-full bg-slate-50 px-3 py-1 text-slate-500">#{{ $name }}</span>@endforeach
            </div>
        @endif
    </article>
</main>

@include('theme::Layout.Footer')
