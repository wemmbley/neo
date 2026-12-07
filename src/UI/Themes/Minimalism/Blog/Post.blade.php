{{--
    Тема Minimalism: вывод записи. Тема переопределяет встроенный cms::Post: нет такого файла, берётся встроенный.
    Разметка schema.org NewsArticle нужна, чтобы Google видел даты публикации и обновления.
--}}
@include('theme::Layout.Header')

<style>.post-body h2{margin-top:2rem;font-size:1.5rem;line-height:2rem;font-weight:600;letter-spacing:-.01em}.post-body h3{margin-top:1.5rem;font-size:1.25rem;font-weight:600}.post-body a{text-decoration:underline;text-underline-offset:3px}.post-body ul{list-style:disc;padding-left:1.5rem}.post-body ol{list-style:decimal;padding-left:1.5rem}</style>
<main class="mx-auto w-full max-w-3xl px-4 py-12">
    <nav class="mb-6 text-sm"><a class="text-slate-500 hover:text-slate-900" href="{{ $homeUrl }}">&larr; {{ __('cms::cms.theme.latest') }}</a></nav>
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
        <div class="post-body mt-8 space-y-4 text-lg leading-relaxed" itemprop="articleBody">{!! $html !!}</div>
        @if($categories !== [] || $tags !== [])
            <div class="mt-10 flex flex-wrap gap-2 text-sm">
                @foreach($categories as $term)<a class="rounded-full bg-slate-100 px-3 py-1 text-slate-700 hover:bg-slate-200" href="{{ $term['url'] }}" itemprop="articleSection">{{ $term['name'] }}</a>@endforeach
                @foreach($tags as $term)<a class="rounded-full bg-slate-50 px-3 py-1 text-slate-500 hover:bg-slate-100" href="{{ $term['url'] }}" rel="tag">#{{ $term['name'] }}</a>@endforeach
            </div>
        @endif
    </article>

    @if(!$preview)
        @include('theme::Blog.Comments')
    @endif
</main>

@include('theme::Layout.Footer')
