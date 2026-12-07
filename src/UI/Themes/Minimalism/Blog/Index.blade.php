{{-- Лента записей: главная и архивы рубрик и меток, по 10 на странице. Данные: $posts, $pagination, $term, $termKind, $termName. --}}
@include('theme::Layout.Header')

<main class="mx-auto w-full max-w-3xl px-4 py-12">
    @if($term)
        <p class="text-sm uppercase tracking-wide text-slate-500">{{ __('cms::cms.theme.' . $termKind) }}</p>
        <h1 class="mt-1 text-4xl font-semibold tracking-tight">{{ $termName }}</h1>
        @if($description !== '')<p class="mt-3 text-lg text-slate-600">{{ $description }}</p>@endif
    @else
        <h1 class="text-4xl font-semibold tracking-tight">{{ __('cms::cms.theme.latest') }}</h1>
        @if($tagline !== '')<p class="mt-2 text-lg text-slate-600">{{ $tagline }}</p>@endif
    @endif

    <div class="mt-6">
        @foreach($posts as $card)
            @include('theme::Blog.Card', ['card' => $card])
        @empty
            <p class="py-12 text-slate-500">{{ $term ? __('cms::cms.theme.archive_empty') : __('cms::cms.theme.no_posts') }}</p>
        @endforeach
    </div>

    @include('theme::Blog.Pagination', ['pagination' => $pagination])
</main>

@include('theme::Layout.Footer')
