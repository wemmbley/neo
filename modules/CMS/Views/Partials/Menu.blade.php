{{-- Меню: @include('cms::Partials.Menu', ['items' => cms_menu('main')]). Вложенные пункты выводятся рекурсивно. Классы: Quas. --}}
@if($items !== [])
    <ul class="{{ $listClass ?? 'flex items-center gap-5 text-sm text-slate-600' }}">
        @foreach($items as $item)
            <li @if(!empty($item['id'])) id="{{ $item['id'] }}" @endif class="relative {{ $item['classes'] }}">
                <a href="{{ $item['url'] }}" @if($item['target'] === '_blank') target="_blank" rel="noopener" @endif
                   class="inline-flex items-center gap-1.5 hover:text-slate-900 {{ $item['active'] ? 'font-medium text-slate-900' : '' }}">
                    @if($item['icon'] !== '')<i class="{{ $item['icon'] }}"></i>@endif
                    {{ $item['title'] }}
                </a>
                @if($item['children'] !== [])
                    @include('cms::Partials.Menu', ['items' => $item['children'], 'listClass' => 'mt-1 space-y-1 pl-4 text-sm text-slate-600'])
                @endif
            </li>
        @endforeach
    </ul>
@endif
