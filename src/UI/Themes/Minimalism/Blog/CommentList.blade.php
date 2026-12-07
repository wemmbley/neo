{{-- Ветка комментариев (рекурсивно): $items (author, body, created_at, children). --}}
<ul class="space-y-6">
    @foreach($items as $c)
        <li id="comment-{{ $c['id'] }}" class="rounded-lg border border-slate-100 bg-slate-50/50 p-4" itemprop="comment" itemscope itemtype="http://schema.org/Comment">
            <div class="flex items-baseline justify-between gap-3 text-sm">
                <strong itemprop="author">{{ $c['author'] }}</strong>
                <time class="text-xs text-slate-500" itemprop="dateCreated" datetime="{{ date('c', strtotime((string) $c['created_at']) ?: time()) }}">{{ date('d.m.Y, H:i', strtotime((string) $c['created_at']) ?: time()) }}</time>
            </div>
            <div class="mt-2 text-slate-700" itemprop="text">{!! nl2br(e($c['body'])) !!}</div>
            @if($open)
                <button type="button" class="mt-2 text-xs font-medium text-slate-500 hover:text-slate-900" data-reply="{{ $c['id'] }}" data-author="{{ $c['author'] }}">{{ __('cms::cms.theme.reply') }}</button>
            @endif
            @if($c['children'] !== [])
                <div class="mt-4 border-l border-slate-200 pl-4">@include('theme::Blog.CommentList', ['items' => $c['children'], 'open' => $open])</div>
            @endif
        </li>
    @endforeach
</ul>
