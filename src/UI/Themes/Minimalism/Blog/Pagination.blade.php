{{-- Пагинация ленты: $pagination (page, pages, prev, next, base). Скрыта, если страница одна. --}}
@if($pagination['pages'] > 1)
    <nav class="mt-10 flex items-center justify-between gap-4 text-sm" aria-label="pagination">
        @if($pagination['prev'] !== null)
            <a rel="prev" href="{{ $pagination['prev'] }}" class="rounded-md border border-slate-200 px-4 py-2 hover:bg-slate-50">&larr; {{ __('cms::cms.theme.prev') }}</a>
        @else
            <span class="rounded-md border border-slate-100 px-4 py-2 text-slate-300">&larr; {{ __('cms::cms.theme.prev') }}</span>
        @endif
        <span class="text-slate-500">{{ sprintf(__('cms::cms.theme.page_of'), $pagination['page'], $pagination['pages']) }}</span>
        @if($pagination['next'] !== null)
            <a rel="next" href="{{ $pagination['next'] }}" class="rounded-md border border-slate-200 px-4 py-2 hover:bg-slate-50">{{ __('cms::cms.theme.next') }} &rarr;</a>
        @else
            <span class="rounded-md border border-slate-100 px-4 py-2 text-slate-300">{{ __('cms::cms.theme.next') }} &rarr;</span>
        @endif
    </nav>
@endif
