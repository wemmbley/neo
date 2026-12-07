@extends('cms::Layout')

{{--
    Базовый шаблон записи; тема может заменить его своим cms::Post.
    Разметка schema.org NewsArticle заложена сразу: поисковик берёт из неё дату публикации и дату обновления,
    поэтому datePublished и dateModified отдаются в ISO 8601 с часовым поясом.
--}}
@section('content')
    <article itemscope itemtype="http://schema.org/NewsArticle">
        <meta itemprop="mainEntityOfPage" content="{{ $seo['url'] }}">
        <meta itemprop="author" content="{{ $siteName }}">
        <meta itemprop="publisher" content="{{ $siteName }}">
        @if($cover)<meta itemprop="image" content="{{ $cover }}">@endif
        <h1 itemprop="headline">{{ $title }}</h1>
        <div class="meta">
            <time class="time sct" itemprop="datePublished" content="{{ $published['iso'] }}" data-format="%j% %m% %y%, %h%:%i% %tz%" datetime="{{ $published['datetime'] }}">{{ $published['text'] }}</time>
            <meta itemprop="dateModified" content="{{ $modified['iso'] }}">
        </div>
        @if($cover)<p><img src="{{ $cover }}" alt="{{ $title }}"></p>@endif
        <div itemprop="articleBody">{!! $html !!}</div>
        @if($categories !== [] || $tags !== [])
            <div class="terms">
                @foreach($categories as $term)<a href="{{ $term['url'] }}">{{ $term['name'] }}</a>@endforeach
                @foreach($tags as $term)<a href="{{ $term['url'] }}">#{{ $term['name'] }}</a>@endforeach
            </div>
        @endif
    </article>
@endsection
