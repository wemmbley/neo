@extends('cms::Layout')
{{-- Встроенная лента записей (главная и архивы), если в теме нет Blog/Index. --}}
@section('content')
    <h1>{{ $term ? $termName : __('cms::cms.theme.latest') }}</h1>
    @foreach($posts as $card)
        <article>
            <h2><a href="{{ $card['url'] }}">{{ $card['title'] }}</a></h2>
            <div class="meta"><time datetime="{{ $card['iso'] }}">{{ $card['text'] }}</time></div>
            <p>{{ $card['excerpt'] }}</p>
        </article>
    @empty
        <p>{{ __('cms::cms.theme.no_posts') }}</p>
    @endforeach
    @if($pagination['pages'] > 1)
        <p>
            @if($pagination['prev'] !== null)<a href="{{ $pagination['prev'] }}">&larr; {{ __('cms::cms.theme.prev') }}</a>@endif
            {{ sprintf(__('cms::cms.theme.page_of'), $pagination['page'], $pagination['pages']) }}
            @if($pagination['next'] !== null)<a href="{{ $pagination['next'] }}">{{ __('cms::cms.theme.next') }} &rarr;</a>@endif
        </p>
    @endif
@endsection
