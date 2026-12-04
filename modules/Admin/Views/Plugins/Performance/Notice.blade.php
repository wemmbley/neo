{{-- Ошибка на всю страницу: красная плашка и сразу под ней жёлтая подсказка. Скрыта, пока демон отвечает; JS показывает её, если ответ пропал. --}}
<div data-perf-notice @if($error === null) hidden @endif>
    <div class="ws-alert is-error" role="alert">
        <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
        <div>
            <div class="ws-alert-title">{{ __('monitor::plugins.performance.error.title') }}</div>
            <div data-perf-message>{{ $message }}</div>
            <div class="mono" data-perf-detail style="margin-top:.35rem;font-size:.75rem;opacity:.8;word-break:break-all">{{ $detail }}</div>
        </div>
    </div>
    <div class="ws-alert is-warn">
        <i class="fa-solid fa-lightbulb mt-0.5"></i>
        <div>{{ $hint }} <code>{{ $command }}</code></div>
    </div>
</div>
