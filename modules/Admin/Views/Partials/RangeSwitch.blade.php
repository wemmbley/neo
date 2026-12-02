{{--
    Переключатель периода. Для каждой кнопки обязателен атрибут data-range="{{ ключ }}": по нему работает JS.
    Какая кнопка активна, решает сервер ($item['active']), после смены периода этот блок приходит перерисованным.
    Свой вариант: php cli admin:publish range-switch  ->  app/Admin/UI/Partials/range-switch.blade.php
    Доступно: $ranges (список [key, label, active]), $range (ключ активного), $admin.
--}}
<div class="inline-flex overflow-hidden rounded-md border border-[#d5dbe5] bg-white text-sm">
    @foreach($ranges as $item)
        <button type="button" data-range="{{ $item['key'] }}"
                class="border-r border-[#e5e9f0] px-3 py-1.5 transition last:border-r-0 {{ $item['active'] ? 'bg-[#2d7ff9] text-white' : 'text-[#52606d] hover:bg-[#f5f7fa]' }}">
            {{ $item['label'] }}
        </button>
    @endforeach
</div>
