{{-- Узел меню: ссылка или выпадающая группа. Группа включает узлы рекурсивно, поэтому вложенность не ограничена. --}}
@if($node['type'] === 'group')
    <details class="admin-nav-group" @if($node['active']) open @endif>
        <summary class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 text-[13px] transition select-none {{ $node['active'] ? 'font-medium text-[#1d2733]' : 'text-[#52606d] hover:bg-white/70 hover:text-[#1d2733]' }}">
            <span class="flex w-4 justify-center {{ $node['active'] ? 'text-[#2d7ff9]' : 'text-[#8795a8]' }}">{!! $node['icon'] !!}</span>
            <span class="truncate">{{ $node['title'] }}</span>
            {{-- Справа всегда один блок: маячок (по желанию) и стрелка. Стрелка не сдвигается, когда маячок скрывается на открытой группе. --}}
            <span class="ml-auto flex items-center gap-2">
                @if($node['dot'])
                    <span class="{{ config('admin.menu.dot.hide_open', true) ? 'admin-nav-dot' : '' }} h-1.5 w-1.5 rounded-full {{ $node['dot'] }}"></span>
                @endif
                <i class="fa-solid fa-chevron-right admin-nav-chevron w-2.5 text-center text-[10px] text-[#8795a8]"></i>
            </span>
        </summary>
        <ul class="admin-nav-sub space-y-0.5">
            @foreach($node['items'] as $child)
                <li>@include($admin->view('Menu.Node'), ['node' => $child])</li>
            @endforeach
        </ul>
    </details>
@else
    @include($admin->view('Menu.Link'), ['item' => $node])
@endif
