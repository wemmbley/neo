{{-- Боковое меню темы Gutenberg: тёмная колонка, активный пункт синий с «стрелкой», подменю раскрывается внутри. --}}
<aside class="gb-side">
    @foreach($menu as $section)
        @if(!$loop->first)<div class="gb-sep"></div>@endif
        @if($section['title'])
            <div class="gb-sec">{{ $section['title'] }}</div>
        @endif
        <ul>
            @foreach($section['items'] as $node)
                <li>@include($admin->view('Menu.Node'), ['node' => $node])</li>
            @endforeach
        </ul>
    @endforeach
</aside>
<button type="button" class="gb-collapse" id="gb-collapse" data-collapse="{{ __('admin::ui.toolbar.collapse') }}" data-expand="{{ __('admin::ui.toolbar.expand') }}">
    <i class="fa-solid fa-circle-chevron-left"></i><span>{{ __('admin::ui.toolbar.collapse') }}</span>
</button>
<script>
    (function () {
        var b = document.getElementById('gb-collapse'), KEY = 'admin_folded';
        function apply(f) {
            document.body.classList.toggle('admin-folded', f);
            b.querySelector('i').className = f ? 'fa-solid fa-circle-chevron-right' : 'fa-solid fa-circle-chevron-left';
            b.querySelector('span').textContent = f ? b.dataset.expand : b.dataset.collapse;
        }
        try { apply(localStorage.getItem(KEY) === '1'); } catch (e) {}
        b.addEventListener('click', function () {
            var f = !document.body.classList.contains('admin-folded');
            apply(f);
            try { localStorage.setItem(KEY, f ? '1' : '0'); } catch (e) {}
        });
    })();
</script>
