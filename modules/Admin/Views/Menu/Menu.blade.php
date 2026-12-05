{{-- Боковое меню: отсеки -> ссылки и выпадающие группы (любой вложенности). Заменить целиком: app/Admin/UI/Menu/Menu.blade.php (php cli admin:publish menu) --}}
<aside class="fixed bottom-0 left-0 top-12 z-30 hidden w-60 overflow-y-auto border-r border-[#e5e9f0] bg-[#eef1f6] px-2.5 py-2.5 md:block">
    @foreach($menu as $section)
        <div class="admin-nav-section">
            @if($section['title'])
                <div class="mb-1 px-2.5 text-[10px] font-semibold uppercase tracking-wider text-[#8795a8]">{{ $section['title'] }}</div>
            @endif
            <ul class="space-y-0.5">
                @foreach($section['items'] as $node)
                    <li>@include($admin->view('Menu.Node'), ['node' => $node])</li>
                @endforeach
            </ul>
        </div>
    @endforeach
</aside>
